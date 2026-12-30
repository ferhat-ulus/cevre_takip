<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppModule;
use App\Models\ActivityLog;
use App\Models\TmgdFacility;
use App\Models\TmgdFacilityNameChangeRequest;
use App\Models\TmgdObligationEntry;
use App\Models\TmgdTrainingRecord;
use App\Models\TmgdTrainingRecordHistory;
use App\Models\TmgdVisit;
use App\Models\TmgdVisitChangeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;

class TmgdController extends Controller
{
    private const OBLIGATIONS = [
        ['key' => 'tmfb', 'label' => 'TMFB güncel mi?', 'type' => 'date'],
        ['key' => 'tmdr', 'label' => 'Tehlikeli Madde Tespit Raporu güncel mi?', 'type' => 'suitability'],
        ['key' => 'transport_chain', 'label' => 'Taşımacılık zincirindeki tarafların yükümlülükleri doğru tanımlanmış mı?', 'type' => 'suitability'],
        ['key' => 'training', 'label' => 'Eğitim kayıtları mevcut mu?', 'type' => 'training'],
        ['key' => 'security_plan', 'label' => 'Güvenlik Planı mevcut mu?', 'type' => 'suitability'],
        ['key' => 'annual_report', 'label' => 'Yıllık Faaliyet Raporu hazırlanmış ve e-Devlet üzerinden bildirilmiş mi?', 'type' => 'annual'],
        ['key' => 'inspection_docs', 'label' => 'İşletme Denetim Genelgesi kapsamındaki evraklar hazırlanıp işletmeye teslim edilmiş mi?', 'type' => 'suitability'],
        ['key' => 'e_devlet_reports', 'label' => 'e-Devlet raporları sisteme girilmiş ve onaylanmış mı?', 'type' => 'suitability'],
    ];

    private const TRAINING_TYPES = [
        'adr_basic' => 'ADR Temel Eğitimi',
        'adr_specialty' => 'ADR Uzmanlık Eğitimi',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $coordinator = $this->isCoordinator($user);
        $status = $request->query('status') === 'archived' ? 'archived' : 'active';
        $base = $this->visibleFacilities($user, $coordinator);
        $query = (clone $base)->where('status', $status)->with(['consultant:id,name', 'trainings'])->withCount([
            'visits as pending_visit_count' => fn ($q) => $q->where('confirmation_status', 'pending'),
        ])->orderBy('name');
        $facilities = $query->get()->map(fn (TmgdFacility $facility) => [
            'id' => $facility->id, 'name' => $facility->name, 'address' => $facility->address, 'consultant_user_id' => $facility->consultant_user_id,
            'started_at' => $facility->started_at?->format('Y-m-d'),
            'consultant' => $facility->consultant?->name, 'pending_visit_count' => $facility->pending_visit_count,
            'status' => $this->facilityStatus($facility), 'work_status' => $facility->status,
        ]);
        $currentYear = (int) now('Europe/Istanbul')->year;
        $firstStartYear = (clone $base)->whereNotNull('started_at')->pluck('started_at')
            ->map(fn ($date) => (int) CarbonImmutable::parse($date)->format('Y'))->min();
        $firstEntryYear = DB::table('tmgd_obligation_entries')
            ->whereIn('facility_id', (clone $base)->select('id'))
            ->where('obligation_key', 'annual_report')->whereRaw("period_key REGEXP '^[0-9]{4}$'")
            ->min(DB::raw('CAST(period_key AS UNSIGNED)'));
        $firstYear = min(array_filter([(int) ($firstStartYear ?: 0), (int) ($firstEntryYear ?: 0), $currentYear]));
        $years = range($firstYear, $currentYear);
        $selectedYear = (int) $request->query('year', $currentYear);
        if (!in_array($selectedYear, $years, true)) $selectedYear = $currentYear;
        $visibleFacilityIds = (clone $base)->select('id');
        $missingEdevletCount = TmgdVisit::query()->whereIn('facility_id', $visibleFacilityIds)->whereNull('edevlet_notified_at')->count();
        $missingEdevletVisits = TmgdVisit::query()->with(['facility:id,name', 'advisor:id,name'])
            ->whereIn('facility_id', $visibleFacilityIds)->whereNull('edevlet_notified_at')
            ->orderByDesc('visited_at')->limit(12)->get()->map(fn (TmgdVisit $visit) => [
                'id' => $visit->id, 'facility_id' => $visit->facility_id, 'facility' => $visit->facility?->name,
                'visited_at' => $visit->visited_at?->format('Y-m-d'), 'advisor' => $visit->advisor?->name,
            ])->values();

        return Inertia::render('TmgdTakip', [
            'facilities' => $facilities,
            'selectedStatus' => $status,
            'activeCount' => (clone $base)->where('status', 'active')->count(),
            'archivedCount' => (clone $base)->where('status', 'archived')->count(),
            'isCoordinator' => $coordinator,
            'coordinatorAssigned' => AppModule::query()->where('key', 'tmgd')->whereHas('userAccesses', fn ($q) => $q->where('role', 'coordinator'))->exists(),
            'consultants' => $coordinator ? User::activeModuleConsultants('tmgd', [AppModule::ROLE_ADVISOR, 'coordinator'])
                ->orderBy('name')->get(['id', 'name']) : [],
            'handoverSources' => $coordinator ? User::query()->where('role', 'employee')->where(function ($q) use ($base) {
                    $q->whereIn('id', (clone $base)->whereNotNull('consultant_user_id')->select('consultant_user_id'))
                    ->orWhereHas('moduleAccesses', fn ($access) => $access->whereIn('role', [AppModule::ROLE_ADVISOR, 'coordinator'])
                        ->whereHas('module', fn ($m) => $m->where('key', 'tmgd')));
                })->orderBy('name')->get(['id', 'name', 'active']) : [],
            'handoverHistory' => $coordinator ? ActivityLog::query()->with('user:id,name')->where('action', 'tmgd_consultant_handover')
                ->latest()->limit(10)->get()->map(fn (ActivityLog $log) => ['id' => $log->id, 'actor' => $log->user?->name ?? 'Sistem', 'description' => $log->description, 'created_at' => $log->created_at?->toIso8601String()])->values() : [],
            'years' => $years,
            'selectedYear' => $selectedYear,
            'missingEdevletCount' => $missingEdevletCount,
            'missingEdevletVisits' => $missingEdevletVisits,
            'nameChangeRequests' => $coordinator
                ? TmgdFacilityNameChangeRequest::query()->with(['facility:id,name', 'requester:id,name'])
                    ->where('status', 'pending')->latest()->get()->map(fn (TmgdFacilityNameChangeRequest $change) => [
                        'id' => $change->id, 'facility_id' => $change->facility_id,
                        'current_name' => $change->facility?->name ?? 'İsimsiz Tesis',
                        'proposed_name' => $change->proposed_name, 'reason' => $change->reason,
                        'requester' => $change->requester?->name ?? 'Kullanıcı',
                    ])->values() : [],
        ]);
    }

