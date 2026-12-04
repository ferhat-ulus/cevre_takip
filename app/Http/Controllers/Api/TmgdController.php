<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppModule;
use App\Models\TmgdFacility;
use App\Models\TmgdObligationEntry;
use App\Models\TmgdVisit;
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

    public function index(Request $request)
    {
        $user = $request->user();
        $coordinator = $this->isCoordinator($user);
        $query = $this->visibleFacilities($user, $coordinator)->with('consultant:id,name')->withCount([
            'visits as pending_visit_count' => fn ($q) => $q->where('confirmation_status', 'pending'),
        ])->orderBy('name');
        $facilities = $query->get()->map(fn (TmgdFacility $facility) => [
            'id' => $facility->id, 'name' => $facility->name, 'address' => $facility->address,
            'consultant' => $facility->consultant?->name, 'pending_visit_count' => $facility->pending_visit_count,
            'status' => $this->facilityStatus($facility),
        ]);

        return Inertia::render('TmgdTakip', [
            'facilities' => $facilities,
            'isCoordinator' => $coordinator,
            'coordinatorAssigned' => AppModule::query()->where('key', 'tmgd')->whereHas('userAccesses', fn ($q) => $q->where('role', 'coordinator'))->exists(),
            'consultants' => $coordinator ? User::query()->where('role', 'employee')->where('active', true)
                ->whereHas('moduleAccesses', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('key', 'tmgd'))->whereIn('role', [AppModule::ROLE_ADVISOR, 'coordinator']))
                ->orderBy('name')->get(['id', 'name']) : [],
            'years' => range((int) now('Europe/Istanbul')->year - 1, (int) now('Europe/Istanbul')->year + 1),
            'selectedYear' => (int) $request->query('year', now('Europe/Istanbul')->year),
        ]);
    }

    public function storeFacility(Request $request)
    {
        abort_unless($this->isCoordinator($request->user()), 403);
        $values = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'address' => ['nullable', 'string', 'max:2000'],
            'consultant_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        abort_unless($this->isTmgdPersonnel((int) $values['consultant_user_id']), 422, 'Seçilen kullanıcı TMGD danışmanı veya koordinatörü değil.');
        $facility = TmgdFacility::create([...$values, 'created_by' => $request->user()->id]);
        return response()->json(['ok' => true, 'id' => $facility->id]);
    }

    public function updateFacility(Request $request, TmgdFacility $facility)
    {
        abort_unless($this->isCoordinator($request->user()), 403);
        $values = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'address' => ['nullable', 'string', 'max:2000'],
            'consultant_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        abort_unless($this->isTmgdPersonnel((int) $values['consultant_user_id']), 422, 'Seçilen kullanıcı TMGD danışmanı veya koordinatörü değil.');
        $facility->update($values);
        return response()->json(['ok' => true]);
    }

    public function show(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility);
        $year = (int) $request->query('year', now('Europe/Istanbul')->year);
        $entries = $facility->entries()->whereIn('period_key', ['current', (string) $year])->get()
            ->keyBy(fn ($entry) => $entry->obligation_key.':'.$entry->period_key);
        $today = CarbonImmutable::today('Europe/Istanbul');
        $obligations = collect(self::OBLIGATIONS)->map(function (array $item) use ($entries, $year, $today) {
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
            elseif ($item['type'] === 'annual') $status = $state === 'done' ? 'done' : ($today->gt($dueDate) ? 'overdue' : ($dueDate->diffInDays($today) <= 30 ? 'critical' : ($dueDate->diffInDays($today) <= 60 ? 'soon' : 'pending')));
            elseif ($dueDate) {
                $status = $dueDate->lt($today) ? 'overdue' : ($dueDate->diffInDays($today) <= 30 ? 'critical' : ($dueDate->diffInDays($today) <= 60 ? 'soon' : 'ok'));
            }
            return [...$item, 'state' => $state, 'record_date' => $entry?->record_date?->format('Y-m-d'), 'note' => $entry?->note,
                'due_date' => $dueDate?->format('Y-m-d'), 'status' => $status];
        })->values();

        $visits = $facility->visits()->with('advisor:id,name')->orderByDesc('visited_at')->get()->map(fn (TmgdVisit $visit) => $this->serializeVisit($visit, $today));
        return Inertia::render('TmgdTesis', [
            'facility' => ['id' => $facility->id, 'name' => $facility->name, 'address' => $facility->address,
                'consultant' => $facility->consultant?->name, 'consultant_user_id' => $facility->consultant_user_id],
            'obligations' => $obligations, 'visits' => $visits, 'isCoordinator' => $this->isCoordinator($request->user()),
            'selectedYear' => $year, 'years' => range((int) now('Europe/Istanbul')->year - 1, (int) now('Europe/Istanbul')->year + 1),
            'consultants' => $this->isCoordinator($request->user()) ? User::query()->where('role', 'employee')->where('active', true)
                ->whereHas('moduleAccesses', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('key', 'tmgd'))->whereIn('role', [AppModule::ROLE_ADVISOR, 'coordinator']))
                ->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function saveObligations(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility);
        $values = $request->validate(['year' => ['required', 'integer', 'between:2020,2100'], 'entries' => ['required', 'array']]);
        $definitions = collect(self::OBLIGATIONS)->keyBy('key');
        DB::transaction(function () use ($values, $facility, $request, $definitions) {
            foreach ($values['entries'] as $key => $data) {
                $definition = $definitions->get($key);
                if (!$definition || !is_array($data)) continue;
                $period = $definition['type'] === 'annual' ? (string) $values['year'] : 'current';
                $rules = [
                    'state' => ['nullable', 'in:suitable,unsuitable,done,pending'],
                    'record_date' => ['nullable', 'date'],
                    'note' => ['nullable', 'string', 'max:500'],
                ];
                $clean = validator($data, $rules)->validate();
                if ($definition['type'] === 'suitability' && !empty($clean['state']) && !in_array($clean['state'], ['suitable', 'unsuitable'], true)) {
                    throw ValidationException::withMessages(["entries.$key.state" => 'Bu başlık için Uygun veya Uygun değil seçin.']);
                }
                if ($definition['type'] === 'annual' && ($clean['state'] ?? null) === 'done' && empty($clean['record_date'])) {
                    throw ValidationException::withMessages(["entries.$key.record_date" => 'Tamamlandı olarak işaretlemek için bildirim tarihini girin.']);
                }
                if (in_array($definition['type'], ['date', 'training'], true)) $clean['state'] = null;
                TmgdObligationEntry::updateOrCreate(
                    ['facility_id' => $facility->id, 'obligation_key' => $key, 'period_key' => $period],
                    ['state' => $clean['state'] ?? null, 'record_date' => $clean['record_date'] ?? null,
                        'note' => $clean['note'] ?? null, 'updated_by' => $request->user()->id]
                );
            }
        });
        return response()->json(['ok' => true]);
    }

    public function storeVisit(Request $request, TmgdFacility $facility)
    {
        $this->authorizeFacility($request->user(), $facility);
        $values = $request->validate(['visited_at' => ['required', 'date', 'before_or_equal:today'], 'visit_note' => ['nullable', 'string', 'max:1000']]);
        $visit = TmgdVisit::create([...$values, 'facility_id' => $facility->id,
            'advisor_user_id' => $request->user()->id, 'created_by' => $request->user()->id]);
        return response()->json(['ok' => true, 'id' => $visit->id]);
    }

    public function confirmVisit(Request $request, TmgdVisit $visit)
    {
        $this->authorizeFacility($request->user(), $visit->facility);
        $values = $request->validate([
            'confirmation_status' => ['required', 'in:confirmed,not_confirmed,pending'],
            'confirming_contact' => ['nullable', 'string', 'max:255'], 'confirmation_note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($values['confirmation_status'] === 'confirmed' && blank($values['confirming_contact'] ?? null)) {
            throw ValidationException::withMessages(['confirming_contact' => 'Onay veren işletme yetkilisinin adı gereklidir.']);
        }
        if ($values['confirmation_status'] === 'not_confirmed' && blank($values['confirmation_note'] ?? null)) {
            throw ValidationException::withMessages(['confirmation_note' => 'Onay alınamadıysa kısa bir açıklama yazın.']);
        }
        $visit->update([
            'confirmation_status' => $values['confirmation_status'],
            'confirmation_date' => $values['confirmation_status'] === 'confirmed' ? now('Europe/Istanbul')->toDateString() : null,
            'confirming_contact' => $values['confirmation_status'] === 'confirmed' ? ($values['confirming_contact'] ?? null) : null,
            'confirmation_note' => $values['confirmation_note'] ?? null,
        ]);
        return response()->json(['ok' => true]);
    }

    public function report(Request $request)
    {
        $user = $request->user();
        $year = (int) $request->query('year', now('Europe/Istanbul')->year);
        $facilities = $this->visibleFacilities($user, $this->isCoordinator($user))->with(['consultant:id,name', 'entries', 'visits.advisor:id,name'])->orderBy('name')->get();
        $payload = $facilities->map(fn (TmgdFacility $facility) => [
            'name' => $facility->name, 'address' => $facility->address, 'consultant' => $facility->consultant?->name,
            'obligations' => $this->reportObligations($facility, $year),
            'visits' => $facility->visits->sortByDesc('visited_at')->take(3)->map(fn ($visit) => $this->serializeVisit($visit, CarbonImmutable::today('Europe/Istanbul')))->values(),
        ]);
        return Pdf::loadView('reports.tmgd', ['facilities' => $payload, 'year' => $year, 'generatedAt' => now('Europe/Istanbul')])
            ->setPaper('a4', 'portrait')->download("tmgd-takip-{$year}.pdf");
    }

    private function reportObligations(TmgdFacility $facility, int $year): array
    {
        $items = [];
        foreach (self::OBLIGATIONS as $definition) {
            $period = $definition['type'] === 'annual' ? (string) $year : 'current';
            $entry = $facility->entries->first(fn ($e) => $e->obligation_key === $definition['key'] && $e->period_key === $period);
            $due = match ($definition['type']) {
                'date' => $entry?->record_date,
                'training' => $entry?->record_date?->copy()->addYears(2),
                'annual' => CarbonImmutable::create($year, 4, 30, 0, 0, 0, 'Europe/Istanbul'),
                default => null,
            };
            $items[] = ['label' => $definition['label'], 'state' => $definition['type'] === 'suitability'
                ? match ($entry?->state) { 'suitable' => 'Uygun', 'unsuitable' => 'Uygun değil', default => 'İşaretlenmedi' }
                : ($definition['type'] === 'annual' ? (($entry?->state === 'done') ? 'Tamamlandı' : 'Tamamlanmadı') : ($entry?->record_date ? 'Tarih girildi' : 'Bilgi girilmedi')),
                'date' => $definition['type'] === 'annual' && $entry?->state === 'done' ? $entry->record_date?->format('d.m.Y') : ($due?->format('d.m.Y') ?? '—'),
                'note' => $entry?->note ?: '—'];
        }
        return $items;
    }

    private function facilityStatus(TmgdFacility $facility): string
    {
        $today = CarbonImmutable::today('Europe/Istanbul');
        foreach ($facility->entries as $entry) {
            if ($entry->obligation_key === 'tmfb' && $entry->record_date && $entry->record_date->lt($today)) return 'Süresi geçmiş yükümlülük var';
            if ($entry->obligation_key === 'training' && $entry->record_date && $entry->record_date->copy()->addYears(2)->lt($today)) return 'Eğitim yenilemesi gecikmiş';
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
            'confirmation_status' => $status, 'confirmation_date' => $visit->confirmation_date?->format('Y-m-d'),
            'confirming_contact' => $visit->confirming_contact, 'confirmation_note' => $visit->confirmation_note,
            'visit_note' => $visit->visit_note, 'advisor' => $visit->advisor?->name];
    }

    private function visibleFacilities(User $user, bool $coordinator)
    {
        $query = TmgdFacility::query()->with('entries');
        if (!$coordinator) $query->where('consultant_user_id', $user->id);
        return $query;
    }

    private function authorizeFacility(User $user, TmgdFacility $facility): void
    {
        abort_unless($this->isCoordinator($user) || (int) $facility->consultant_user_id === (int) $user->id, 403);
    }

    private function isCoordinator(User $user): bool
    {
        if ($user->role === 'admin') return true;
        return $user->moduleAccesses()->whereHas('module', fn ($q) => $q->where('key', 'tmgd'))->where('role', 'coordinator')->exists();
    }

    private function isTmgdPersonnel(int $userId): bool
    {
        return User::query()->where('id', $userId)->where('role', 'employee')->where('active', true)
            ->whereHas('moduleAccesses', fn ($q) => $q->whereHas('module', fn ($m) => $m->where('key', 'tmgd'))->whereIn('role', [AppModule::ROLE_ADVISOR, 'coordinator']))->exists();
    }
}
