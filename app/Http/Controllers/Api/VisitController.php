<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Visit;
use App\Models\Firm;
use App\Models\User;
use App\Models\ActivityLog;
use App\Models\VisitApprovalRequest;
use App\Services\BusinessCalendar;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class VisitController extends Controller
{
    public function __construct(private readonly BusinessCalendar $calendar)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        
        // Danışmanları ID ve İsim olarak çekiyoruz
        $consultants = [];
        if ($user->role === 'admin') {
            $consultants = User::activeModuleConsultants('environment')->select('id', 'name', 'username')->orderBy('name')->get()->toArray();
        }

        $query = Firm::query()->with('consultant:id,name')->visibleTo($user);
        $firmsRaw = $query->get();
        
        $firms = [];
        foreach ($firmsRaw as $f) {
            $data = is_array($f->data) ? $f->data : json_decode($f->data, true);
            if ($data) {
                $firms[] = [
                    'id' => $f->id, 
                    'name' => $data['name'] ?? 'İsimsiz Tesis',
                    'consultant' => $f->consultantName(),
                    'consultant_user_id' => $f->consultant_user_id,
                ];
            }
        }

        $approvalRequests = $user->role === 'admin'
            ? VisitApprovalRequest::with(['firm', 'assignedUser:id,name', 'requestedBy:id,name', 'visit'])
                ->where('status', 'pending')->orderBy('visit_date')->orderBy('created_at')->get()
                ->map(function (VisitApprovalRequest $request) {
                    $firmData = is_array($request->firm?->data) ? $request->firm->data : [];
                    $permitScope = mb_strtoupper(trim((string) ($firmData['profile']['izinKonusu'] ?? '')), 'UTF-8');
                    $normalizedPermitScope = preg_replace('/[^A-Z0-9]/u', '', $permitScope) ?? $permitScope;
                    $monthlyLimit = str_contains($normalizedPermitScope, 'EK1') ? 2 : 1;
                    $monthStart = $request->visit_date->copy()->startOfMonth()->toDateString();
                    $monthEnd = $request->visit_date->copy()->endOfMonth()->toDateString();
                    $monthlyCount = Visit::query()->where('firm_id', (string) $request->firm_id)
                        ->whereBetween('visit_date', [$monthStart, $monthEnd])->count()
                        + VisitApprovalRequest::query()->where('firm_id', (string) $request->firm_id)
                            ->whereBetween('visit_date', [$monthStart, $monthEnd])->where('status', 'pending')
                            ->whereNull('visit_id')->where(fn ($query) => $query->whereNull('request_type')->orWhereIn('request_type', ['create', 'monthly_override']))->count();

                    return [
                        'id' => $request->id,
                        'request_type' => $request->request_type ?? 'create',
                        'visit_id' => $request->visit_id,
                        'firm_id' => $request->firm_id,
                        'firm_name' => $firmData['name'] ?? 'Bilinmeyen tesis',
                        'permit_scope' => $permitScope ?: 'Belirtilmemiş (Ek-2 sınırı uygulanıyor)',
                        'monthly_visit_count' => $monthlyCount,
                        'monthly_visit_limit' => $monthlyLimit,
                        'assigned_user_id' => $request->assigned_user_id,
                        'assigned_user' => $request->assignedUser?->name ?? 'Bilinmiyor',
                        'requested_by' => $request->requestedBy?->name ?? 'Bilinmiyor',
                        'visit_date' => $request->visit_date->toDateString(),
                        'title' => $request->title ?? 'Tesis Ziyareti',
                        'notes' => $request->notes,
                        'request_reason' => $request->request_reason,
                        'visit_notes' => $request->visit?->notes,
                        'ministry_transfer_status' => $request->visit?->ministry_transfer_status,
                        'created_at' => $request->created_at?->toIso8601String(),
                    ];
                })->values()
            : [];

        $approvalNotices = VisitApprovalRequest::with('firm:id,data', 'reviewer:id,name')
            ->where('requested_by_user_id', $user->id)
            ->where('request_type', 'delete')
            ->whereIn('status', ['approved', 'rejected', 'expired'])
            ->whereNull('requester_notified_at')
            ->orderByDesc('reviewed_at')->get()
            ->map(function (VisitApprovalRequest $approval) {
                $firmData = is_array($approval->firm?->data) ? $approval->firm->data : [];

                return [
                    'id' => $approval->id,
                    'firm_name' => $firmData['name'] ?? 'Silinen/erişilemeyen tesis',
                    'visit_date' => $approval->visit_date->toDateString(),
                    'status' => $approval->status,
                    'reviewed_at' => $approval->reviewed_at?->toIso8601String(),
                    'reviewed_by' => $approval->reviewer?->name ?? 'Yönetici',
                    'decision_note' => $approval->decision_note,
                ];
            })->values();

        return Inertia::render('ZiyaretTakvimi', [
            'firms' => $firms,
            'consultants' => $consultants,
            'approvalRequests' => $approvalRequests,
            'approvalNotices' => $approvalNotices,
            'holidays' => $this->calendar->blockedDates(now(BusinessCalendar::TIMEZONE)->year - 1, now(BusinessCalendar::TIMEZONE)->year + 3),
            'isAdmin' => $user->role === 'admin',
            'timezone' => BusinessCalendar::TIMEZONE,
        ]);
    }

    public function getEvents(Request $request)
    {
        $user = $request->user();
        $consultantFilter = $request->query('consultant', 'all');
        $range = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        abort_if(Carbon::parse($range['from'])->diffInDays(Carbon::parse($range['to'])) > 62, 422, 'Takvimde en fazla 63 günlük aralık görüntülenebilir.');
        
        $query = Visit::with(['firm', 'user', 'completedBy:id,name']);
        $query->whereBetween('visit_date', [$range['from'], $range['to']]);
        if ($user->role === 'admin') {
            $query->with('ministryEnteredBy:id,name');
        }

        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        } elseif ($consultantFilter !== 'all') {
            $query->where('user_id', (int) $consultantFilter);
        }

        $visits = $query->get();
        $pendingDeletionIds = VisitApprovalRequest::query()
            ->where('request_type', 'delete')
            ->where('status', 'pending')
            ->whereIn('visit_id', $visits->modelKeys())
            ->pluck('visit_id')
            ->map(fn ($id) => (string) $id)
            ->all();
        $pendingDeletionLookup = array_fill_keys($pendingDeletionIds, true);

        $events = $visits->map(function($v) use ($user, $pendingDeletionLookup) {
            $firmName = ($v->firm && isset($v->firm->data['name'])) ? $v->firm->data['name'] : 'Bilinmeyen Tesis';
            $userName = $v->user ? $v->user->name : 'Bilinmiyor';
            $visitTitle = $v->title ?? 'Ziyaret';

            $event = [
                'id' => $v->id,
                'title' => ($v->completed_at ? '✓ ' : '') . $firmName . ' - ' . $visitTitle,
                'start' => $v->visit_date,
                'allDay' => true,
                'backgroundColor' => $v->completed_at ? '#047857' : (filled(trim((string) $v->notes)) ? '#d97706' : '#4f46e5'),
                'borderColor' => $v->completed_at ? '#065f46' : (filled(trim((string) $v->notes)) ? '#b45309' : '#4f46e5'),
                'textColor' => '#ffffff',
                'classNames' => filled(trim((string) $v->notes)) ? ['visit-has-note'] : [],
                'extendedProps' => [
                    'user_id' => $v->user_id,
                    'firm_name' => $firmName,
                    'notes' => trim((string) $v->notes),
                    'consultant' => $userName,
                    'is_completed' => (bool) $v->completed_at,
                    'completed_at' => $v->completed_at?->toIso8601String(),
                    'completed_by' => $v->completedBy?->name,
                ]
            ];

            $deletionPending = isset($pendingDeletionLookup[(string) $v->id]);
            $event['extendedProps']['deletion_pending'] = $deletionPending;
            if ($deletionPending) {
                $event['classNames'][] = 'visit-deletion-pending';
            }

            if ($user->role === 'admin') {
                $snapshot = $v->ministry_transfer_snapshot ?? [];
                $currentSnapshot = [
                    'firm_id' => (string) $v->firm_id,
                    'user_id' => (int) $v->user_id,
                    'visit_date' => Carbon::parse($v->visit_date)->toDateString(),
                    'notes' => trim((string) $v->notes),
                ];
                $snapshotMatches = (string) ($snapshot['firm_id'] ?? '') === $currentSnapshot['firm_id']
                    && (int) ($snapshot['user_id'] ?? 0) === $currentSnapshot['user_id']
                    && ($snapshot['visit_date'] ?? '') === $currentSnapshot['visit_date']
                    && ($snapshot['notes'] ?? '') === $currentSnapshot['notes'];
                $transferStatus = $v->ministry_transfer_status ?? 'untracked';
                if ($transferStatus === 'entered' && !$snapshotMatches) {
                    $transferStatus = 'stale';
                }

                $event['borderColor'] = match ($transferStatus) {
                    'pending' => '#b91c1c',
                    'stale' => '#9a3412',
                    'entered' => '#15803d',
                    default => '#64748b',
                };
                $event['classNames'][] = 'visit-ministry-' . $transferStatus;
                $event['extendedProps']['ministry_transfer_status'] = $transferStatus;
                $event['extendedProps']['ministry_entered_at'] = $v->ministry_entered_at?->toIso8601String();
                $event['extendedProps']['ministry_entered_by'] = $v->ministryEnteredBy?->name;
            }

            return $event;
        });

        return response()->json(['events' => $events]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'firm_id' => 'required|exists:firms,id',
            'visit_date' => 'required|date_format:Y-m-d',
            'title' => 'nullable|string|max:255',
            'notes' => [$request->boolean('request_approval') ? 'required' : 'nullable', 'string', 'max:5000'],
            'request_approval' => 'sometimes|boolean',
            'admin_override' => 'sometimes|boolean',
            'user_id' => 'nullable|exists:users,id' // ID kontrolü
        ]);

        $user = $request->user();
        $today = Carbon::now(BusinessCalendar::TIMEZONE)->toDateString();
        if ($request->visit_date <= $today) {
            return response()->json(['error' => 'Ziyaret yalnızca yarın ve sonraki tarihler için planlanabilir.'], 422);
        }

        $firm = Firm::findOrFail($request->firm_id);
        $firmData = is_array($firm->data) ? $firm->data : json_decode($firm->data, true);
        
        $userId = ($user->role === 'admin' && $request->user_id) ? $request->user_id : $user->id;
        $targetUser = User::find($userId);
        $firmConsultant = $firm->consultantName();
        
        if (!$targetUser || (int) $firm->consultant_user_id !== (int) $targetUser->id) {
            $targetName = $targetUser?->name ?? 'seçilen kullanıcı';
            return response()->json(['error' => "UYARI: Seçtiğiniz tesis '{$firmConsultant}' danışmanına aittir. Ziyaret '{$targetName}' adına planlanamaz."], 422);
        }

        $dateString = $request->visit_date; 
        $date = Carbon::parse($dateString);

        if ($date->isWeekend()) {
            return response()->json(['error' => 'Hafta sonları (Cumartesi/Pazar) ziyaret planlanamaz.'], 422);
        }

        if ($this->calendar->isBlockedDate($dateString)) {
            return response()->json(['error' => 'Seçtiğiniz gün resmi tatildir, ziyaret planlanamaz.'], 422);
        }

        $existingVisit = Visit::with(['firm:id,data'])->where('user_id', $userId)->whereDate('visit_date', $dateString)->first();
        if ($existingVisit) {
            if ($request->boolean('request_approval')) {
                abort_if($user->role === 'admin', 403, 'Yönetici kendi hesabından onay isteği gönderemez.');
                $notes = trim((string) $request->input('notes'));
                if ($notes === '') {
                    return response()->json(['error' => 'Yöneticiye göndermeden önce açıklama notu yazın.'], 422);
                }

                $approval = DB::transaction(function () use ($user, $userId, $request, $dateString, $notes) {
                    User::query()->lockForUpdate()->findOrFail($userId);
                    $stillConflicted = Visit::where('user_id', $userId)->whereDate('visit_date', $dateString)->exists();
                    if (!$stillConflicted) return 'conflict_cleared';

                    $pending = VisitApprovalRequest::where('assigned_user_id', $userId)
                        ->where('firm_id', (string) $request->firm_id)
                        ->whereDate('visit_date', $dateString)
                        ->where('status', 'pending')
                        ->where(fn ($query) => $query->whereNull('request_type')->orWhereIn('request_type', ['create', 'monthly_override']))
                        ->exists();
                    if ($pending) return null;

                    return VisitApprovalRequest::create([
                        'firm_id' => (string) $request->firm_id,
                        'assigned_user_id' => $userId,
                        'requested_by_user_id' => $user->id,
                        'visit_date' => $dateString,
                        'title' => $request->title ?? 'Tesis Ziyareti',
                        'notes' => $notes,
                        'status' => 'pending',
                    ]);
                });

                if ($approval === 'conflict_cleared') {
                    return response()->json([
                        'conflict_cleared' => true,
                        'error' => 'Aynı gün çakışması artık bulunmuyor. Kaydet düğmesine yeniden basarak normal şekilde devam edin.',
                    ], 409);
                }

                if (!$approval) {
                    return response()->json(['error' => 'Bu tesis ve gün için zaten bekleyen bir yönetici onayı var.'], 409);
                }

                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'visit_approval_requested',
                    'description' => "Aynı gün ziyaret onayı istendi: {$firmData['name']} / Tarih: " . Carbon::parse($dateString)->format('d.m.Y') . " / Not: {$notes}",
                    'ip_address' => $request->ip(),
                ]);

                return response()->json(['ok' => true, 'approval_requested' => true, 'approval_id' => $approval->id], 202);
            }

            if (!($user->role === 'admin' && $request->boolean('admin_override'))) {
                $existingFirmName = ($existingVisit->firm && isset($existingVisit->firm->data['name'])) ? $existingVisit->firm->data['name'] : 'başka bir tesis';
                return response()->json([
                    'same_day_conflict' => true,
                    'error' => "Bu danışmanın {$date->format('d.m.Y')} tarihinde zaten bir ziyareti var: {$existingFirmName}.",
                ], 409);
            }
        }

        $permitScope = mb_strtoupper(trim((string) ($firmData['profile']['izinKonusu'] ?? '')), 'UTF-8');
        $normalizedPermitScope = preg_replace('/[^A-Z0-9]/u', '', $permitScope) ?? $permitScope;
        $monthlyLimit = str_contains($normalizedPermitScope, 'EK1') ? 2 : 1;
        $monthStart = Carbon::parse($dateString)->startOfMonth()->toDateString();
        $monthEnd = Carbon::parse($dateString)->endOfMonth()->toDateString();
        $monthlyVisitCount = Visit::query()->where('firm_id', (string) $firm->id)
            ->whereBetween('visit_date', [$monthStart, $monthEnd])->count();
        $pendingMonthlyAssignments = VisitApprovalRequest::query()
            ->where('firm_id', (string) $firm->id)
            ->whereBetween('visit_date', [$monthStart, $monthEnd])
            ->where('status', 'pending')
            ->whereNull('visit_id')
            ->where(fn ($query) => $query->whereNull('request_type')->orWhereIn('request_type', ['create', 'monthly_override']))
            ->count();
        $monthlyVisitCount += $pendingMonthlyAssignments;

        if ($monthlyVisitCount >= $monthlyLimit && $user->role !== 'admin') {
            if (!$request->boolean('request_approval')) {
                return response()->json([
                    'monthly_limit_conflict' => true,
                    'monthly_visit_count' => $monthlyVisitCount,
                    'monthly_visit_limit' => $monthlyLimit,
                    'permit_scope' => $permitScope ?: 'Belirtilmemiş (Ek-2 sınırı uygulanıyor)',
                    'error' => 'Bu tesisin aylık ziyaret sınırı doldu. Devam etmek için yönetici onayı isteyin.',
                ], 409);
            }

            $notes = trim((string) $request->input('notes'));
            if ($notes === '') {
                return response()->json(['error' => 'Aylık ziyaret sınırını aşmak için yöneticiye açıklama notu yazın.'], 422);
            }

            $pendingMonthlyOverride = VisitApprovalRequest::query()
                ->where('firm_id', (string) $firm->id)
                ->whereDate('visit_date', $dateString)
                ->where('status', 'pending')->whereNull('visit_id')
                ->where('request_type', 'monthly_override')->exists();
            if ($pendingMonthlyOverride) {
                return response()->json(['error' => 'Bu tesis ve gün için zaten bekleyen bir atama onayı var.'], 409);
            }

            $approval = VisitApprovalRequest::create([
                'firm_id' => (string) $firm->id,
                'assigned_user_id' => $userId,
                'requested_by_user_id' => $user->id,
                'visit_date' => $dateString,
                'title' => $request->title ?? 'Tesis Ziyareti',
                'notes' => $notes,
                'status' => 'pending',
                'request_type' => 'monthly_override',
            ]);

            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'visit_monthly_limit_approval_requested',
                'description' => "Aylık ziyaret sınırı istisnası için yönetici onayı istendi: {$firmData['name']} / Tarih: "
                    . Carbon::parse($dateString)->format('d.m.Y') . " / Kapsam: " . ($permitScope ?: 'Belirtilmemiş')
                    . " / Mevcut veya bekleyen ziyaret: {$monthlyVisitCount} / Sınır: {$monthlyLimit} / Not: {$notes}",
                'ip_address' => $request->ip(),
            ]);

            return response()->json(['ok' => true, 'approval_requested' => true, 'request_type' => 'monthly_override', 'approval_id' => $approval->id], 202);
        }

        if ($request->boolean('request_approval')) {
            return response()->json(['error' => 'Aynı gün çakışması kalmadığı için yönetici onayı isteği gönderilemedi.'], 409);
        }

        $created = DB::transaction(function () use ($user, $userId, $request, $dateString, $firmData) {
            User::query()->lockForUpdate()->findOrFail($userId);
            $currentConflict = Visit::with(['firm:id,data'])->where('user_id', $userId)->whereDate('visit_date', $dateString)->first();
            $sameDayOverride = (bool) $currentConflict && $user->role === 'admin' && $request->boolean('admin_override');
            if ($currentConflict && !$sameDayOverride) return ['conflict' => $currentConflict];

            $visit = Visit::create([
                'firm_id' => $request->firm_id,
                'user_id' => $userId,
                'visit_date' => $dateString,
                'title' => $request->title ?? 'Tesis Ziyareti',
                'notes' => $request->notes,
                'ministry_transfer_status' => 'pending',
            ]);

            ActivityLog::create([
                'user_id' => $user->id,
                'action' => $sameDayOverride ? 'visit_same_day_override' : 'visit_created',
                'description' => ($sameDayOverride ? 'Yönetici onayıyla aynı güne istisnai ziyaret planlandı: ' : 'Ziyaret planlandı: ')
                    . ($firmData['name'] ?? 'İsimsiz tesis') . ' / Tarih: ' . Carbon::parse($dateString)->format('d.m.Y'),
                'ip_address' => $request->ip(),
            ]);

            return ['same_day_override' => $sameDayOverride, 'visit_id' => $visit->id];
        });

        if (isset($created['conflict'])) {
            $existingFirmName = $created['conflict']->firm?->data['name'] ?? 'başka bir tesis';
            return response()->json([
                'same_day_conflict' => true,
                'error' => "Bu danışmanın {$date->format('d.m.Y')} tarihinde zaten bir ziyareti var: {$existingFirmName}.",
            ], 409);
        }

        return response()->json(['ok' => true, 'visit_id' => $created['visit_id']]);
    }

    public function decideApproval(Request $request, int $id, string $decision)
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless(in_array($decision, ['approve', 'reject'], true), 404);
        $input = $request->validate(['decision_note' => 'nullable|string|max:1000']);

        $result = DB::transaction(function () use ($request, $id, $decision, $input) {
            $approval = VisitApprovalRequest::findOrFail($id);
            User::query()->lockForUpdate()->findOrFail($approval->assigned_user_id);
            $approval = VisitApprovalRequest::query()->lockForUpdate()->with('firm')->findOrFail($id);
            abort_unless($approval->status === 'pending', 409, 'Bu onay isteği daha önce sonuçlandırılmış.');

            if (($approval->request_type ?? 'create') === 'delete') {
                $visit = $approval->visit_id
                    ? Visit::query()->with(['firm', 'user'])->lockForUpdate()->find($approval->visit_id)
                    : null;

                if (!$visit) {
                    $approval->update([
                        'status' => 'expired', 'reviewed_by_user_id' => $request->user()->id,
                        'reviewed_at' => now(BusinessCalendar::TIMEZONE), 'decision_note' => 'Silinmek istenen ziyaret kaydı artık bulunamadı.',
                    ]);

                    return ['status' => 'expired_delete'];
                }

                $firmName = $visit->firm?->data['name'] ?? 'Bilinmeyen tesis';
                $visitDate = Carbon::parse($visit->visit_date)->toDateString();
                $dateLabel = Carbon::parse($visit->visit_date)->format('d.m.Y');
                $consultantName = $visit->user?->name ?? 'Bilinmiyor';

                if ($decision === 'reject') {
                    $approval->update([
                        'status' => 'rejected', 'reviewed_by_user_id' => $request->user()->id,
                        'reviewed_at' => now(BusinessCalendar::TIMEZONE), 'decision_note' => $input['decision_note'] ?? null,
                    ]);

                    ActivityLog::create([
                        'user_id' => $request->user()->id,
                        'action' => 'visit_deletion_rejected',
                        'description' => "Takvim ziyareti silme talebi reddedildi; kayıt korundu: {$firmName} / Tarih: {$dateLabel} / Danışman: {$consultantName} / Talep eden: {$approval->requestedBy?->name}",
                        'ip_address' => $request->ip(),
                    ]);

                    return ['status' => 'rejected'];
                }

                $today = Carbon::now(BusinessCalendar::TIMEZONE);
                if ($visitDate < $today->toDateString() || ($visitDate === $today->toDateString() && $today->hour >= 16)) {
                    $approval->update([
                        'status' => 'expired', 'reviewed_by_user_id' => $request->user()->id,
                        'reviewed_at' => now(BusinessCalendar::TIMEZONE), 'decision_note' => 'Silme onayı verilirken ziyaret tarihi için silme süresi geçmişti.',
                    ]);

                    ActivityLog::create([
                        'user_id' => $request->user()->id,
                        'action' => 'visit_deletion_expired',
                        'description' => "Takvim ziyareti silme talebi süresi geçtiği için uygulanmadı: {$firmName} / Tarih: {$dateLabel} / Danışman: {$consultantName}",
                        'ip_address' => $request->ip(),
                    ]);

                    return ['status' => 'expired_delete'];
                }

                $approval->update([
                    'status' => 'approved', 'reviewed_by_user_id' => $request->user()->id,
                    'reviewed_at' => now(BusinessCalendar::TIMEZONE), 'decision_note' => $input['decision_note'] ?? null,
                ]);
                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'visit_deletion_approved',
                    'description' => "Takvim ziyareti silme talebi onaylandı ve kayıt silindi: {$firmName} / Tarih: {$dateLabel} / Danışman: {$consultantName} / Talep eden: {$approval->requestedBy?->name} / Kayıt ID: {$visit->id}",
                    'ip_address' => $request->ip(),
                ]);
                $visit->delete();

                return ['status' => 'deleted'];
            }

            if ($decision === 'reject') {
                $approval->update([
                    'status' => 'rejected', 'reviewed_by_user_id' => $request->user()->id,
                    'reviewed_at' => now(BusinessCalendar::TIMEZONE), 'decision_note' => $input['decision_note'] ?? null,
                ]);

                $approvalTypeLabel = ($approval->request_type ?? 'create') === 'monthly_override'
                    ? 'Aylık ziyaret sınırı istisnası'
                    : 'Aynı gün ziyaret';
                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'visit_approval_rejected',
                    'description' => "{$approvalTypeLabel} isteği reddedildi: " . ($approval->firm?->data['name'] ?? 'Bilinmeyen tesis')
                        . ' / Tarih: ' . $approval->visit_date->format('d.m.Y') . " / Danışman: {$approval->assignedUser?->name}"
                        . " / İstek notu: {$approval->notes} / Karar notu: " . ($input['decision_note'] ?? 'Belirtilmedi'),
                    'ip_address' => $request->ip(),
                ]);

                return ['status' => 'rejected'];
            }

            $date = Carbon::parse($approval->visit_date)->startOfDay();
            $today = Carbon::now(BusinessCalendar::TIMEZONE)->startOfDay();
            if ($date->lte($today) || $date->isWeekend() || $this->calendar->isBlockedDate($date->toDateString())) {
                $approval->update([
                    'status' => 'expired', 'reviewed_by_user_id' => $request->user()->id,
                    'reviewed_at' => now(BusinessCalendar::TIMEZONE), 'decision_note' => 'Onay anında ziyaret tarihi geçmiş veya planlamaya kapalıydı.',
                ]);

                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'visit_approval_expired',
                    'description' => "Aynı gün ziyaret isteği süresi dolduğu için onaylanamadı: " . ($approval->firm?->data['name'] ?? 'Bilinmeyen tesis')
                        . ' / Tarih: ' . $approval->visit_date->format('d.m.Y') . " / İstek notu: {$approval->notes}",
                    'ip_address' => $request->ip(),
                ]);

                return ['status' => 'expired'];
            }

            $firm = Firm::findOrFail($approval->firm_id);
            $firmData = is_array($firm->data) ? $firm->data : json_decode($firm->data, true);
            abort_unless((int) $firm->consultant_user_id === (int) $approval->assigned_user_id, 409, 'Tesis danışmanı değişmiş. İstek güncellenmeli.');

            $visit = Visit::create([
                'firm_id' => $approval->firm_id,
                'user_id' => $approval->assigned_user_id,
                'visit_date' => $approval->visit_date->toDateString(),
                'title' => $approval->title ?? 'Tesis Ziyareti',
                'notes' => $approval->notes,
                'ministry_transfer_status' => 'pending',
            ]);
            $approval->update([
                'status' => 'approved', 'reviewed_by_user_id' => $request->user()->id,
                'reviewed_at' => now(BusinessCalendar::TIMEZONE), 'decision_note' => $input['decision_note'] ?? null,
                'visit_id' => $visit->id,
            ]);

            $approvalTypeLabel = ($approval->request_type ?? 'create') === 'monthly_override'
                ? 'Aylık ziyaret sınırı istisnası'
                : 'Aynı gün ziyaret';
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'visit_approval_approved',
                'description' => "{$approvalTypeLabel} isteği onaylandı: " . ($firmData['name'] ?? 'İsimsiz tesis') . ' / Tarih: ' . $approval->visit_date->format('d.m.Y') . " / Danışman: {$approval->assignedUser?->name} / İstek notu: {$approval->notes}",
                'ip_address' => $request->ip(),
            ]);

            return ['status' => 'approved', 'firm_name' => $firmData['name'] ?? 'İsimsiz tesis'];
        });

        if (in_array($result['status'], ['expired', 'expired_delete'], true)) {
            if ($result['status'] === 'expired_delete') {
                return response()->json(['ok' => false, 'status' => 'expired', 'error' => 'Silme talebi sonuçlandırıldı ancak ziyaret tarihi için silme süresi geçmişti; kayıt takvimde korundu.'], 422);
            }
            return response()->json(['ok' => false, 'status' => 'expired', 'error' => 'İstek sonuçlandırıldı; ziyaret tarihi geçmiş veya planlamaya kapalı olduğu için onaylanamadı.'], 422);
        }

        return response()->json(['ok' => true, 'status' => $result['status']]);
    }

    public function setMinistryTransfer(Request $request, int $id)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $validated = $request->validate(['transferred' => ['required', 'boolean']]);

        $visit = DB::transaction(function () use ($request, $id, $validated) {
            $visit = Visit::query()->lockForUpdate()->findOrFail($id);
            $transferred = (bool) $validated['transferred'];

            $visit->ministry_transfer_status = $transferred ? 'entered' : 'pending';
            $visit->ministry_entered_at = $transferred ? now(BusinessCalendar::TIMEZONE) : null;
            $visit->ministry_entered_by_user_id = $transferred ? $request->user()->id : null;
            $visit->ministry_transfer_snapshot = $transferred ? [
                'firm_id' => (string) $visit->firm_id,
                'user_id' => (int) $visit->user_id,
                'visit_date' => Carbon::parse($visit->visit_date)->toDateString(),
                'notes' => trim((string) $visit->notes),
            ] : null;
            $visit->save();

            $firmName = $visit->firm?->data['name'] ?? 'Bilinmeyen tesis';
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => $transferred ? 'visit_ministry_transfer_marked' : 'visit_ministry_transfer_reset',
                'description' => ($transferred ? 'Bakanlık sistemine aktarıldı olarak işaretlendi: ' : 'Yeniden aktarım listesine alındı: ')
                    . $firmName . ' / Tarih: ' . Carbon::parse($visit->visit_date)->format('d.m.Y'),
                'ip_address' => $request->ip(),
            ]);

            return $visit->load('ministryEnteredBy:id,name');
        });

        return response()->json([
            'ok' => true,
            'status' => $visit->ministry_transfer_status,
            'ministry_entered_at' => $visit->ministry_entered_at?->toIso8601String(),
            'ministry_entered_by' => $visit->ministryEnteredBy?->name,
        ]);
    }

    public function setPlanningWarningExemption(Request $request, string $firmId)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $validated = $request->validate(['exempt' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $firmId, $validated) {
            $firm = Firm::query()->lockForUpdate()->findOrFail($firmId);
            $data = $firm->data ?? [];
            $exempt = (bool) $validated['exempt'];
            $data['visitPlanningWarningExempt'] = $exempt;
            $firm->data = $data;
            $firm->save();
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'visit_planning_warning_exemption_updated',
                'description' => ($exempt ? 'Tesis yönetici takvim uyarısından çıkarıldı: ' : 'Tesis yönetici takvim uyarısına alındı: ')
                    . ($data['name'] ?? $firm->id),
                'ip_address' => $request->ip(),
            ]);
        });
        return response()->json(['ok' => true]);
    }

    public function updateDate(Request $request, int $id)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $validated = $request->validate([
            'visit_date' => ['required', 'date_format:Y-m-d'],
            'allow_conflict' => ['sometimes', 'boolean'],
        ]);
        $date = Carbon::parse($validated['visit_date'], BusinessCalendar::TIMEZONE);
        if ($date->isWeekend() || $this->calendar->isBlockedDate($validated['visit_date'])) {
            return response()->json(['error' => 'Hafta sonu veya resmi tatil için ziyaret planlanamaz.'], 422);
        }

        return DB::transaction(function () use ($request, $id, $validated) {
            $visit = Visit::query()->lockForUpdate()->findOrFail($id);
            User::query()->whereKey($visit->user_id)->lockForUpdate()->first();
            $oldDate = Carbon::parse($visit->visit_date)->toDateString();
            $newDate = $validated['visit_date'];
            if ($oldDate === $newDate) {
                return response()->json(['ok' => true, 'visit_date' => $newDate]);
            }
            $conflict = Visit::query()->where('user_id', $visit->user_id)
                ->whereDate('visit_date', $newDate)->whereKeyNot($visit->id)->exists();
            if ($conflict && !$request->boolean('allow_conflict')) {
                return response()->json(['error' => 'Danışmanın bu tarihte başka bir ziyareti var.', 'conflict' => true], 409);
            }
            $visit->visit_date = $newDate;
            $visit->save();
            $firmName = $visit->firm?->data['name'] ?? 'Bilinmeyen tesis';
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'visit_date_updated',
                'description' => "Ziyaret tarihi değiştirildi: {$firmName} / {$oldDate} → {$newDate}" . ($conflict ? ' / Aynı gün çakışması yönetici tarafından onaylandı.' : ''),
                'ip_address' => $request->ip(),
            ]);
            return response()->json(['ok' => true, 'visit_date' => $newDate]);
        });
    }

    public function setCompletion(Request $request, int $id)
    {
        $validated = $request->validate(['completed' => ['required', 'boolean']]);
        $user = $request->user();

        $visit = DB::transaction(function () use ($user, $id, $validated, $request) {
            $visit = Visit::query()->lockForUpdate()->findOrFail($id);
            abort_unless($user->role === 'admin' || (int) $visit->user_id === (int) $user->id, 403);

            $completed = (bool) $validated['completed'];
            $visit->completed_at = $completed ? now(BusinessCalendar::TIMEZONE) : null;
            $visit->completed_by_user_id = $completed ? $user->id : null;
            $visit->save();

            $firm = Firm::query()->find($visit->firm_id);
            $firmName = $firm?->data['name'] ?? 'Bilinmeyen tesis';
            ActivityLog::create([
                'user_id' => $user->id,
                'action' => $completed ? 'visit_marked_completed' : 'visit_completion_cleared',
                'description' => ($completed ? 'Ziyaret tamamlandı olarak işaretlendi: ' : 'Ziyaret tamamlandı işareti kaldırıldı: ')
                    . $firmName . ' / Tarih: ' . Carbon::parse($visit->visit_date)->format('d.m.Y'),
                'ip_address' => $request->ip(),
            ]);

            return $visit->load('completedBy:id,name');
        });

        return response()->json([
            'ok' => true,
            'completed' => (bool) $visit->completed_at,
            'completed_at' => $visit->completed_at?->toIso8601String(),
            'completed_by' => $visit->completedBy?->name,
        ]);
    }

    public function acknowledgeApprovalNotice(Request $request, int $id)
    {
        $approval = VisitApprovalRequest::query()->findOrFail($id);
        abort_unless(
            (int) $approval->requested_by_user_id === (int) $request->user()->id
                && $approval->request_type === 'delete'
                && in_array($approval->status, ['approved', 'rejected', 'expired'], true),
            403,
        );

        $approval->update(['requester_notified_at' => now(BusinessCalendar::TIMEZONE)]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        $deleteReason = null;
        if ($user->role !== 'admin') {
            $validated = $request->validate([
                'reason' => ['required', 'string', 'min:3', 'max:2000'],
            ]);
            $deleteReason = trim($validated['reason']);
            if ($deleteReason === '') {
                return response()->json(['error' => 'Silme talebi için bir gerekçe yazın.'], 422);
            }
        }

        $result = DB::transaction(function () use ($request, $id, $user, $deleteReason) {
            $visit = Visit::query()->with(['firm', 'user'])->lockForUpdate()->findOrFail($id);

            if ($user->role !== 'admin' && (int) $visit->user_id !== (int) $user->id) {
                return ['error' => 'Bu ziyareti silme yetkiniz yok.', 'code' => 403];
            }

            $visitDate = Carbon::parse($visit->visit_date)->toDateString();
            $today = Carbon::now(BusinessCalendar::TIMEZONE)->toDateString();
            if ($visitDate < $today) {
                return ['error' => 'Geçmiş tarihli ziyaretler silinemez.', 'code' => 422];
            }
            if ($visitDate === $today && Carbon::now(BusinessCalendar::TIMEZONE)->hour >= 16) {
                return ['error' => 'Bugün tarihli ziyaretler saat 16.00’dan sonra silinemez.', 'code' => 422];
            }

            $pending = VisitApprovalRequest::query()
                ->where('visit_id', $visit->id)
                ->where('request_type', 'delete')
                ->where('status', 'pending')
                ->exists();
            if ($pending) {
                return ['error' => 'Bu ziyaret için yönetici onayını bekleyen bir silme talebi zaten var.', 'code' => 409];
            }

            $firmName = $visit->firm?->data['name'] ?? 'Bilinmeyen tesis';
            $dateLabel = Carbon::parse($visit->visit_date)->format('d.m.Y');
            $consultantName = $visit->user?->name ?? 'Bilinmiyor';

            if ($user->role !== 'admin') {
                $approval = VisitApprovalRequest::create([
                    'firm_id' => (string) $visit->firm_id,
                    'assigned_user_id' => $visit->user_id,
                    'requested_by_user_id' => $user->id,
                    'visit_date' => $visit->visit_date,
                    'title' => $visit->title ?? 'Tesis Ziyareti',
                    'notes' => (string) ($visit->notes ?? ''),
                    'status' => 'pending',
                    'visit_id' => $visit->id,
                    'request_type' => 'delete',
                    'request_reason' => $deleteReason,
                ]);

                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'visit_deletion_requested',
                    'description' => "Takvim ziyareti için silme onayı istendi: {$firmName} / Tarih: {$dateLabel} / Danışman: {$consultantName} / Gerekçe: {$deleteReason} / Kayıt ID: {$visit->id}",
                    'ip_address' => $request->ip(),
                ]);

                return ['approval_requested' => true, 'approval_id' => $approval->id];
            }

            $visit->delete();
            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'visit_deleted',
                'description' => "Yönetici takvim ziyaretini doğrudan sildi: {$firmName} / Tarih: {$dateLabel} / Danışman: {$consultantName} / Kayıt ID: {$id}",
                'ip_address' => $request->ip(),
            ]);

            return ['deleted' => true];
        });

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], $result['code']);
        }

        $statusCode = ($result['approval_requested'] ?? false) ? 202 : 200;
        return response()->json(['ok' => true] + $result, $statusCode);
    }
}