    public function calendar(Request $request)
    {
        $user = $request->user();
        $coordinator = $this->isCoordinator($user);
        $monthValue = (string) $request->query('month', now('Europe/Istanbul')->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthValue)) $monthValue = now('Europe/Istanbul')->format('Y-m');
        $month = CarbonImmutable::createFromFormat('Y-m', $monthValue, 'Europe/Istanbul')->startOfMonth();
        $visits = TmgdVisit::query()->with(['facility:id,name,consultant_user_id', 'advisor:id,name'])
            ->whereIn('facility_id', $this->visibleFacilities($user, $coordinator)->select('id'))
            ->whereBetween('visited_at', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->orderBy('visited_at')->orderBy('id')->get()->map(fn (TmgdVisit $visit) => [
                'id' => $visit->id, 'facility_id' => $visit->facility_id, 'facility' => $visit->facility?->name,
                'visited_at' => $visit->visited_at?->format('Y-m-d'), 'edevlet_notified_at' => $visit->edevlet_notified_at?->format('Y-m-d'),
                'advisor' => $visit->advisor?->name, 'visit_note' => $visit->visit_note,
            ])->values();

        return Inertia::render('TmgdTakvim', [
            'month' => $monthValue, 'monthLabel' => ucfirst($month->locale('tr')->translatedFormat('F Y')),
            'visits' => $visits, 'isCoordinator' => $coordinator,
        ]);
    }

    public function storeFacility(Request $request)
    {
        abort_unless($this->isCoordinator($request->user()), 403);
        $values = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'address' => ['nullable', 'string', 'max:2000'],
            'contact_name' => ['nullable', 'string', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_email' => ['nullable', 'email', 'max:255'], 'contact_note' => ['nullable', 'string', 'max:500'],
            'additional_contacts' => ['nullable', 'array', 'max:20'],
            'additional_contacts.*.name' => ['nullable', 'string', 'max:255'],
            'additional_contacts.*.phone' => ['nullable', 'string', 'max:40'],
            'additional_contacts.*.email' => ['nullable', 'email', 'max:255'],
            'additional_contacts.*.note' => ['nullable', 'string', 'max:500'],
            'consultant_user_id' => ['required', 'integer', 'exists:users,id'],
            'contract_date' => ['nullable', 'date_format:Y-m-d'], 'started_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        abort_unless($this->isTmgdPersonnel((int) $values['consultant_user_id']), 422, 'Seçilen kullanıcı TMGD danışmanı veya koordinatörü değil.');
        $facility = TmgdFacility::create([...$values, 'created_by' => $request->user()->id, 'status' => 'active']);
        return response()->json(['ok' => true, 'id' => $facility->id]);
    }

    public function updateFacility(Request $request, TmgdFacility $facility)
    {
        abort_unless($this->isCoordinator($request->user()), 403);
        $values = $request->validate([
            'address' => ['nullable', 'string', 'max:2000'],
            'consultant_user_id' => ['required', 'integer', 'exists:users,id'],
            'consultant_change_reason' => ['nullable', 'string', 'max:500'],
        ]);
        abort_unless($this->isTmgdPersonnel((int) $values['consultant_user_id']), 422, 'Seçilen kullanıcı TMGD danışmanı veya koordinatörü değil.');
        $oldConsultant = $facility->consultant;
        $newConsultantId = (int) $values['consultant_user_id'];
        if ($newConsultantId !== (int) $facility->consultant_user_id && blank($values['consultant_change_reason'] ?? null)) {
            throw ValidationException::withMessages(['consultant_change_reason' => 'Danışman değişikliği için devir gerekçesi yazılmalıdır.']);
        }
        $reason = trim((string) ($values['consultant_change_reason'] ?? ''));
        unset($values['consultant_change_reason']);
        $facility->update($values);
        if ($newConsultantId !== (int) ($oldConsultant?->id ?? 0)) {
            $newConsultant = User::find($newConsultantId);
            ActivityLog::create([
                'user_id' => $request->user()->id, 'action' => 'tmgd_consultant_handover',
                'description' => "TMGD danışman devri: {$facility->name}, '".($oldConsultant?->name ?? 'Atanmamış')."' danışmanından '".($newConsultant?->name ?? 'Atanmamış')."' kişisine aktarıldı. Gerekçe: {$reason}",
                'ip_address' => $request->ip(),
            ]);
        }
        return response()->json(['ok' => true]);
    }

    public function updateContact(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility, true);
        $values = $request->validate([
            'contact_name' => ['nullable', 'string', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_email' => ['nullable', 'email', 'max:255'], 'contact_note' => ['nullable', 'string', 'max:500'],
            'additional_contacts' => ['nullable', 'array', 'max:20'],
            'additional_contacts.*.name' => ['nullable', 'string', 'max:255'],
            'additional_contacts.*.phone' => ['nullable', 'string', 'max:40'],
            'additional_contacts.*.email' => ['nullable', 'email', 'max:255'],
            'additional_contacts.*.note' => ['nullable', 'string', 'max:500'],
        ]);
        $values['additional_contacts'] = collect($values['additional_contacts'] ?? [])
            ->map(fn (array $contact) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $contact))
            ->filter(fn (array $contact) => collect($contact)->contains(fn ($value) => filled($value)))
            ->values()->all();
        $facility->update($values);
        return response()->json(['ok' => true]);
    }

