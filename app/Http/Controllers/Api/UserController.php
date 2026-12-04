<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\AppModule;
use App\Models\ModuleUserAccess;
use App\Models\ActivityLog; // YENİ EKLENDİ
use App\Models\Firm;
use App\Models\FirmLog;
use App\Services\ComplianceEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            abort(403, 'Bu sayfaya erişim yetkiniz yok.');
        }

        $modules = AppModule::query()->orderBy('sort_order')->get(['id', 'key', 'name', 'description', 'is_active']);
        $users = User::query()
            ->with('moduleAccesses:module_user_accesses.id,user_id,module_id,role')
            ->orderBy('role', 'desc')
            ->orderBy('name')
            ->get()
            ->map(function (User $user) {
                $user->setAttribute('module_accesses', $user->moduleAccesses
                    ->mapWithKeys(fn (ModuleUserAccess $access) => [$access->module_id => $access->role])
                    ->all());
                $user->unsetRelation('moduleAccesses');

                return $user;
            });
        $firmCounts = Firm::query()->get(['data', 'consultant_user_id'])
            ->reject(fn (Firm $firm) => ComplianceEngine::isEngagementClosed($firm->data))
            ->countBy(fn (Firm $firm) => (string) ($firm->consultant_user_id ?? ''));
        $handoverHistory = ActivityLog::with('user:id,name')
            ->whereIn('action', ['consultant_handover', 'user_status_changed'])
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (ActivityLog $log) => [
                'id' => 'activity-' . $log->id,
                'description' => $log->description,
                'actor' => $log->user?->name ?? 'Sistem',
                'created_at' => $log->created_at,
            ]);
        $firmLogs = FirmLog::with('user:id,name')
            ->where('action', 'consultant_changed')
                ->where(function ($query) {
                    $query->whereNull('reason')
                        ->orWhere('reason', 'not like', 'CSV_IMPORT:%');
                })
                ->latest()
                ->limit(50)
                ->get();
        $firmNames = Firm::query()
            ->whereIn('id', $firmLogs->pluck('firm_id')->unique())
            ->get(['id', 'data'])
            ->mapWithKeys(fn (Firm $firm) => [$firm->id => $firm->data['name'] ?? 'İsimsiz tesis']);
        $firmHistory = $firmLogs->map(fn (FirmLog $log) => [
            'id' => 'firm-' . $log->id,
            'description' => ($firmNames[$log->firm_id] ?? 'Silinmiş tesis') . ': ' . $log->description,
            'actor' => $log->user?->name ?? 'Sistem',
            'created_at' => $log->created_at,
        ]);
        $consultantHistory = $handoverHistory
            ->concat($firmHistory)
            ->sortByDesc('created_at')
            ->take(25)
            ->values();
        
        return Inertia::render('Kullanicilar', [
            'users' => $users,
            'firmCounts' => $firmCounts,
            'consultantFirms' => Firm::query()->orderBy('id')->get(['id', 'data', 'consultant_user_id'])
                ->reject(fn (Firm $firm) => ComplianceEngine::isEngagementClosed($firm->data))
                ->map(fn (Firm $firm) => [
                'id' => $firm->id,
                'name' => $firm->data['name'] ?? 'İsimsiz tesis',
                'consultant_user_id' => $firm->consultant_user_id,
            ])->values(),
            'consultantHistory' => $consultantHistory,
            'isAdmin' => true,
            'modules' => $modules,
        ]);
    }

    public function consultantOverview(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);

        $consultants = User::query()
            ->consultantCapable()
            ->orderBy('name')
            ->get(['id', 'name', 'active']);

        $consultantKey = function (?string $name): string {
            $name = mb_strtoupper(trim((string) $name), 'UTF-8');
            $name = str_replace('İ', 'I', $name);
            $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? '';
            $name = preg_replace('/\s+/u', ' ', $name) ?? '';

            return trim($name);
        };
        $consultantIdsByKey = $consultants
            ->groupBy(fn (User $consultant) => $consultantKey($consultant->name))
            ->filter(fn ($matches) => $matches->count() === 1)
            ->map(fn ($matches) => $matches->first()->id)
            ->all();

        $firms = Firm::query()->with('consultant:id,name')->orderBy('id')->get(['id', 'consultant_user_id', 'data'])->map(function (Firm $firm) use ($consultantKey, $consultantIdsByKey) {
            $legacyConsultant = $firm->data['consultant'] ?? null;
            $resolvedConsultantId = $firm->consultant_user_id
                ?: ($consultantIdsByKey[$consultantKey($legacyConsultant)] ?? null);

            return [
                'id' => $firm->id,
                'name' => $firm->data['name'] ?? 'İsimsiz tesis',
                // Güncel atama, JSON içindeki eski metin alanından değil
                // kullanıcı hesabıyla ilişkili consultant_user_id alanından okunur.
                // Yalnız eski kayıtlarda, tek bir kullanıcıyla güvenle eşleşen
                // eski danışman adı uyumluluk amacıyla dikkate alınır.
                'consultant' => $firm->consultantName(),
                'consultant_user_id' => $firm->consultant_user_id,
                'resolved_consultant_user_id' => $resolvedConsultantId,
                'status' => $firm->data['status'] ?? 'aktif',
            ];
        });

        $logs = FirmLog::query()
            ->with('user:id,name')
            ->where('action', 'consultant_changed')
            ->orderBy('id')
            ->get();

        $historyByFirm = [];
        $history = [];
        $tenuresByConsultant = [];
        $openTenures = [];
        $consultantNamesByKey = [];
        $firmNames = $firms->keyBy('id')->map(fn (array $firm) => $firm['name']);
        $isKnownConsultant = fn (?string $name) => !in_array($consultantKey($name), ['', 'BILINMIYOR', 'ATANMAMIS'], true);
        $aliasesByKey = [];
        $rememberAlias = function (?string $name) use (&$aliasesByKey, $consultantKey, $isKnownConsultant): void {
            if (!$isKnownConsultant($name)) {
                return;
            }

            $display = trim((string) $name);
            $aliasesByKey[$consultantKey($display)][$display] = $display;
        };

        foreach ($logs as $log) {
            $from = $log->from_consultant;
            $to = $log->to_consultant;
            if (($from === null || $to === null)
                && preg_match("/(?:değiştirildi|devri):\\s*'([^']*)'\\s+yerine\\s+'([^']*)'\\s+atandı\\./u", $log->description, $matches)) {
                $from ??= $matches[1];
                $to ??= $matches[2];
            }

            $reason = $log->reason;
            if ($reason === null && preg_match('/Gerekçe:\\s*(.*)$/u', $log->description, $matches)) {
                $reason = $matches[1];
            }

            $firmId = (string) $log->firm_id;
            $firmName = $firmNames[$firmId] ?? 'Silinmiş tesis';
            $rememberAlias($from);
            $rememberAlias($to);
            $fromKey = $consultantKey($from);
            $toKey = $consultantKey($to);
            $fromIsKnown = $isKnownConsultant($from);
            $toIsKnown = $isKnownConsultant($to);
            $isSameConsultant = $fromKey === $toKey;
            $eventDate = $log->history_date
                ?? (str_starts_with((string) $reason, 'CSV_IMPORT:')
                    ? null
                    : $log->created_at?->toIso8601String());

            $incompleteEnd = $fromIsKnown && !$toIsKnown && $eventDate === null;
            if ($fromIsKnown && !$isSameConsultant && !$incompleteEnd) {
                if (isset($openTenures[$firmId][$fromKey])) {
                    [$openConsultantKey, $tenureIndex] = $openTenures[$firmId][$fromKey];
                    $tenuresByConsultant[$openConsultantKey][$tenureIndex]['left_at'] = $eventDate;
                    $tenuresByConsultant[$openConsultantKey][$tenureIndex]['handed_to'] = $toIsKnown ? $to : null;
                    $tenuresByConsultant[$openConsultantKey][$tenureIndex]['is_current'] = false;
                    unset($openTenures[$firmId][$fromKey]);
                } else {
                    $consultantNamesByKey[$fromKey] ??= $from;
                    $tenuresByConsultant[$fromKey][] = [
                        'firm_id' => $firmId,
                        'firm_name' => $firmName,
                        'received_at' => null,
                        'left_at' => $eventDate,
                        'received_from' => null,
                        'handed_to' => $toIsKnown ? $to : null,
                        'is_current' => false,
                    ];
                }
            }

            if ($toIsKnown && !$isSameConsultant) {
                $consultantNamesByKey[$toKey] ??= $to;
                $tenuresByConsultant[$toKey][] = [
                    'firm_id' => $firmId,
                    'firm_name' => $firmName,
                    'received_at' => $eventDate,
                    'left_at' => null,
                    'received_from' => $fromIsKnown ? $from : null,
                    'handed_to' => null,
                    'is_current' => false,
                ];
                $openTenures[$firmId][$toKey] = [$toKey, array_key_last($tenuresByConsultant[$toKey])];
            }

            $entry = [
                'id' => $log->id,
                'firm_id' => $firmId,
                'from' => $from ?? 'Bilinmiyor',
                'to' => $to ?? 'Bilinmiyor',
                'reason' => $reason,
                'actor' => $log->user?->name ?? 'Sistem',
                'created_at' => $log->created_at,
                'history_date' => $log->history_date,
            ];
            $historyByFirm[$log->firm_id][] = $entry;
            $history[] = $entry;
        }

        foreach ($firms as $firm) {
            $currentConsultant = (string) $firm['consultant'];
            $rememberAlias($currentConsultant);
            $currentKey = $consultantKey($currentConsultant);
            if (!$isKnownConsultant($currentConsultant)) {
                continue;
            }

            if (isset($openTenures[$firm['id']][$currentKey])) {
                [$openConsultantKey, $tenureIndex] = $openTenures[$firm['id']][$currentKey];
                $tenuresByConsultant[$openConsultantKey][$tenureIndex]['is_current'] = true;
                continue;
            }

            $consultantNamesByKey[$currentKey] ??= $currentConsultant;
            $tenuresByConsultant[$currentKey][] = [
                'firm_id' => (string) $firm['id'],
                'firm_name' => $firm['name'],
                'received_at' => null,
                'left_at' => null,
                'received_from' => null,
                'handed_to' => null,
                'is_current' => true,
            ];
        }

        $portfolioFields = function (array $assignments): array {
            $history = collect($assignments)->sortByDesc('received_at')->values();

            return [
                'assignmentHistory' => $history,
                'periodCount' => $history->count(),
                'pastFirmCount' => $history->where('is_current', false)->pluck('firm_id')->unique()->count(),
            ];
        };
        $aliasesFor = function (string $name) use ($aliasesByKey, $consultantKey): array {
            $key = $consultantKey($name);
            $official = mb_strtoupper(trim($name), 'UTF-8');

            return collect($aliasesByKey[$key] ?? [])
                ->reject(fn (string $alias) => mb_strtoupper($alias, 'UTF-8') === $official)
                ->sort()
                ->values()
                ->all();
        };

        $consultantRows = $consultants->map(function (User $consultant) use ($firms, $historyByFirm, $tenuresByConsultant, $consultantKey, $portfolioFields, $aliasesFor) {
            $key = $consultantKey($consultant->name);
            $assignedFirms = $firms
                ->filter(fn (array $firm) => (int) $firm['resolved_consultant_user_id'] === (int) $consultant->id)
                ->map(function (array $firm) use ($historyByFirm) {
                    $firm['history'] = $historyByFirm[$firm['id']] ?? [];
                    $firm['previousConsultant'] = $firm['history'][0]['from'] ?? null;

                    return $firm;
                })
                ->values();

            return [
                'id' => $consultant->id,
                'name' => $consultant->name,
                'active' => $consultant->active,
                'historical' => false,
                'firmCount' => $assignedFirms->count(),
                'firms' => $assignedFirms,
                'aliases' => $aliasesFor($consultant->name),
                ...$portfolioFields($tenuresByConsultant[$key] ?? []),
            ];
        });

        $knownConsultantKeys = $consultants
            ->map(fn (User $consultant) => $consultantKey($consultant->name))
            ->all();
        $historicalRows = [];
        foreach ($tenuresByConsultant as $nameKey => $assignments) {
            if (in_array($nameKey, $knownConsultantKeys, true)) {
                continue;
            }

            $name = $consultantNamesByKey[$nameKey];
            $historicalRows[] = [
                'id' => 'history-' . $nameKey,
                'name' => $name,
                'active' => false,
                'historical' => true,
                'firmCount' => 0,
                'firms' => [],
                'aliases' => $aliasesFor($name),
                ...$portfolioFields($assignments),
            ];
        }
        $historicalRows = collect($historicalRows)
            ->sortBy(fn (array $row) => $consultantKey($row['name']))
            ->values();
        $consultantRows = $consultantRows->concat($historicalRows);

        $unassignedFirms = $firms
            ->filter(fn (array $firm) => empty($firm['resolved_consultant_user_id']))
            ->values();
        $history = collect($history)
            ->map(function (array $entry) use ($firmNames) {
                $entry['firm_name'] = $firmNames[$entry['firm_id']] ?? 'Silinmiş tesis';

                return $entry;
            })
            ->sortByDesc(function (array $entry) {
                if ($entry['history_date']) {
                    return strlen($entry['history_date']) === 7
                        ? $entry['history_date'] . '-00'
                        : $entry['history_date'];
                }

                return str_starts_with((string) $entry['reason'], 'CSV_IMPORT:')
                    ? ''
                    : $entry['created_at'];
            })
            ->values();
        $historyByFirm = collect($historyByFirm)
            ->map(fn (array $entries) => collect($entries)
                ->sortByDesc(fn (array $entry) => $entry['history_date']
                    ? (strlen($entry['history_date']) === 7 ? $entry['history_date'] . '-00' : $entry['history_date'])
                    : (str_starts_with((string) $entry['reason'], 'CSV_IMPORT:') ? '' : $entry['created_at']))
                ->values());

        $consultantRows = $consultantRows->map(function (array $consultant) use ($historyByFirm) {
            $consultant['firms'] = collect($consultant['firms'])
                ->map(function (array $firm) use ($historyByFirm) {
                    $firm['history'] = $historyByFirm[$firm['id']] ?? collect();
                    $firm['previousConsultant'] = $firm['history'][0]['from'] ?? null;

                    return $firm;
                })
                ->values();

            return $consultant;
        })->values();

        return Inertia::render('DanismanTakibi', [
            'consultants' => $consultantRows,
            'unassignedFirms' => $unassignedFirms,
            'history' => $history,
            'summary' => [
                'consultants' => $consultants->count(),
                'activeConsultants' => $consultants->where('active', true)->count(),
                'inactiveConsultants' => $consultants->where('active', false)->count(),
                'firms' => $firms->count(),
                'unassignedFirms' => $unassignedFirms->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['error' => 'Yetkisiz işlem'], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'username' => ['nullable', 'string', 'max:50', 'unique:users,username', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'email' => 'nullable|email|max:255',
            'role' => 'required|in:admin,employee',
            'can_be_consultant' => 'sometimes|boolean',
            'password' => 'nullable|string|min:6',
            'module_accesses' => ['nullable', 'array'],
            'module_accesses.*' => ['nullable', 'in:advisor,viewer,coordinator'],
        ]);

        $tempPassword = $request->password ?: Str::random(10);

        $user = User::forceCreate([
            'name' => mb_strtoupper($request->name, 'UTF-8'),
            'username' => $this->makeUniqueUsername($request->input('username') ?: $request->name),
            'email' => $request->email,
            'role' => $request->role,
            'can_be_consultant' => $request->boolean('can_be_consultant', $request->role === 'employee'),
            'password' => Hash::make($tempPassword),
            'active' => 1,
            'must_change' => $request->password ? 0 : 1,
            'sess_ver' => 1,
            'cal_token' => Str::random(32)
        ]);

        $this->syncModuleAccesses($user, $request->input('module_accesses', []));

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'user_created',
            'description' => "Yeni kullanıcı eklendi: {$user->name} ({$user->role})",
            'ip_address' => $request->ip()
        ]);

        return response()->json(['ok' => true, 'password' => $tempPassword, 'user' => $user]);
    }

    public function update(Request $request, $id)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['error' => 'Yetkisiz işlem'], 403);
        }

        $user = User::findOrFail($id);
        $patch = $request->all();
        $request->validate([
            'can_be_consultant' => ['sometimes', 'boolean'],
        ]);
        $response = ['ok' => true];
        $logDetails = [];
        $hasAssignedFirms = $user->isConsultantCapable()
            && Firm::query()->where('consultant_user_id', $user->id)->get()
                ->contains(fn (Firm $firm) => !ComplianceEngine::isEngagementClosed($firm->data));

        $nextRole = isset($patch['role']) && in_array($patch['role'], ['admin', 'employee'], true)
            ? $patch['role']
            : $user->role;
        $nextConsultantCapability = array_key_exists('can_be_consultant', $patch)
            ? (bool) $patch['can_be_consultant']
            : ($nextRole === 'employee' && $user->role !== 'employee' ? true : (bool) $user->can_be_consultant);

        if ($hasAssignedFirms
            && (($user->active && array_key_exists('active', $patch) && !(bool) $patch['active'])
                || !$nextConsultantCapability)) {
            return response()->json([
                'error' => 'Bu danışmana atanmış tesisler var. Önce tesisleri devir işlemiyle başka bir danışmana aktarın.',
            ], 422);
        }

        if (isset($patch['email']) && $patch['email'] !== $user->email) {
            $user->email = $patch['email'];
            $logDetails[] = "E-posta güncellendi";
        }

        if (isset($patch['role']) && in_array($patch['role'], ['admin', 'employee']) && $user->role !== $patch['role']) {
            if ($user->role === 'admin') {
                $adminCount = User::where('role', 'admin')->where('active', true)->count();
                if ($adminCount <= 1) {
                    return response()->json(['error' => 'Son yöneticinin rolü değiştirilemez.'], 422);
                }
            }
            $logDetails[] = "Rol değiştirildi: {$user->role} -> {$patch['role']}";
            $user->role = $patch['role'];
            $user->sess_ver += 1; 
        }

        if ($user->can_be_consultant !== $nextConsultantCapability) {
            $user->can_be_consultant = $nextConsultantCapability;
            $logDetails[] = $nextConsultantCapability
                ? 'Danışman atama yetkisi açıldı'
                : 'Danışman atama yetkisi kapatıldı';
        }

        // DURUM DEĞİŞİKLİĞİ VE LOGLAMA
        if (isset($patch['active']) && (bool)$patch['active'] !== (bool)$user->active) {
            if ($user->role === 'admin' && $user->active) {
                $adminCount = User::where('role', 'admin')->where('active', true)->count();
                if ($adminCount <= 1) {
                    return response()->json(['error' => 'Son yönetici pasif yapılamaz.'], 422);
                }
            }
            $user->active = (bool)$patch['active'];
            $user->sess_ver += 1;
            
            $statusText = $user->active ? 'Aktif' : 'Pasif (İşten Ayrıldı / Arşiv)';
            $logDetails[] = "Durum değiştirildi: {$statusText}";
            
            // SİSTEM LOGLARINA KAYIT
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'user_status_changed',
                'description' => "{$user->name} adlı kullanıcının durumu '{$statusText}' olarak değiştirildi.",
                'ip_address' => $request->ip()
            ]);
        }

        if (isset($patch['resetPassword']) && $patch['resetPassword'] === true) {
            $newPassword = !empty($patch['new_password']) ? $patch['new_password'] : Str::random(10);
            $user->password = Hash::make($newPassword);
            $user->must_change = empty($patch['new_password']) ? 1 : 0;
            $user->sess_ver += 1;
            $response['password'] = $newPassword;
            $logDetails[] = "Şifre sıfırlandı";
            
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'user_password_reset',
                'description' => "{$user->name} adlı kullanıcının şifresi sıfırlandı.",
                'ip_address' => $request->ip()
            ]);
        }

        if (array_key_exists('module_accesses', $patch)) {
            $request->validate([
                'module_accesses' => ['array'],
                'module_accesses.*' => ['nullable', 'in:advisor,viewer,coordinator'],
            ]);
            $this->syncModuleAccesses($user, $patch['module_accesses']);
            $user->sess_ver += 1;
            $logDetails[] = 'Modül erişimleri güncellendi';
        }

        $user->save();

        if (count($logDetails) > 0 && !isset($patch['resetPassword'])) {
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'user_updated',
                'description' => "{$user->name} kullanıcısında değişiklik yapıldı: " . implode(', ', $logDetails),
                'ip_address' => $request->ip()
            ]);
        }

        return response()->json($response);
    }

    private function syncModuleAccesses(User $user, array $accesses): void
    {
        $modules = AppModule::query()->get(['id', 'key']);
        $tmgdId = $modules->firstWhere('key', 'tmgd')?->id;
        if ($tmgdId && ($accesses[$tmgdId] ?? null) === 'coordinator') {
            $existingCoordinator = ModuleUserAccess::query()->where('module_id', $tmgdId)->where('role', 'coordinator')
                ->where('user_id', '!=', $user->id)->first();
            if ($existingCoordinator) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'module_accesses' => 'TMGD Takip için yalnızca bir koordinatör seçilebilir. Önce mevcut koordinatörün rolünü kaldırın.',
                ]);
            }
        }

        DB::transaction(function () use ($user, $accesses, $modules, $tmgdId) {
            ModuleUserAccess::query()->where('user_id', $user->id)->delete();

            foreach ($modules as $module) {
                $role = $accesses[$module->id] ?? null;
                $allowedRoles = (int) $module->id === (int) $tmgdId
                    ? [AppModule::ROLE_ADVISOR, 'coordinator']
                    : [AppModule::ROLE_ADVISOR, AppModule::ROLE_VIEWER];
                if (!in_array($role, $allowedRoles, true)) {
                    continue;
                }

                ModuleUserAccess::create([
                    'user_id' => $user->id,
                    'module_id' => $module->id,
                    'role' => $role,
                ]);
            }
        });
    }

    private function makeUniqueUsername(string $value): string
    {
        $base = Str::of($value)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '.')->trim('.')->substr(0, 45)->toString();
        $base = $base !== '' ? $base : 'kullanici';
        $candidate = $base;
        $suffix = 2;

        while (User::where('username', $candidate)->exists()) {
            $candidate = Str::substr($base, 0, 45 - strlen((string) $suffix)) . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    public function handoverConsultant(Request $request, $id)
    {
        $request->validate([
            'replacement_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:500'],
            'deactivate' => ['sometimes', 'boolean'],
            'firm_ids' => ['sometimes', 'array', 'min:1'],
            'firm_ids.*' => ['string'],
        ]);

        $consultant = User::findOrFail($id);
        if (!$consultant->isConsultantCapable()) {
            return response()->json(['error' => 'Tesis devri yalnızca danışman hesaplarında yapılabilir.'], 422);
        }
        if ($consultant->id === $request->user()->id && ($request->boolean('deactivate') || $request->filled('replacement_user_id'))) {
            return response()->json(['error' => 'Kendi danışman hesabınızın görevini devredemezsiniz.'], 422);
        }

        $replacement = null;
        if ($request->filled('replacement_user_id')) {
            $replacement = User::findOrFail($request->integer('replacement_user_id'));
            if (!$replacement->isConsultantCapable() || !$replacement->active || $replacement->id === $consultant->id) {
                return response()->json(['error' => 'Devir yapılacak kişi aktif bir danışman olmalıdır.'], 422);
            }
        }
        $oldName = $consultant->name;
        $newName = $replacement?->name ?? 'Atanmamış';
        $reason = trim($request->string('reason')->toString());
        $deactivate = $request->boolean('deactivate');
        $firmQuery = Firm::query()->where('consultant_user_id', $consultant->id)->get()
            ->reject(fn (Firm $firm) => ComplianceEngine::isEngagementClosed($firm->data));
        if ($request->exists('firm_ids')) {
            $firmIds = array_values(array_unique($request->input('firm_ids', [])));
            $firms = $firmQuery->whereIn('id', $firmIds)->values();
            if ($firms->count() !== count($firmIds)) {
                return response()->json(['error' => 'Seçilen tesislerden bazıları bu danışmana ait değil.'], 422);
            }
        } else {
            $firms = $firmQuery->values();
        }
        if ($firms->isEmpty()) {
            return response()->json(['error' => 'Devredilecek tesis seçin.'], 422);
        }
        $remainingFirms = Firm::query()
            ->where('consultant_user_id', $consultant->id)
            ->get()
            ->contains(fn (Firm $firm) => !ComplianceEngine::isEngagementClosed($firm->data) && !$firms->pluck('id')->contains($firm->id));
        if ($deactivate && $remainingFirms) {
            return response()->json(['error' => 'Danışmanı pasife almak için bütün tesislerin devredilmesi gerekir.'], 422);
        }
        $transferredCount = 0;

        DB::transaction(function () use ($request, $consultant, $replacement, $firms, $oldName, $newName, $reason, $deactivate, &$transferredCount) {
            foreach ($firms as $firm) {
                $data = $firm->data;
                $data['updatedAt'] = now()->toDateTimeString();
                $data['updatedBy'] = $request->user()->name;
                unset($data['consultant']);
                $firm->consultant_user_id = $replacement?->id;
                $firm->data = $data;
                $firm->save();

                FirmLog::create([
                    'firm_id' => $firm->id,
                    'user_id' => $request->user()->id,
                    'action' => 'consultant_changed',
                    'description' => "Danışman devri: '{$oldName}' yerine '{$newName}' atandı. Gerekçe: {$reason}",
                    'from_consultant' => $oldName,
                    'to_consultant' => $newName,
                    'reason' => $reason,
                ]);
                $transferredCount++;
            }

            if ($deactivate && $consultant->active) {
                $consultant->active = false;
                $consultant->sess_ver += 1;
                $consultant->save();
            }

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'consultant_handover',
                'description' => "{$oldName} danışmanının {$transferredCount} tesisi {$newName} danışmanına devredildi. Gerekçe: {$reason}"
                    . ($deactivate ? ' Danışman hesabı pasife alındı.' : ''),
                'ip_address' => $request->ip(),
            ]);
        });

        return response()->json(['ok' => true, 'transferred' => $transferredCount]);
    }
}
