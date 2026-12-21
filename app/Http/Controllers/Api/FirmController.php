<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Firm;
use App\Models\Config;
use App\Models\User;
use App\Models\Visit;
use App\Models\FirmLog;
use App\Models\FirmNameChangeRequest;
use App\Services\ComplianceEngine;
use Carbon\Carbon;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class FirmController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        
        $query = Firm::query()->with('consultant:id,name,username')->visibleTo($user);
        
        $firmsRaw = $query->get(); 
        $firms = [];

        foreach ($firmsRaw as $firm) {
            $firms[] = [
                'id' => $firm->id,
                'name' => $firm->data['name'] ?? 'İsimsiz Tesis',
                'consultant' => $firm->consultantName(),
                'consultant_user_id' => $firm->consultant_user_id,
                'sector' => $firm->data['sector'] ?? '',
                'status' => $firm->data['status'] ?? 'aktif',
                'contractDate' => $firm->data['contractDate'] ?? null,
                'serviceStartedAt' => $firm->data['serviceStartedAt'] ?? null,
                'serviceEndedAt' => $firm->data['serviceEndedAt'] ?? null,
            ];
        }

        usort($firms, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        $consultants = User::activeModuleConsultants('environment')
            ->orderBy('name')->get(['id', 'name', 'username']);

        $nameChangeRequests = $user->role === 'admin'
            ? FirmNameChangeRequest::with(['firm', 'requester:id,name'])
                ->where('status', 'pending')->latest()->get()->map(fn ($change) => [
                    'id' => $change->id,
                    'firm_id' => $change->firm_id,
                    'current_name' => $change->firm?->data['name'] ?? 'İsimsiz Tesis',
                    'proposed_name' => $change->proposed_name,
                    'reason' => $change->reason,
                    'requester' => $change->requester?->name ?? 'Kullanıcı',
                    'created_at' => $change->created_at,
                ])->values()
            : [];

        return Inertia::render('Tesisler', [
            'firms' => $firms,
            'consultants' => $consultants,
            'nameChangeRequests' => $nameChangeRequests,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        
        $request->validate([
            'name' => 'required|string|max:255',
            'sector' => 'nullable|string|max:255',
            'consultant_user_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if ($value && !User::activeModuleConsultants('environment')->whereKey($value)->exists()) {
                    $fail('Atanacak danışmanın Çevre Takip modülünde danışman izni olmalıdır.');
                }
            }],
        ]);

        $id = uniqid(); 
        
        $items = [];
        foreach (ComplianceEngine::keys() as $k) {
            $items[$k] = ['s' => null];
        }

        $firmData = [
            'name' => mb_strtoupper(trim($request->name), 'UTF-8'),
            'sector' => mb_strtoupper(trim($request->sector ?? ''), 'UTF-8'),
            'status' => 'aktif',
            'note' => '',
            'contact' => '',
            'profile' => [],
            'items' => $items,
            'updatedAt' => now()->toDateTimeString(),
            'updatedBy' => $user->name
        ];

        $consultantId = $user->role === 'admin' ? $request->integer('consultant_user_id') : $user->id;
        if ($consultantId && !User::activeModuleConsultants('environment')->whereKey($consultantId)->exists()) {
            return response()->json(['error' => 'Atanacak danışmanın Çevre Takip modülünde danışman izni olmalıdır.'], 422);
        }

        Firm::create(['id' => $id, 'consultant_user_id' => $consultantId ?: null, 'data' => $firmData]);

        return response()->json(['ok' => true, 'id' => $id]);
    }

    public function show(Request $request, $id)
    {
        $firm = Firm::with('consultant:id,name,username')->findOrFail($id);
        $user = $request->user();

        // YETKİSİZ ERİŞİM KONTROLÜ (Sayfa yönlendirmeli)
        if ($user->role !== 'admin' && !$firm->isAssignedTo($user)) {
            return redirect()->route('firms.index')->with('error', 'Bu tesise erişim yetkiniz yok.');
        }

        $firmData = $firm->data;
        $firmData['id'] = $firm->id;
        $firmData['consultant'] = $firm->consultantName();
        $firmData['consultant_user_id'] = $firm->consultant_user_id;
        $pendingNameChange = FirmNameChangeRequest::query()
            ->where('firm_id', $firm->id)->where('status', 'pending')->latest()->first();
        $firmData['pendingNameChange'] = $pendingNameChange ? [
            'proposed_name' => $pendingNameChange->proposed_name,
            'reason' => $pendingNameChange->reason,
            'created_at' => $pendingNameChange->created_at,
        ] : null;

        if (!isset($firmData['items'])) $firmData['items'] = [];
        foreach (ComplianceEngine::keys() as $k) {
            if (!isset($firmData['items'][$k])) {
                $firmData['items'][$k] = [];
            }
            if (ComplianceEngine::isLegacyItemStatus($firmData['items'][$k])) {
                $firmData['items'][$k]['s'] = null;
                $firmData['items'][$k]['d'] = null;
                $firmData['items'][$k]['note'] = null;
                unset($firmData['items'][$k]['v']);
            }
            $firmData['items'][$k]['s'] = $firmData['items'][$k]['s'] ?? null;
            $firmData['items'][$k]['d'] = $firmData['items'][$k]['d'] ?? null;
            $firmData['items'][$k]['note'] = $firmData['items'][$k]['note'] ?? null;
        }
        
        if (!isset($firmData['profile'])) $firmData['profile'] = [];
        $firmData['profile']['cedKarari'] = $firmData['profile']['cedKarari'] ?? '';
        $firmData['profile']['cedTarihi'] = $firmData['profile']['cedTarihi'] ?? null;
        if (is_string($firmData['profile']['cedKarari'])
            && ComplianceEngine::isLegacyMissingValue($firmData['profile']['cedKarari'])) {
            $firmData['profile']['cedKarari'] = '';
            $firmData['profile']['cedTarihi'] = null;
        }
        $firmData['profile']['atiksuKurum'] = $firmData['profile']['atiksuKurum'] ?? '';
        $firmData['profile']['izinKonusu'] = $firmData['profile']['izinKonusu'] ?? '';
        $firmData['profile']['ekomvetPeriyot'] = $firmData['profile']['ekomvetPeriyot'] ?? '6_ay';
        $firmData['profile']['izinBelgeTuru'] = $firmData['profile']['izinBelgeTuru'] ?? 'izin';
        $firmData['profile']['gfbTarihi'] = $firmData['profile']['gfbTarihi'] ?? null;
        $firmData['profile']['permitTopicKeys'] = $firmData['profile']['permitTopicKeys'] ?? [];
        $firmData['profile']['licenseTopicKeys'] = $firmData['profile']['licenseTopicKeys'] ?? [];
        $firmData['profile']['taxOffice'] = $firmData['profile']['taxOffice'] ?? '';
        $firmData['profile']['taxNumber'] = $firmData['profile']['taxNumber'] ?? '';
        $firmData['profile']['contactName'] = $firmData['profile']['contactName'] ?? ($firmData['contact'] ?? '');
        $firmData['profile']['phone'] = $firmData['profile']['phone'] ?? '';
        $firmData['profile']['email'] = $firmData['profile']['email'] ?? '';
        $firmData['profile']['address'] = $firmData['profile']['address'] ?? '';
        $firmData['contractDate'] = $firmData['contractDate'] ?? null;
        $firmData['serviceStartedAt'] = $firmData['serviceStartedAt'] ?? null;
        $firmData['serviceEndedAt'] = $firmData['serviceEndedAt'] ?? null;

        $today = Carbon::today();
        $cfgRow = Config::find('main');
        $cfg = array_merge(ComplianceEngine::DEFAULT_CFG, $cfgRow ? $cfgRow->v : []);

        $ev = ComplianceEngine::evaluateFirm($firmData, $today, $cfg);
        $environmentPermitCatalog = config('environment_permit_catalog');
        $topicOptions = static fn (array $topics): array => array_map(
            static fn (array $topic): array => [
                'key' => $topic['key'],
                'group' => $topic['group'],
                'service' => $topic['service'],
                'label' => $topic['label'],
            ],
            $topics,
        );

        return Inertia::render('FirmaDetay', [
            'announcements' => ComplianceEngine::canVerifyWastewaterAnnually($firmData)
                ? array_values(array_filter(AnnouncementController::visible($request), fn ($announcement) => $announcement['context'] === 'wastewater'))
                : [],
            'firm' => $firmData,
            'canVerifyWastewater' => ComplianceEngine::canVerifyWastewaterAnnually($firmData),
            'wastewaterVerification' => ComplianceEngine::wastewaterVerification($firmData, Carbon::today(\App\Services\BusinessCalendar::TIMEZONE)),
            'consultants' => $user->role === 'admin'
                ? User::activeModuleConsultants('environment')->orderBy('name')->get(['id', 'name', 'username'])
                : [],
            'evaluations' => $ev,
            'meta' => [
                'obligations' => ComplianceEngine::getAll(),
                'stateL' => ComplianceEngine::STATE_L,
                'permitTopics' => $topicOptions($environmentPermitCatalog['permits']),
                'licenseTopics' => $topicOptions($environmentPermitCatalog['licenses']),
            ],
            'canEdit' => $user->role === 'admin' || $firm->isAssignedTo($user),
            'canManageEngagement' => $user->role === 'admin',
        ]);
    }

    public function updateWastewaterVerification(Request $request, string $id)
    {
        $action = $request->validate(['action' => 'required|in:enable,disable,confirm'])['action'];
        $user = $request->user();

        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $action, $user) {
            $firm = Firm::query()->lockForUpdate()->findOrFail($id);
            abort_unless($user->role === 'admin' || $firm->isAssignedTo($user), 403);
            $data = $firm->data;
            if ($action === 'disable') {
                unset($data['wastewaterVerification']);
            } else {
                abort_unless(ComplianceEngine::canVerifyWastewaterAnnually($data), 422, 'Yıllık doğrulama için OSB dışı kurum ve belge tarihi gerekir.');
                if ($action === 'enable') {
                    $data['wastewaterVerification'] ??= ['enabled' => true];
                } else {
                    abort_unless(!empty($data['wastewaterVerification']['enabled']), 422, 'Önce yıllık doğrulamayı açın.');
                    $data['wastewaterVerification'] = [
                        'enabled' => true,
                        'confirmedAt' => now(\App\Services\BusinessCalendar::TIMEZONE)->toDateString(),
                        'confirmedBy' => $user->name,
                        'documentDate' => $data['items']['atiksuGorus']['d'],
                    ];
                }
            }
            $firm->data = $data;
            $firm->save();
        });

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        $firm = Firm::with('consultant:id,name,username')->findOrFail($id);
        $data = $firm->data;

        if ($user->role !== 'admin' && !$firm->isAssignedTo($user)) {
            return response()->json(['error' => 'Yetkisiz işlem'], 403);
        }

        $patch = $request->all();
        $hasConsultantPatch = array_key_exists('consultant_user_id', $patch);
        $hasLegacyConsultantPatch = array_key_exists('consultant', $patch);
        if (($hasConsultantPatch || $hasLegacyConsultantPatch) && $user->role !== 'admin') {
            return response()->json(['error' => 'Danışman atamasını yalnızca yöneticiler değiştirebilir.'], 403);
        }
        if ($hasLegacyConsultantPatch) {
            return response()->json(['error' => 'Danışman ataması kullanıcı kimliğiyle yapılmalıdır.'], 422);
        }

        $request->validate([
            'sector' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:5000'],
            'profile' => ['nullable', 'array'],
            'profile.ekomvetPeriyot' => ['sometimes', 'in:6_ay,1_yil'],
            'profile.izinBelgeTuru' => ['sometimes', 'in:izin,gfb'],
            'profile.izinKonusu' => ['sometimes', 'nullable', \Illuminate\Validation\Rule::in(['İZİN EK-1', 'İZİN EK-2', 'KAPSAMDIŞI'])],
            'profile.gfbTarihi' => ['nullable', 'date'],
            'profile.permitTopicKeys' => ['sometimes', 'array', 'max:20'],
            'profile.permitTopicKeys.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in(array_column(config('environment_permit_catalog.permits'), 'key'))],
            'profile.licenseTopicKeys' => ['sometimes', 'array', 'max:100'],
            'profile.licenseTopicKeys.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in(array_column(config('environment_permit_catalog.licenses'), 'key'))],
            'items' => ['nullable', 'array'],
            'consultant_user_id' => ['nullable', 'integer', function ($attribute, $value, $fail) {
                if ($value && !User::activeModuleConsultants('environment')->whereKey($value)->exists()) {
                    $fail('Atanacak danışmanın Çevre Takip modülünde danışman izni olmalıdır.');
                }
            }],
        ]);

        $oldConsultant = $firm->consultantName();

        if (isset($patch['sector'])) $data['sector'] = mb_strtoupper(trim($patch['sector']), 'UTF-8');
        if (array_key_exists('note', $patch)) $data['note'] = trim((string) $patch['note']);
        if (isset($patch['profile'])) $data['profile'] = array_merge($data['profile'] ?? [], $patch['profile']);

        if ($hasConsultantPatch) {
            $newConsultantId = $patch['consultant_user_id'] ?: null;
            $newConsultant = $newConsultantId
                ? User::activeModuleConsultants('environment')->find($newConsultantId)
                : null;
            if ($newConsultantId && !$newConsultant) {
                return response()->json(['error' => 'Atanacak danışmanın Çevre Takip modülünde danışman izni olmalıdır.'], 422);
            }

            $newConsultantLabel = $newConsultant?->name ?? 'Atanmamış';

            if ((int) $firm->consultant_user_id !== (int) $newConsultantId) {
            
                FirmLog::create([
                    'firm_id' => $firm->id,
                    'user_id' => $user->id,
                    'action' => 'consultant_changed',
                    'description' => "Danışman değiştirildi: '{$oldConsultant}' yerine '{$newConsultantLabel}' atandı.",
                    'from_consultant' => $oldConsultant,
                    'to_consultant' => $newConsultantLabel,
                ]);
            
                $firm->consultant_user_id = $newConsultantId;
            }
        }

        if (isset($patch['items'])) {
            foreach ($patch['items'] as $k => $it) {
                if (!in_array($k, ComplianceEngine::keys())) continue;
                if (ComplianceEngine::isLegacyItemStatus($it)) {
                    $it['s'] = null;
                    $it['d'] = null;
                }
                
                $data['items'][$k]['s'] = $it['s'] ?? null;
                $data['items'][$k]['d'] = $it['d'] ?? null;
                $data['items'][$k]['note'] = $it['note'] ?? null;
                
                if ($it['s'] !== 'tarih' && $it['s'] !== 'muaf') {
                    $data['items'][$k]['d'] = null;
                }
                
                $data['items'][$k]['u'] = now()->toDateTimeString();
                $data['items'][$k]['ub'] = $user->name;
            }
        }

        $data['updatedAt'] = now()->toDateTimeString();
        $data['updatedBy'] = $user->name;
        unset($data['consultant']);
        $firm->data = $data;
        $firm->save();

        return response()->json(['ok' => true]);
    }

    public function requestNameChange(Request $request, string $id)
    {
        $user = $request->user();
        $firm = Firm::findOrFail($id);
        if ($user->role !== 'admin' && !$firm->isAssignedTo($user)) {
            return response()->json(['error' => 'Bu tesis için unvan değişikliği talep etme yetkiniz yok.'], 403);
        }

        $validated = $request->validate([
            'proposed_name' => ['required', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $proposedName = mb_strtoupper(trim($validated['proposed_name']), 'UTF-8');
        $currentName = trim((string) ($firm->data['name'] ?? ''));
        if (mb_strtolower($proposedName, 'UTF-8') === mb_strtolower($currentName, 'UTF-8')) {
            return response()->json(['error' => 'Yeni unvan mevcut unvanla aynı.'], 422);
        }

        $pending = FirmNameChangeRequest::where('firm_id', $firm->id)->where('status', 'pending')->exists();
        if ($pending) {
            return response()->json(['error' => 'Bu tesis için zaten yönetici onayında bir unvan değişikliği talebi var.'], 422);
        }

        FirmNameChangeRequest::create([
            'firm_id' => $firm->id,
            'requested_by' => $user->id,
            'proposed_name' => $proposedName,
            'reason' => trim((string) ($validated['reason'] ?? '')) ?: null,
        ]);

        FirmLog::create([
            'firm_id' => $firm->id,
            'user_id' => $user->id,
            'action' => 'name_change_requested',
            'description' => "Tesis unvanı değişikliği talep edildi: '{$currentName}' → '{$proposedName}'.",
        ]);

        return response()->json(['ok' => true]);
    }

    public function decideNameChange(Request $request, FirmNameChangeRequest $nameChangeRequest, string $decision)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['error' => 'Unvan değişikliği taleplerini yalnızca yöneticiler sonuçlandırabilir.'], 403);
        }
        if (!in_array($decision, ['approve', 'reject'], true)) {
            return response()->json(['error' => 'Geçersiz karar.'], 422);
        }

        $validated = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);

        return DB::transaction(function () use ($request, $nameChangeRequest, $decision, $validated) {
            $change = FirmNameChangeRequest::query()->lockForUpdate()->findOrFail($nameChangeRequest->id);
            if ($change->status !== 'pending') {
                return response()->json(['error' => 'Bu talep daha önce sonuçlandırılmış.'], 422);
            }
            $firm = Firm::query()->lockForUpdate()->findOrFail($change->firm_id);
            $data = $firm->data;
            $oldName = $data['name'] ?? 'İsimsiz Tesis';
            $user = $request->user();

            if ($decision === 'approve') {
                $data['name'] = $change->proposed_name;
                $data['updatedAt'] = now()->toDateTimeString();
                $data['updatedBy'] = $user->name;
                $firm->data = $data;
                $firm->save();
            }

            $change->status = $decision === 'approve' ? 'approved' : 'rejected';
            $change->reviewed_by = $user->id;
            $change->reviewed_at = now();
            $change->review_note = trim((string) ($validated['review_note'] ?? '')) ?: null;
            $change->save();

            FirmLog::create([
                'firm_id' => $firm->id,
                'user_id' => $user->id,
                'action' => $decision === 'approve' ? 'name_change_approved' : 'name_change_rejected',
                'description' => $decision === 'approve'
                    ? "Yönetici tarafından tesis unvanı '{$oldName}' → '{$change->proposed_name}' olarak değiştirildi."
                    : "Tesis unvanı değişikliği talebi reddedildi: '{$change->proposed_name}'." . ($change->review_note ? " Not: {$change->review_note}" : ''),
            ]);

            return response()->json(['ok' => true]);
        });
    }

    public function updateEngagement(Request $request, $id)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['error' => 'Çalışma tarihlerini yalnızca yönetici değiştirebilir.'], 403);
        }

        $validated = $request->validate([
            'contract_date' => ['nullable', 'date_format:Y-m-d'],
            'started_at' => ['nullable', 'date_format:Y-m-d'],
            'ended_at' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $startedAt = $validated['started_at'] ?? null;
        $endedAt = $validated['ended_at'] ?? null;
        if ($startedAt && $endedAt && $endedAt < $startedAt) {
            return response()->json(['error' => 'Çalışma bitişi, çalışmaya başlama tarihinden önce olamaz.'], 422);
        }

        $firm = Firm::findOrFail($id);
        $data = $firm->data;
        $previousEnd = $data['serviceEndedAt'] ?? null;
        $data['contractDate'] = $validated['contract_date'] ?? null;
        $data['serviceStartedAt'] = $startedAt;
        $data['serviceEndedAt'] = $endedAt;
        $data['status'] = $endedAt ? 'sonlandi' : 'aktif';
        $data['updatedAt'] = now()->toDateTimeString();
        $data['updatedBy'] = $request->user()->name;
        $firm->data = $data;
        $firm->save();

        $period = ($startedAt ? Carbon::parse($startedAt)->format('d.m.Y') : 'başlangıç belirtilmedi')
            . ' - '
            . ($endedAt ? Carbon::parse($endedAt)->format('d.m.Y') : 'devam ediyor');
        FirmLog::create([
            'firm_id' => $firm->id,
            'user_id' => $request->user()->id,
            'action' => $endedAt && !$previousEnd ? 'engagement_ended' : 'engagement_updated',
            'description' => $endedAt && !$previousEnd
                ? "Çalışma sonlandırıldı. Dönem: {$period}."
                : "Çalışma dönemi güncellendi. Dönem: {$period}.",
        ]);

        return response()->json(['ok' => true, 'status' => $data['status']]);
    }

    public function archive(Request $request, $id)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['error' => 'Sadece yöneticiler arşivleyebilir.'], 403);
        }

        $firm = Firm::findOrFail($id);
        $data = $firm->data;
        
        $currentStatus = $data['status'] ?? 'aktif';
        $newStatus = ($currentStatus === 'aktif') ? 'arsiv' : 'aktif';
        
        $data['status'] = $newStatus;
        $firm->data = $data;
        $firm->save();

        return response()->json(['ok' => true, 'status' => $newStatus]);
    }

    public function destroy(Request $request, $id)
    {
        if ($request->user()->role !== 'admin') {
            return response()->json(['error' => 'Sadece yöneticiler tesis silebilir.'], 403);
        }

        $firm = Firm::findOrFail($id);
        Visit::where('firm_id', $id)->delete();
        FirmLog::where('firm_id', $id)->delete();
        $firm->delete();

        return response()->json(['ok' => true]);
    }

    public function getLogs(Request $request, $id)
    {
        $user = $request->user();
        $firm = Firm::with('consultant:id,name,username')->findOrFail($id);

        if ($user->role !== 'admin' && !$firm->isAssignedTo($user)) {
            return response()->json(['error' => 'Yetkisiz işlem'], 403);
        }

        $logs = FirmLog::with('user')
            ->where('firm_id', $id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['logs' => $logs]);
    }
}