    public function updateEngagement(Request $request, TmgdFacility $facility)
    {
        abort_unless($this->isCoordinator($request->user()), 403);
        $values = $request->validate([
            'contract_date' => ['nullable', 'date_format:Y-m-d'],
            'started_at' => ['nullable', 'date_format:Y-m-d'],
            'ended_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (!empty($values['started_at']) && !empty($values['ended_at']) && $values['ended_at'] < $values['started_at']) {
            throw ValidationException::withMessages(['ended_at' => 'Çalışma bitiş tarihi başlangıç tarihinden önce olamaz.']);
        }
        $oldStatus = $facility->status;
        $facility->update([...$values, 'status' => !empty($values['ended_at']) ? 'archived' : 'active']);
        ActivityLog::create([
            'user_id' => $request->user()->id, 'action' => 'tmgd_engagement_updated',
            'description' => "TMGD tesisi çalışma dönemi güncellendi: {$facility->name}. Sözleşme: ".($values['contract_date'] ?? 'belirtilmedi').'; Başlangıç: '.($values['started_at'] ?? 'belirtilmedi').'; Bitiş: '.($values['ended_at'] ?? 'devam ediyor').($oldStatus !== $facility->status ? '; durum: '.($facility->status === 'archived' ? 'arşivlendi' : 'aktif') : ''),
            'ip_address' => $request->ip(),
        ]);
        return response()->json(['ok' => true, 'status' => $facility->status]);
    }

    public function show(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility);
        $currentYear = (int) now('Europe/Istanbul')->year;
        $firstYear = $this->firstAnnualYearForFacility($facility, $currentYear);
        $years = $firstYear <= $currentYear ? range($firstYear, $currentYear) : [$currentYear];
        $year = (int) $request->query('year', $currentYear);
        abort_unless(in_array($year, $years, true), 404);
        $entries = $facility->entries()->whereIn('period_key', ['current', (string) $year])->get()
            ->keyBy(fn ($entry) => $entry->obligation_key.':'.$entry->period_key);
        $today = CarbonImmutable::today('Europe/Istanbul');
        $obligations = collect(self::OBLIGATIONS)->reject(fn (array $item) => $item['type'] === 'training')->map(function (array $item) use ($entries, $year, $today) {
            $period = $item['type'] === 'annual' ? (string) $year : 'current';
            $entry = $entries->get($item['key'].':'.$period);
            $dueDate = match ($item['type']) {
                'date' => $entry?->record_date ? CarbonImmutable::parse($entry->record_date)->startOfDay() : null,
                'training' => $entry?->record_date ? CarbonImmutable::parse($entry->record_date)->addYears(2)->startOfDay() : null,
                'annual' => CarbonImmutable::create($year, 4, 30, 0, 0, 0, 'Europe/Istanbul'),
                default => null,
            };
            $state = $entry?->state;
            $status = 'missing';
            if ($item['type'] === 'suitability') $status = $state ?: 'missing';
            elseif ($item['type'] === 'annual') $status = $state === 'done' ? 'done' : ($state === null ? 'missing' : ($today->gt($dueDate) ? 'overdue' : ($dueDate->diffInDays($today) <= 30 ? 'critical' : ($dueDate->diffInDays($today) <= 60 ? 'soon' : 'pending'))));
            elseif ($dueDate) {
                $status = $dueDate->lt($today) ? 'overdue' : ($dueDate->diffInDays($today) <= 30 ? 'critical' : ($dueDate->diffInDays($today) <= 60 ? 'soon' : 'ok'));
            }
            return [...$item, 'state' => $state, 'record_date' => $entry?->record_date?->format('Y-m-d'), 'approved_at' => $entry?->approved_at?->format('Y-m-d'), 'note' => $entry?->note,
                'due_date' => $dueDate?->format('Y-m-d'), 'status' => $status];
        })->values();

        $visits = $facility->visits()->with('advisor:id,name')->orderByDesc('visited_at')->get()->map(fn (TmgdVisit $visit) => $this->serializeVisit($visit, $today));
        $visibleFacilityIds = (clone $this->visibleFacilities($request->user(), $this->isCoordinator($request->user())))->select('id');
        $confirmingContacts = TmgdVisit::query()->whereIn('facility_id', $visibleFacilityIds)
            ->whereNotNull('confirming_contact')->where('confirming_contact', '!=', '')
            ->distinct()->orderBy('confirming_contact')->pluck('confirming_contact')->values();
        $trainings = $facility->trainings()->with('creator:id,name')->orderByDesc('trained_at')->orderByDesc('id')->get()
            ->map(fn (TmgdTrainingRecord $training) => $this->serializeTraining($training, $today));
        $trainingHistory = TmgdTrainingRecordHistory::query()->where('facility_id', $facility->id)
            ->with('actor:id,name')->orderByDesc('created_at')->get()
            ->map(fn (TmgdTrainingRecordHistory $history) => [
                'id' => $history->id, 'training_record_id' => $history->training_record_id,
                'action' => $history->action, 'before' => $history->before, 'after' => $history->after,
                'actor' => $history->actor?->name, 'created_at' => $history->created_at?->toIso8601String(),
            ]);
        return Inertia::render('TmgdTesis', [
            'facility' => ['id' => $facility->id, 'name' => $facility->name, 'address' => $facility->address,
                'contact_name' => $facility->contact_name, 'contact_phone' => $facility->contact_phone,
                'contact_email' => $facility->contact_email, 'contact_note' => $facility->contact_note,
                'additional_contacts' => $facility->additional_contacts ?? [],
                'consultant' => $facility->consultant?->name, 'consultant_user_id' => $facility->consultant_user_id,
                'contract_date' => $facility->contract_date?->format('Y-m-d'), 'started_at' => $facility->started_at?->format('Y-m-d'),
                'ended_at' => $facility->ended_at?->format('Y-m-d'), 'status' => $facility->status],
            'pendingNameChange' => TmgdFacilityNameChangeRequest::query()->where('facility_id', $facility->id)->where('status', 'pending')->latest()->first()
                ?->only(['proposed_name', 'reason', 'created_at']),
            'obligations' => $obligations, 'trainings' => $trainings, 'trainingHistory' => $trainingHistory,
            'visits' => $visits, 'confirmingContacts' => $confirmingContacts, 'isCoordinator' => $this->isCoordinator($request->user()),
            'visitChangeRequests' => $this->isCoordinator($request->user())
                ? TmgdVisitChangeRequest::query()->whereHas('visit', fn ($q) => $q->where('facility_id', $facility->id))
                    ->where('status', 'pending')->with('requester:id,name')->orderBy('created_at')
                    ->get()->map(fn (TmgdVisitChangeRequest $change) => [
                        'id' => $change->id, 'visit_id' => $change->visit_id, 'action' => $change->action,
                        'payload' => $change->payload, 'requester' => $change->requester?->name,
                        'created_at' => $change->created_at?->toIso8601String(),
                    ])->values() : [],
            'selectedYear' => $year, 'years' => $years,
            'consultants' => $this->isCoordinator($request->user()) ? User::activeModuleConsultants('tmgd', [AppModule::ROLE_ADVISOR, 'coordinator'])
                ->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function requestFacilityNameChange(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility, true);
        $values = $request->validate([
            'proposed_name' => ['required', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $proposedName = trim($values['proposed_name']);
        if (mb_strtolower($proposedName, 'UTF-8') === mb_strtolower(trim($facility->name), 'UTF-8')) {
            return response()->json(['error' => 'Yeni unvan mevcut unvanla aynı.'], 422);
        }
        if (TmgdFacilityNameChangeRequest::where('facility_id', $facility->id)->where('status', 'pending')->exists()) {
            return response()->json(['error' => 'Bu tesis için zaten koordinatör onayında bir unvan talebi var.'], 422);
        }
        TmgdFacilityNameChangeRequest::create([
            'facility_id' => $facility->id, 'requested_by' => $request->user()->id,
            'proposed_name' => $proposedName, 'reason' => trim((string) ($values['reason'] ?? '')) ?: null,
        ]);
        ActivityLog::create([
            'user_id' => $request->user()->id, 'action' => 'tmgd_facility_name_requested',
            'description' => "TMGD tesis unvanı değişikliği talep edildi: '{$facility->name}' → '{$proposedName}'.",
            'ip_address' => $request->ip(),
        ]);
        return response()->json(['ok' => true]);
    }

    public function decideFacilityNameChange(Request $request, TmgdFacilityNameChangeRequest $changeRequest, string $decision)
    {
        abort_unless($this->isCoordinator($request->user()), 403, 'Unvan taleplerini yalnızca TMGD koordinatörü veya yönetici sonuçlandırabilir.');
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        $values = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);
        return DB::transaction(function () use ($request, $changeRequest, $decision, $values) {
            $change = TmgdFacilityNameChangeRequest::query()->lockForUpdate()->findOrFail($changeRequest->id);
            abort_unless($change->status === 'pending', 422, 'Bu talep daha önce sonuçlandırılmış.');
            $facility = TmgdFacility::query()->lockForUpdate()->findOrFail($change->facility_id);
            $oldName = $facility->name;
            if ($decision === 'approve') {
                $facility->name = $change->proposed_name;
                $facility->save();
            }
            $change->status = $decision === 'approve' ? 'approved' : 'rejected';
            $change->reviewed_by = $request->user()->id;
            $change->reviewed_at = now();
            $change->review_note = trim((string) ($values['review_note'] ?? '')) ?: null;
            $change->save();
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => $decision === 'approve' ? 'tmgd_facility_name_approved' : 'tmgd_facility_name_rejected',
                'description' => $decision === 'approve'
                    ? "TMGD tesis unvanı '{$oldName}' → '{$change->proposed_name}' olarak güncellendi."
                    : "TMGD tesis unvanı değişikliği reddedildi: '{$change->proposed_name}'." . ($change->review_note ? " Not: {$change->review_note}" : ''),
                'ip_address' => $request->ip(),
            ]);
            return response()->json(['ok' => true]);
        });
    }

    public function saveObligations(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility, true);
        $values = $request->validate(['year' => ['required', 'integer', 'between:1900,2100'], 'entries' => ['required', 'array']]);
        $currentYear = (int) now('Europe/Istanbul')->year;
        $firstYear = $this->firstAnnualYearForFacility($facility, $currentYear);
        abort_unless($values['year'] >= $firstYear && $values['year'] <= $currentYear, 422, 'Yıllık kayıt çalışma başlangıç tarihi ile bugün arasından seçilmelidir.');
        $definitions = collect(self::OBLIGATIONS)->keyBy('key');
        DB::transaction(function () use ($values, $facility, $request, $definitions) {
            foreach ($values['entries'] as $key => $data) {
                if ($key === 'training') continue;
                $definition = $definitions->get($key);
                if (!$definition || !is_array($data)) continue;
                $period = $definition['type'] === 'annual' ? (string) $values['year'] : 'current';
                $allowedStates = $key === 'security_plan'
                    ? ['suitable', 'unsuitable', 'exempt']
                    : ['suitable', 'unsuitable', 'done', 'pending'];
                $rules = [
                    'state' => ['nullable', 'in:'.implode(',', $allowedStates)],
                    'record_date' => ['nullable', 'date'],
                    'approved_at' => ['nullable', 'date'],
                    'note' => ['nullable', 'string', 'max:500'],
                ];
                $clean = validator($data, $rules)->validate();
                $allowedSuitabilityStates = $key === 'security_plan' ? ['suitable', 'unsuitable', 'exempt'] : ['suitable', 'unsuitable'];
                if (in_array($definition['type'], ['suitability', 'date', 'training'], true) && !empty($clean['state']) && !in_array($clean['state'], $allowedSuitabilityStates, true)) {
                    throw ValidationException::withMessages(["entries.$key.state" => $key === 'security_plan' ? 'Bu başlık için Uygun, Uygun değil veya Muaf seçin.' : 'Bu başlık için Uygun veya Uygun değil seçin.']);
                }
                TmgdObligationEntry::updateOrCreate(
                    ['facility_id' => $facility->id, 'obligation_key' => $key, 'period_key' => $period],
                    ['state' => $clean['state'] ?? null, 'record_date' => $clean['record_date'] ?? null,
                        'approved_at' => $definition['type'] === 'annual' && ($clean['state'] ?? null) === 'done' ? ($clean['approved_at'] ?? null) : null,
                        'approved_by' => $definition['type'] === 'annual' && ($clean['state'] ?? null) === 'done' && !empty($clean['approved_at']) ? $request->user()->id : null,
                        'note' => $clean['note'] ?? null, 'updated_by' => $request->user()->id]
                );
            }
        });
        return response()->json(['ok' => true]);
    }

    public function handover(Request $request)
    {
        abort_unless($this->isCoordinator($request->user()), 403);
        $values = $request->validate([
            'from_user_id' => ['required', 'integer', 'exists:users,id'],
            'to_user_id' => ['nullable', 'integer', 'exists:users,id', 'different:from_user_id'],
            'facility_ids' => ['required', 'array', 'min:1'], 'facility_ids.*' => ['integer', 'exists:tmgd_facilities,id'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $sourceIsTmgdUser = User::query()->where('id', $values['from_user_id'])->where('role', 'employee')->exists();
        abort_unless($sourceIsTmgdUser, 422, 'Mevcut danışman TMGD kullanıcısı değil.');
        if ($values['to_user_id']) abort_unless($this->isTmgdPersonnel((int) $values['to_user_id']), 422, 'Yeni danışman TMGD kullanıcısı değil.');
        $facilities = TmgdFacility::query()->whereIn('id', $values['facility_ids'])
            ->where('consultant_user_id', $values['from_user_id'])->where('status', 'active')->get();
        if ($facilities->count() !== count(array_unique($values['facility_ids']))) {
            throw ValidationException::withMessages(['facility_ids' => 'Seçilen tesislerden bazıları mevcut danışmana atanmış aktif tesisler değil.']);
        }
        $from = User::findOrFail($values['from_user_id']);
        $to = $values['to_user_id'] ? User::findOrFail($values['to_user_id']) : null;
        $reason = trim($values['reason']);
        DB::transaction(function () use ($facilities, $from, $to, $reason, $request) {
            foreach ($facilities as $facility) {
                $facility->update(['consultant_user_id' => $to?->id]);
            }
            ActivityLog::create([
                'user_id' => $request->user()->id, 'action' => 'tmgd_consultant_handover',
                'description' => "TMGD danışman devri: {$facilities->count()} tesis '{$from->name}' danışmanından '".($to?->name ?? 'Atanmamış')."' kişisine aktarıldı. Tesisler: ". $facilities->pluck('name')->implode(', ').". Gerekçe: {$reason}",
                'ip_address' => $request->ip(),
            ]);
        });
        return response()->json(['ok' => true, 'transferred' => $facilities->count()]);
    }

    public function storeVisit(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility, true);
        $values = $request->validate([
            'visited_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'edevlet_notified_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:visited_at', 'before_or_equal:today'],
            'edevlet_same_day' => ['sometimes', 'boolean'],
            'visit_note' => ['nullable', 'string', 'max:1000'],
        ]);
        if (!empty($values['edevlet_same_day'])) $values['edevlet_notified_at'] = $values['visited_at'];
        unset($values['edevlet_same_day']);
        $visit = TmgdVisit::create([...$values, 'facility_id' => $facility->id,
            'advisor_user_id' => $request->user()->id, 'created_by' => $request->user()->id]);
        return response()->json(['ok' => true, 'id' => $visit->id]);
    }

    public function updateVisit(Request $request, TmgdVisit $visit)
    {
        $this->authorizeFacility($request->user(), $visit->facility, true);
        $values = $request->validate([
            'visited_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'edevlet_notified_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:visited_at', 'before_or_equal:today'],
            'edevlet_same_day' => ['sometimes', 'boolean'],
            'visit_note' => ['nullable', 'string', 'max:1000'],
        ]);
        if (!empty($values['edevlet_same_day'])) $values['edevlet_notified_at'] = $values['visited_at'];
        elseif (!array_key_exists('edevlet_notified_at', $values)) $values['edevlet_notified_at'] = $visit->edevlet_notified_at?->format('Y-m-d');
        unset($values['edevlet_same_day']);
        if ($this->isPreviousMonthVisit($visit) || $this->isPreviousMonthDate($values['visited_at'])) {
            $this->createVisitChangeRequest($request, $visit, 'update', $values);
            return response()->json(['ok' => true, 'approval_required' => true]);
        }
        $visit->update($values);
        return response()->json(['ok' => true, 'approval_required' => false]);
    }

    public function deleteVisit(Request $request, TmgdVisit $visit)
    {
        $this->authorizeFacility($request->user(), $visit->facility, true);
        if ($this->isPreviousMonthVisit($visit)) {
            $this->createVisitChangeRequest($request, $visit, 'delete', null);
            return response()->json(['ok' => true, 'approval_required' => true]);
        }
        $visit->delete();
        return response()->json(['ok' => true, 'approval_required' => false]);
    }

    public function reviewVisitChange(Request $request, TmgdVisitChangeRequest $changeRequest)
    {
        abort_unless($this->isCoordinator($request->user()), 403);
        $values = $request->validate(['decision' => ['required', 'in:approve,reject']]);
        DB::transaction(function () use ($changeRequest, $values, $request) {
            $change = TmgdVisitChangeRequest::query()->lockForUpdate()->findOrFail($changeRequest->id);
            abort_unless($change->status === 'pending', 422, 'Bu talep daha önce sonuçlandırılmış.');
            if ($values['decision'] === 'approve') {
                if ($change->action === 'delete') $change->visit()->delete();
                else $change->visit()->update($change->payload ?? []);
            }
            $change->update(['status' => $values['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now('Europe/Istanbul')]);
        });
        return response()->json(['ok' => true]);
    }

    private function isPreviousMonthVisit(TmgdVisit $visit): bool
    {
        return $this->isPreviousMonthDate($visit->visited_at);
    }

    private function isPreviousMonthDate(string $date): bool
    {
        return CarbonImmutable::parse($date, 'Europe/Istanbul')->startOfMonth()
            ->lt(CarbonImmutable::now('Europe/Istanbul')->startOfMonth());
    }

    private function createVisitChangeRequest(Request $request, TmgdVisit $visit, string $action, ?array $payload): void
    {
        abort_if(TmgdVisitChangeRequest::query()->where('visit_id', $visit->id)->where('status', 'pending')->exists(),
            422, 'Bu ziyaret için sonuçlanmamış bir değişiklik talebi zaten var.');
        TmgdVisitChangeRequest::create(['visit_id' => $visit->id, 'requested_by' => $request->user()->id,
            'action' => $action, 'payload' => $payload, 'status' => 'pending']);
    }

    public function confirmVisit(Request $request, TmgdVisit $visit)
    {
        $this->authorizeFacility($request->user(), $visit->facility, true);
        $values = $request->validate([
            'confirmation_status' => ['required', 'in:confirmed,not_confirmed,pending,expired'],
            'confirmation_date' => ['nullable', 'required_if:confirmation_status,confirmed', 'date_format:Y-m-d', 'before_or_equal:today'],
            'confirming_contact' => ['nullable', 'string', 'max:255'], 'confirmation_note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($values['confirmation_status'] === 'confirmed' && blank($values['confirming_contact'] ?? null)) {
            throw ValidationException::withMessages(['confirming_contact' => 'Onay veren işletme yetkilisinin adı gereklidir.']);
        }
        if ($values['confirmation_status'] === 'confirmed' && $values['confirmation_date'] < $visit->visited_at->format('Y-m-d')) {
            throw ValidationException::withMessages(['confirmation_date' => 'Onay tarihi ziyaret tarihinden önce olamaz.']);
        }
        if ($values['confirmation_status'] === 'not_confirmed' && blank($values['confirmation_note'] ?? null)) {
            throw ValidationException::withMessages(['confirmation_note' => 'Onay alınamadıysa kısa bir açıklama yazın.']);
        }
        $visit->update([
            'confirmation_status' => $values['confirmation_status'],
            'confirmation_date' => $values['confirmation_status'] === 'confirmed' ? $values['confirmation_date'] : null,
            'confirming_contact' => $values['confirmation_status'] === 'confirmed' ? ($values['confirming_contact'] ?? null) : null,
            'confirmation_note' => $values['confirmation_note'] ?? null,
        ]);
        return response()->json(['ok' => true]);
    }

    public function storeTraining(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility, true);
        $values = $request->validate([
            'training_type' => ['required', 'in:adr_basic,adr_specialty'],
            'trained_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $training = DB::transaction(function () use ($facility, $values, $request) {
            $training = $facility->trainings()->create([...$values, 'created_by' => $request->user()->id]);
            TmgdTrainingRecordHistory::create([
                'facility_id' => $facility->id, 'training_record_id' => $training->id,
                'user_id' => $request->user()->id, 'action' => 'created',
                'before' => null, 'after' => $this->trainingSnapshot($training),
            ]);
            return $training;
        });
        return response()->json(['ok' => true, 'id' => $training->id]);
    }

    public function updateTraining(Request $request, TmgdFacility $facility, TmgdTrainingRecord $training)
    {
        $this->authorizeFacility($request->user(), $facility, true);
        abort_unless($training->facility_id === $facility->id, 404);
        $values = $request->validate([
            'training_type' => ['required', 'in:adr_basic,adr_specialty'],
            'trained_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $changed = DB::transaction(function () use ($facility, $training, $values, $request) {
            $locked = TmgdTrainingRecord::query()->where('facility_id', $facility->id)->lockForUpdate()->findOrFail($training->id);
            abort_if($locked->training_type === 'legacy', 422, 'Türü belirtilmeyen eski eğitim kaydı düzenlenemez.');
            $before = $this->trainingSnapshot($locked);
            $locked->update($values);
            $after = $this->trainingSnapshot($locked->refresh());
            if ($before === $after) return false;
            TmgdTrainingRecordHistory::create([
                'facility_id' => $facility->id, 'training_record_id' => $locked->id,
                'user_id' => $request->user()->id, 'action' => 'updated', 'before' => $before, 'after' => $after,
            ]);
            return true;
        });
        return response()->json(['ok' => true, 'changed' => $changed]);
    }

    public function deleteTraining(Request $request, TmgdFacility $facility, TmgdTrainingRecord $training)
    {
        $this->authorizeFacility($request->user(), $facility, true);
        abort_unless($training->facility_id === $facility->id, 404);
        DB::transaction(function () use ($facility, $training, $request) {
            $locked = TmgdTrainingRecord::query()->where('facility_id', $facility->id)->lockForUpdate()->findOrFail($training->id);
            abort_if($locked->training_type === 'legacy', 422, 'Türü belirtilmeyen eski eğitim kaydı silinemez.');
            TmgdTrainingRecordHistory::create([
                'facility_id' => $facility->id, 'training_record_id' => $locked->id,
                'user_id' => $request->user()->id, 'action' => 'deleted',
                'before' => $this->trainingSnapshot($locked), 'after' => null,
            ]);
            $locked->delete();
        });
        return response()->json(['ok' => true]);
    }

    private function trainingSnapshot(TmgdTrainingRecord $training): array
    {
        return [
            'training_type' => $training->training_type,
            'trained_at' => $training->trained_at?->format('Y-m-d'),
            'note' => $training->note,
        ];
    }

    public function visualReport(Request $request)
    {
        $user = $request->user();
        $coordinator = $this->isCoordinator($user);
        $currentYear = (int) now('Europe/Istanbul')->year;
        $year = (int) $request->query('year', $currentYear);
        $facilities = $this->visibleFacilities($user, $coordinator)->with([
            'consultant:id,name', 'entries', 'trainings.creator:id,name',
            'visits' => fn ($query) => $query->with('advisor:id,name')->orderByDesc('visited_at'),
        ])->orderBy('name')->get();
        $firstStartYear = $facilities->pluck('started_at')->filter()->map(fn ($date) => CarbonImmutable::parse($date)->year)->min();
        $firstEntryYear = $facilities->flatMap(fn ($facility) => $facility->entries)
            ->where('obligation_key', 'annual_report')->filter(fn ($entry) => preg_match('/^\d{4}$/', $entry->period_key))
            ->min(fn ($entry) => (int) $entry->period_key);
        $firstYear = min(array_filter([(int) ($firstStartYear ?: 0), (int) ($firstEntryYear ?: 0), $currentYear]));
        abort_unless($year >= $firstYear && $year <= $currentYear, 404);
        $today = CarbonImmutable::today('Europe/Istanbul');
        $rows = $facilities->map(function (TmgdFacility $facility) use ($year, $today) {
            $entries = $facility->entries->keyBy(fn ($entry) => $entry->obligation_key.':'.$entry->period_key);
            $obligations = collect(self::OBLIGATIONS)->reject(fn (array $item) => $item['type'] === 'training')->map(function (array $item) use ($entries, $year, $today, $facility) {
                $period = $item['type'] === 'annual' ? (string) $year : 'current';
                $entry = $entries->get($item['key'].':'.$period);
                $preEngagementYear = $item['type'] === 'annual' && $facility->started_at && $year < (int) $facility->started_at->format('Y');
                $dueDate = match ($item['type']) {
                    'date' => $entry?->record_date ? CarbonImmutable::parse($entry->record_date)->startOfDay() : null,
                    'annual' => CarbonImmutable::create($year, 4, 30, 0, 0, 0, 'Europe/Istanbul'),
                    default => null,
                };
                $state = $preEngagementYear ? 'not_applicable' : ($item['type'] === 'annual'
                    ? (($entry?->state === 'done') ? 'done' : ($entry?->state === 'pending' ? ($today->gt($dueDate) ? 'overdue' : 'pending') : 'missing'))
                    : ($item['type'] === 'date'
                        ? (!$dueDate ? 'missing' : ($dueDate->lt($today) ? 'overdue' : ($dueDate->diffInDays($today) <= 60 ? 'soon' : 'ok')))
                        : ($entry?->state ?: 'missing')));
                return ['key' => $item['key'], 'label' => $item['label'], 'status' => $state,
                    'date' => $entry?->record_date?->format('Y-m-d'), 'note' => $entry?->note];
            })->values();
            $trainings = $facility->trainings->sortByDesc(fn ($training) => [$training->trained_at?->format('Y-m-d'), $training->id])->values()
                ->map(fn (TmgdTrainingRecord $training) => $this->serializeTraining($training, $today));
            $latestByType = $trainings->where('training_type', '!=', 'legacy')->groupBy('training_type')->map(fn ($items) => $items->first())->values();
            $visits = $facility->visits->map(fn (TmgdVisit $visit) => $this->serializeVisit($visit, $today));
            return [
                'id' => $facility->id, 'name' => $facility->name, 'address' => $facility->address,
                'consultant' => $facility->consultant?->name, 'status' => $facility->status,
                'obligations' => $obligations, 'trainings' => $trainings,
                'latest_trainings' => $latestByType->values(),
                'visits' => $visits, 'pending_visits' => $visits->whereIn('confirmation_status', ['pending', 'overdue'])->count(),
            ];
        })->values();
        $allObligations = $rows->flatMap(fn ($row) => $row['obligations']);
        $latestTrainings = $rows->flatMap(fn ($row) => $row['latest_trainings']);
        $missingTrainingTypes = $rows->sum(fn ($row) => max(0, count(self::TRAINING_TYPES) - $row['latest_trainings']->count()));
        return Inertia::render('TmgdGorselRapor', [
            'facilities' => $rows, 'isCoordinator' => $coordinator, 'selectedYear' => $year,
            'years' => range($firstYear, $currentYear),
            'summary' => [
                'facilities' => $rows->count(),
                'overdue' => $allObligations->where('status', 'overdue')->count() + $latestTrainings->where('status', 'overdue')->count(),
                'upcoming' => $allObligations->where('status', 'soon')->count() + $latestTrainings->whereIn('status', ['soon', 'critical'])->count(),
                'missing' => $allObligations->where('status', 'missing')->count() + $missingTrainingTypes,
                'pending_visits' => $rows->sum('pending_visits'),
                'annual_done' => $rows->sum(fn ($row) => $row['obligations']->where('key', 'annual_report')->where('status', 'done')->count()),
            ],
        ]);
    }

    public function report(Request $request)
    {
        $user = $request->user();
        $year = (int) $request->query('year', now('Europe/Istanbul')->year);
        $facilities = $this->visibleFacilities($user, $this->isCoordinator($user))->with(['consultant:id,name', 'entries', 'visits.advisor:id,name', 'trainings.creator:id,name'])->orderBy('name')->get();
        $currentYear = (int) now('Europe/Istanbul')->year;
        $firstStartYear = $facilities->pluck('started_at')->filter()->map(fn ($date) => (int) CarbonImmutable::parse($date)->format('Y'))->min();
        $firstEntryYear = DB::table('tmgd_obligation_entries')->whereIn('facility_id', $facilities->pluck('id'))
            ->where('obligation_key', 'annual_report')->whereRaw("period_key REGEXP '^[0-9]{4}$'")
            ->min(DB::raw('CAST(period_key AS UNSIGNED)'));
        $firstYear = min(array_filter([(int) ($firstStartYear ?: 0), (int) ($firstEntryYear ?: 0), $currentYear]));
        abort_unless($year >= $firstYear && $year <= $currentYear, 404);
        $payload = $facilities->map(fn (TmgdFacility $facility) => [
            'name' => $facility->name, 'address' => $facility->address, 'consultant' => $facility->consultant?->name,
            'contract_date' => $facility->contract_date?->format('d.m.Y'), 'started_at' => $facility->started_at?->format('d.m.Y'),
            'ended_at' => $facility->ended_at?->format('d.m.Y'), 'obligations' => $this->reportObligations($facility, $year),
            'visits' => $facility->visits->sortByDesc('visited_at')->take(3)->map(fn ($visit) => $this->serializeVisit($visit, CarbonImmutable::today('Europe/Istanbul')))->values(),
            'trainings' => $facility->trainings->sortByDesc('trained_at')->map(fn (TmgdTrainingRecord $training) => $this->serializeTraining($training, CarbonImmutable::today('Europe/Istanbul')))->values(),
        ]);
        return Pdf::loadView('reports.tmgd', ['facilities' => $payload, 'year' => $year, 'generatedAt' => now('Europe/Istanbul')])
            ->setPaper('a4', 'portrait')->download("tmgd-takip-{$year}.pdf");
    }

    private function reportObligations(TmgdFacility $facility, int $year): array
    {
        $items = [];
        foreach (self::OBLIGATIONS as $definition) {
            if ($definition['type'] === 'training') continue;
            $period = $definition['type'] === 'annual' ? (string) $year : 'current';
            $entry = $facility->entries->first(fn ($e) => $e->obligation_key === $definition['key'] && $e->period_key === $period);
            $preEngagementYear = $definition['type'] === 'annual' && $facility->started_at && $year < (int) $facility->started_at->format('Y');
            $due = match ($definition['type']) {
                'date' => $entry?->record_date,
                'training' => $entry?->record_date?->copy()->addYears(2),
                'annual' => CarbonImmutable::create($year, 4, 30, 0, 0, 0, 'Europe/Istanbul'),
                default => null,
            };
            $items[] = ['label' => $definition['label'], 'state' => $preEngagementYear ? 'Çalışma başlangıç yılından önce'
                : ($definition['type'] === 'suitability'
                ? match ($entry?->state) { 'suitable' => 'Uygun', 'unsuitable' => 'Uygun değil', 'exempt' => 'Muaf', default => 'İşaretlenmedi' }
                : ($definition['type'] === 'annual' ? match ($entry?->state) { 'done' => 'Tamamlandı ve onaylandı', 'pending' => 'Tamamlanmadı', default => 'Bilgi girilmedi' } : ($entry?->record_date ? 'Tarih girildi' : 'Bilgi girilmedi'))),
                'date' => $preEngagementYear ? '—' : ($definition['type'] === 'annual' && $entry?->state === 'done'
                    ? 'Bildirim: '.($entry->record_date?->format('d.m.Y') ?? '—').' · Onay: '.($entry->approved_at?->format('d.m.Y') ?? '—')
                    : ($due?->format('d.m.Y') ?? '—')),
                'note' => $entry?->note ?: '—'];
        }
        return $items;
    }

    private function serializeTraining(TmgdTrainingRecord $training, CarbonImmutable $today): array
    {
        $due = CarbonImmutable::parse($training->trained_at)->addYears(2)->startOfDay();
        $days = $today->diffInDays($due, false);
        $status = $due->lt($today) ? 'overdue' : ($days <= 30 ? 'critical' : ($days <= 60 ? 'soon' : 'ok'));
        return [
            'id' => $training->id, 'training_type' => $training->training_type,
            'label' => self::TRAINING_TYPES[$training->training_type] ?? 'Türü belirtilmemiş eski eğitim kaydı',
            'trained_at' => $training->trained_at?->format('Y-m-d'), 'due_date' => $due->format('Y-m-d'),
            'status' => $status, 'note' => $training->note,
            'created_by' => $training->creator?->name,
        ];
    }

    private function facilityStatus(TmgdFacility $facility): string
    {
        if ($facility->status === 'archived') return 'Arşivde';
        $today = CarbonImmutable::today('Europe/Istanbul');
        foreach ($facility->entries as $entry) {
            if ($entry->obligation_key === 'tmfb' && $entry->record_date && $entry->record_date->lt($today)) return 'Süresi geçmiş yükümlülük var';
        }
        foreach ($facility->trainings->where('training_type', '!=', 'legacy')->groupBy('training_type') as $records) {
            $latest = $records->sortByDesc('trained_at')->first();
            if ($latest?->trained_at && $latest->trained_at->copy()->addYears(2)->lt(CarbonImmutable::today('Europe/Istanbul'))) return 'Eğitim yenilemesi gecikmiş';
        }
        return 'Takipte';
    }

    private function serializeVisit(TmgdVisit $visit, CarbonImmutable $today): array
    {
        $due = CarbonImmutable::parse($visit->visited_at)->addDays(15);
        $status = $visit->confirmation_status;
        if ($status === 'pending' && $today->gt($due)) $status = 'overdue';
        if ($status === 'confirmed' && $visit->confirmation_date && CarbonImmutable::parse($visit->confirmation_date)->gt($due)) $status = 'late_confirmed';
        return ['id' => $visit->id, 'visited_at' => $visit->visited_at?->format('Y-m-d'), 'confirmation_due' => $due->format('Y-m-d'),
            'edevlet_notified_at' => $visit->edevlet_notified_at?->format('Y-m-d'),
            'edevlet_notified' => (bool) $visit->edevlet_notified_at,
            'edevlet_due' => CarbonImmutable::parse($visit->visited_at)->addDays(15)->format('Y-m-d'),
            'confirmation_status' => $status, 'confirmation_date' => $visit->confirmation_date?->format('Y-m-d'),
            'confirming_contact' => $visit->confirming_contact, 'confirmation_note' => $visit->confirmation_note,
            'visit_note' => $visit->visit_note, 'advisor' => $visit->advisor?->name,
            'approval_required' => $this->isPreviousMonthVisit($visit)];
    }

    private function visibleFacilities(User $user, bool $coordinator)
    {
        $query = TmgdFacility::query()->with('entries');
        if (!$coordinator) $query->where('consultant_user_id', $user->id);
        return $query;
    }

    private function firstAnnualYearForFacility(TmgdFacility $facility, int $currentYear): int
    {
        if ($facility->started_at) return (int) $facility->started_at->format('Y');

        $firstEntryYear = DB::table('tmgd_obligation_entries')->where('facility_id', $facility->id)
            ->where('obligation_key', 'annual_report')->whereRaw("period_key REGEXP '^[0-9]{4}$'")
            ->min(DB::raw('CAST(period_key AS UNSIGNED)'));

        return min((int) ($firstEntryYear ?: $currentYear), $currentYear);
    }

    private function authorizeFacility(User $user, TmgdFacility $facility, bool $write = false): void
    {
        $coordinator = $this->isCoordinator($user);
        abort_unless($coordinator || (int) $facility->consultant_user_id === (int) $user->id, 403);
        abort_if($write && $facility->status === 'archived' && !$coordinator, 403, 'Arşivdeki TMGD tesislerini yalnızca koordinatör güncelleyebilir.');
    }

    private function isCoordinator(User $user): bool
    {
        if ($user->role === 'admin') return true;
        return $user->moduleAccesses()->whereHas('module', fn ($q) => $q->where('key', 'tmgd'))->where('role', 'coordinator')->exists();
    }

    private function isTmgdPersonnel(int $userId): bool
    {
        return User::activeModuleConsultants('tmgd', [AppModule::ROLE_ADVISOR, 'coordinator'])
            ->whereKey($userId)->exists();
    }
}
