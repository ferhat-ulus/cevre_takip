<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Firm;
use App\Models\Offer;
use App\Models\OfferDeletionRequest;
use App\Models\OfferPriceHistory;
use App\Models\OfferRevisionHistory;
use App\Models\Config;
use App\Models\User;
use App\Services\ComplianceEngine;
use App\Services\CdhsPricingCalculator;
use App\Services\BusinessCalendar;
use App\Services\OfferFollowUpScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Inertia\Inertia;

class OfferController extends Controller
{
    private const SOURCES = ['web', 'person', 'business', 'other', 'e_ihale', 'direct_procurement'];
    private const STATUSES = ['olumlu', 'sozlesme_yenileme', 'olumsuz', 'bekleniyor', 'iptal'];

    public function index(Request $request)
    {
        $today = CarbonImmutable::today('Europe/Istanbul');
        $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
        $weekEnd = $today->endOfWeek(CarbonImmutable::SUNDAY)->toDateString();
        $base = Offer::query()->with(['preparer:id,name', 'noteHistory']);
        $active = (clone $base)->where('status', 'bekleniyor');

        $followups = (clone $active)->whereNotNull('follow_up_date')->whereDate('follow_up_date', '<=', $today)
            ->orderBy('follow_up_date')->get();
        $weekly = (clone $base)->whereNotNull('sent_date')->whereBetween('sent_date', [$weekStart, $weekEnd])
            ->orderBy('sent_date')->orderBy('customer_name')->get();
        $all = (clone $base)->orderByDesc('updated_at')->get();
        $pendingOfferIds = OfferDeletionRequest::query()->where('status', 'pending')->whereNotNull('offer_id')
            ->pluck('offer_id')->map(fn ($id) => (int) $id)->all();
        $pendingDeletionRequests = $request->user()->role === 'admin'
            ? (OfferDeletionRequest::query()->with('requester:id,name')->where('status', 'pending')->orderBy('created_at')->get()
                ->map(fn (OfferDeletionRequest $deletionRequest) => [
                    'id' => $deletionRequest->id,
                    'offer_id' => $deletionRequest->offer_id,
                    'offer' => $deletionRequest->offer_snapshot,
                    'reason' => $deletionRequest->reason,
                    'requested_by' => $deletionRequest->requester?->name ?? 'Bilinmiyor',
                    'created_at' => $deletionRequest->created_at?->toIso8601String(),
                ])->values())
            : [];
        $serializeWithDeletionStatus = fn (Offer $offer) => [
            ...$this->serialize($offer, $today),
            'deletion_pending' => in_array((int) $offer->id, $pendingOfferIds, true),
        ];

        return Inertia::render('TeklifTakip', [
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'weekSentCount' => (clone $base)->whereNotNull('sent_date')->whereBetween('sent_date', [$weekStart, $weekEnd])->count(),
            'followupDueCount' => (clone $active)->whereNotNull('follow_up_date')->whereDate('follow_up_date', $today)->count(),
            'followupOverdueCount' => (clone $active)->whereNotNull('follow_up_date')->whereDate('follow_up_date', '<', $today)->count(),
            'followups' => $followups->map($serializeWithDeletionStatus)->values(),
            'weeklyOffers' => $weekly->map($serializeWithDeletionStatus)->values(),
            'offers' => $all->map($serializeWithDeletionStatus)->values(),
            'pendingDeletionRequests' => $pendingDeletionRequests,
            'tags' => config('offer_tags'),
            'sourceOptions' => $this->sourceOptions(),
            'statusOptions' => $this->statusOptions(),
        ]);
    }

    public function definitions()
    {
        $definitions = config('offer_tag_definitions', []);
        $overrides = Config::query()->find('offer_tag_definitions')?->v ?? [];
        $definitions = array_map(function (array $definition) use ($overrides) {
            $override = $overrides[$definition['tag']] ?? [];
            return [...$definition, ...$override];
        }, $definitions);

        return Inertia::render('TeklifTanimlari', [
            'definitions' => $definitions,
            'isAdmin' => request()->user()?->role === 'admin',
        ]);
    }

    public function updateDefinitions(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Teklif tanımlarını yalnızca yöneticiler düzenleyebilir.');
        $tags = config('offer_tags', []);
        $values = $request->validate([
            'definitions' => ['required', 'array', 'size:'.count($tags)],
            'definitions.*.tag' => ['required', 'string', 'distinct', Rule::in($tags)],
            'definitions.*.expansion' => ['required', 'string', 'max:255'],
            'definitions.*.note' => ['nullable', 'string', 'max:1000'],
        ]);

        $saved = [];
        foreach ($values['definitions'] as $definition) {
            $saved[$definition['tag']] = [
                'expansion' => trim($definition['expansion']),
                'note' => trim((string) ($definition['note'] ?? '')),
            ];
        }
        Config::query()->updateOrCreate(['k' => 'offer_tag_definitions'], ['v' => $saved]);
        return response()->json(['ok' => true]);
    }

    public function create()
    {
        return Inertia::render('TeklifTakipForm', $this->formData());
    }

    public function edit(Offer $offer)
    {
        $offer->load(['priceHistory.user:id,name', 'revisionHistory.user:id,name']);
        $values = $offer->only([
            'firm_id', 'customer_type', 'customer_name', 'tax_office', 'tax_number',
            'contact_name', 'contact_phone', 'contact_email', 'additional_phones', 'additional_emails', 'address', 'tags',
            'source_type', 'source_detail', 'inquiry_date', 'sent_date', 'follow_up_date',
            'preparer_id', 'status', 'net_amount', 'note',
        ]);
        $values['id'] = $offer->id;
        $values['created_at'] = $offer->created_at?->toIso8601String();
        $values['updated_at'] = $offer->updated_at?->toIso8601String();
        if ($offer->status !== 'bekleniyor') {
            $values['follow_up_date'] = null;
        }
        $snapshot = $offer->cdhs_pricing_snapshot;
        $firm = $offer->firm_id ? Firm::query()->find($offer->firm_id) : null;
        $profile = ($firm?->data ?? [])['profile'] ?? [];
        $values['cdhs_pricing_snapshot'] = $snapshot;
        $values['cdhs_permit_scope'] = $snapshot['scope'] ?? $this->permitScope($profile['izinKonusu'] ?? '');
        $values['cdhs_permit_topic_keys'] = $snapshot['permit_topic_keys'] ?? ($profile['permitTopicKeys'] ?? []);
        $values['cdhs_license_topic_keys'] = $snapshot['license_topic_keys'] ?? ($profile['licenseTopicKeys'] ?? []);
        $values['sync_firm_name'] = false;

        return Inertia::render('TeklifTakipForm', $this->formData($values, $offer->priceHistory->map(fn ($history) => [
            'old_net_amount' => $history->old_net_amount,
            'new_net_amount' => $history->new_net_amount,
            'changed_at' => $history->created_at?->toIso8601String(),
            'changed_by' => $history->user?->name,
        ])->values()->all(), $offer->revisionHistory->map(fn ($history) => [
            'changes' => $history->changes,
            'changed_at' => $history->created_at?->toIso8601String(),
            'changed_by' => $history->user?->name,
        ])->values()->all()));
    }

    public function store(Request $request)
    {
        $values = $this->validated($request);
        $values['created_by'] = $request->user()->id;
        $offer = DB::transaction(function () use ($values, $request) {
            $syncName = !empty($values['sync_firm_name']);
            unset($values['sync_firm_name']);
            if ($this->isPositiveOutcome($values['status']) && empty($values['firm_id'])) {
                $firm = $this->createFirmFromOffer($values, $request->user());
                $values['firm_id'] = $firm->id;
                $values['customer_type'] = 'existing';
            } elseif (!empty($values['firm_id'])) {
                if ($syncName) $this->syncFirmName($values['firm_id'], $values['customer_name'], $request->user()->name);
                if ($this->isPositiveOutcome($values['status'])) $this->syncFirmDetails($values['firm_id'], $values, $request->user()->name);
            }
            $offer = Offer::create($values);
            if (trim((string) $offer->note) !== '') {
                $offer->noteHistory()->create([
                    'action' => 'added', 'note' => trim((string) $offer->note), 'changed_by' => $request->user()->id,
                ]);
            }
            return $offer;
        });

        return redirect()->route('offers.index')->with('success', 'Teklif kaydı oluşturuldu.');
    }

    public function update(Request $request, Offer $offer)
    {
        $values = $this->validated($request, $offer);

        DB::transaction(function () use ($request, $offer, $values): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            $oldAmount = $locked->net_amount === null ? null : number_format((float) $locked->net_amount, 2, '.', '');
            $newAmount = ($values['net_amount'] ?? null) === null ? null : number_format((float) $values['net_amount'], 2, '.', '');
            if ($oldAmount !== $newAmount) {
                OfferPriceHistory::create([
                    'offer_id' => $locked->id,
                    'old_net_amount' => $oldAmount,
                    'new_net_amount' => $newAmount,
                    'changed_by' => $request->user()->id,
                ]);
            }

            if ($locked->firm_id && !empty($values['sync_firm_name'])) {
                $this->syncFirmName($locked->firm_id, $values['customer_name'], $request->user()->name);
            }
            if ($this->isPositiveOutcome($values['status'])) {
                if (!$locked->firm_id) {
                    $firm = $this->createFirmFromOffer($values, $request->user());
                    $values['firm_id'] = $firm->id;
                    $values['customer_type'] = 'existing';
                } else {
                    $this->syncFirmDetails($locked->firm_id, $values, $request->user()->name);
                }
            }

            $oldNote = trim((string) $locked->note);
            $newNote = trim((string) ($values['note'] ?? ''));
            if ($oldNote !== $newNote) {
                $locked->noteHistory()->create([
                    'action' => $oldNote === '' ? 'added' : 'edited',
                    'note' => $newNote === '' ? '(Not içeriği temizlendi)' : $newNote,
                    'previous_note' => $oldNote ?: null,
                    'changed_by' => $request->user()->id,
                ]);
            }

            unset($values['sync_firm_name']);
            $trackedFields = [
                'firm_id', 'customer_type', 'customer_name', 'tax_office', 'tax_number', 'contact_name',
                'contact_phone', 'contact_email', 'additional_phones', 'additional_emails', 'address', 'tags', 'source_type', 'source_detail',
                'inquiry_date', 'sent_date', 'follow_up_date', 'preparer_id', 'status', 'net_amount',
                'note', 'cdhs_pricing_snapshot',
            ];
            $changes = [];
            foreach ($trackedFields as $field) {
                if (!array_key_exists($field, $values)) continue;
                $before = $locked->getAttribute($field);
                $after = $values[$field];
                $normalizedBefore = $this->normalizeRevisionValue($field, $before);
                $normalizedAfter = $this->normalizeRevisionValue($field, $after);
                if ($normalizedBefore !== $normalizedAfter) {
                    $changes[$field] = ['before' => $normalizedBefore, 'after' => $normalizedAfter];
                }
            }
            $locked->fill($values)->save();
            if ($changes) {
                OfferRevisionHistory::create([
                    'offer_id' => $locked->id,
                    'changes' => $changes,
                    'changed_by' => $request->user()->id,
                ]);
            }
        });

        return redirect()->route('offers.index')->with('success', 'Teklif kaydı güncellendi.');
    }

    public function requestDeletion(Request $request, Offer $offer)
    {
        $request->merge(['reason' => trim((string) $request->input('reason', ''))]);
        $input = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000']]);

        DB::transaction(function () use ($request, $offer, $input): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $hasPendingRequest = OfferDeletionRequest::query()->where('offer_id', $locked->id)
                ->where('status', 'pending')->exists();
            if ($hasPendingRequest) {
                throw ValidationException::withMessages(['reason' => 'Bu teklif için zaten yönetici onayı bekleyen bir silme talebi var.']);
            }

            OfferDeletionRequest::create([
                'offer_id' => $locked->id,
                'offer_snapshot' => [
                    'id' => $locked->id,
                    'customer_name' => $locked->customer_name,
                    'tags' => $locked->tags ?? [],
                    'sent_date' => $locked->sent_date?->toDateString(),
                    'status' => $locked->status,
                ],
                'reason' => $input['reason'],
                'requested_by' => $request->user()->id,
                'status' => 'pending',
            ]);
        });

        return redirect()->route('offers.index')->with('success', 'Silme talebi yönetici onayına gönderildi. Teklif onaylanana kadar listede kalacak.');
    }

    public function addNote(Request $request, Offer $offer)
    {
        $values = $request->validate(['note' => ['required', 'string', 'min:1', 'max:5000']]);
        DB::transaction(function () use ($request, $offer, $values): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $previous = trim((string) $locked->note);
            $addition = trim($values['note']);
            $locked->note = $previous === '' ? $addition : $previous."\n\n".$addition;
            $locked->save();
            $locked->noteHistory()->create(['action' => 'added', 'note' => $addition, 'previous_note' => $previous ?: null, 'changed_by' => $request->user()->id]);
        });

        return back()->with('success', 'Teklif notu eklendi.');
    }

    public function editNote(Request $request, Offer $offer)
    {
        $values = $request->validate(['note' => ['required', 'string', 'min:1', 'max:5000']]);
        DB::transaction(function () use ($request, $offer, $values): void {
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $previous = trim((string) $locked->note);
            $next = trim($values['note']);
            if ($previous === $next) return;
            $locked->note = $next;
            $locked->save();
            $locked->noteHistory()->create(['action' => 'edited', 'note' => $next, 'previous_note' => $previous ?: null, 'changed_by' => $request->user()->id]);
        });

        return back()->with('success', 'Teklif notu güncellendi.');
    }

    public function decideDeletion(Request $request, int $id, string $decision)
    {
        abort_unless(in_array($decision, ['approve', 'reject'], true), 404);

        DB::transaction(function () use ($request, $id, $decision): void {
            $deletionRequest = OfferDeletionRequest::query()->lockForUpdate()->findOrFail($id);
            abort_unless($deletionRequest->status === 'pending', 409, 'Bu silme talebi daha önce sonuçlandırılmış.');

            $deletionRequest->status = $decision === 'approve' ? 'approved' : 'rejected';
            $deletionRequest->reviewed_by = $request->user()->id;
            $deletionRequest->reviewed_at = now('Europe/Istanbul');
            $deletionRequest->save();

            if ($decision === 'approve' && $deletionRequest->offer_id) {
                Offer::query()->lockForUpdate()->find($deletionRequest->offer_id)?->delete();
            }
        });

        return redirect()->route('offers.index')->with('success', $decision === 'approve'
            ? 'Silme talebi onaylandı ve teklif kaydı kaldırıldı.'
            : 'Silme talebi reddedildi; teklif kaydı korundu.');
    }

    private function validated(Request $request, ?Offer $offer = null): array
    {
        $isAdmin = $request->user()->role === 'admin';
        if (in_array($request->input('status'), ['olumlu', 'sozlesme_yenileme', 'olumsuz', 'iptal'], true)) {
            $request->merge(['follow_up_date' => null]);
        }
        if ($request->filled('contact_phone')) {
            $request->merge(['contact_phone' => $this->normalizeTurkishPhone((string) $request->input('contact_phone'))]);
        }
        $additionalPhones = array_values(array_filter(array_map(fn ($phone) => $this->normalizeTurkishPhone((string) $phone), (array) $request->input('additional_phones', [])), fn ($phone) => trim($phone) !== ''));
        $additionalEmails = array_values(array_filter(array_map(fn ($email) => trim((string) $email), (array) $request->input('additional_emails', [])), fn ($email) => $email !== ''));
        if (blank($request->input('contact_phone')) && $additionalPhones) {
            $request->merge(['contact_phone' => array_shift($additionalPhones)]);
        }
        if (blank($request->input('contact_email')) && $additionalEmails) {
            $request->merge(['contact_email' => array_shift($additionalEmails)]);
        }
        $request->merge(['additional_phones' => $additionalPhones, 'additional_emails' => $additionalEmails]);
        $validated = $request->validate([
            'firm_id' => ['nullable', 'required_if:customer_type,existing', 'string', 'exists:firms,id'],
            'customer_type' => ['required', Rule::in(['existing', 'prospect'])],
            'customer_name' => ['required', 'string', 'max:255'],
            'tax_office' => ['nullable', 'string', 'max:150'],
            'tax_number' => ['nullable', 'string', 'max:32'],
            'allow_missing_tax_info' => ['sometimes', 'boolean'],
            'contact_name' => ['nullable', 'string', 'max:180'],
            'contact_phone' => ['nullable', 'string', 'regex:/^(?:05\d{2}|0[2-4]\d{2}) \d{3} \d{2} \d{2}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'additional_phones' => ['nullable', 'array', 'max:10'],
            'additional_phones.*' => ['string', 'regex:/^(?:05\d{2}|0[2-4]\d{2}) \d{3} \d{2} \d{2}$/'],
            'additional_emails' => ['nullable', 'array', 'max:10'],
            'additional_emails.*' => ['email', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'tags' => ['required', 'array', 'min:1'],
            'tags.*' => ['required', 'string', 'distinct', Rule::in(config('offer_tags'))],
            'source_type' => ['required', Rule::in(self::SOURCES)],
            'source_detail' => ['nullable', 'string', 'max:255'],
            'inquiry_date' => ['required', 'date_format:Y-m-d'],
            'sent_date' => ['nullable', 'date_format:Y-m-d'],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:sent_date'],
            'preparer_id' => [$isAdmin ? 'required' : 'nullable', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->where('active', true))],
            'status' => ['required', Rule::in(self::STATUSES)],
            'net_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'note' => ['nullable', 'string', 'max:5000'],
            'cdhs_permit_scope' => ['nullable', Rule::in(['ek1', 'ek2', 'other'])],
            'cdhs_permit_topic_keys' => ['nullable', 'array'],
            'cdhs_permit_topic_keys.*' => ['string', 'distinct', Rule::in(collect(config('environment_permit_catalog.permits'))->pluck('key')->all())],
            'cdhs_license_topic_keys' => ['nullable', 'array'],
            'cdhs_license_topic_keys.*' => ['string', 'distinct', Rule::in(collect(config('environment_permit_catalog.licenses'))->pluck('key')->all())],
            'sync_firm_name' => ['nullable', 'boolean'],
        ], [
            'contact_phone.regex' => 'Telefonu 0535 111 12 34 veya 0212 123 45 67 biçiminde girin. +90 ile başlayan numaraları da yapıştırabilirsiniz.',
            'additional_phones.*.regex' => 'Telefonu cep veya sabit hat biçiminde girin (ör. 0535 111 12 34 / 0212 123 45 67).',
        ]);

        $validated['preparer_id'] = $isAdmin
            ? (int) $validated['preparer_id']
            : ($offer?->preparer_id ?? $request->user()->id);

        if (in_array('ÇDHS', $validated['tags'], true)) {
            if (blank($validated['cdhs_permit_scope'] ?? null)) {
                throw ValidationException::withMessages(['cdhs_permit_scope' => 'ÇDHS teklifi için tesis ek kapsamını seçin.']);
            }
            $calculator = app(CdhsPricingCalculator::class);
            $snapshot = $calculator->calculate(
                $validated['cdhs_permit_scope'],
                $validated['cdhs_permit_topic_keys'] ?? [],
                $validated['cdhs_license_topic_keys'] ?? [],
            );
            if (($validated['net_amount'] ?? null) === null || $validated['net_amount'] === '') {
                $validated['net_amount'] = $snapshot['minimum_net_amount'];
            } elseif ((float) $validated['net_amount'] + 0.00001 < $snapshot['minimum_net_amount']) {
                throw ValidationException::withMessages([
                    'net_amount' => 'ÇDHS için hesaplanan asgari KDV hariç teklif tutarı '.number_format($snapshot['minimum_net_amount'], 2, ',', '.').' TL. Tutarı bu değere yükseltin.',
                ]);
            }
            $validated['cdhs_pricing_snapshot'] = $snapshot;
        } else {
            $validated['cdhs_pricing_snapshot'] = null;
        }
        unset($validated['cdhs_permit_scope'], $validated['cdhs_permit_topic_keys'], $validated['cdhs_license_topic_keys']);

        if (in_array($validated['source_type'], ['person', 'business', 'other'], true) && blank($validated['source_detail'] ?? null)) {
            throw ValidationException::withMessages(['source_detail' => 'Seçilen ulaşım kaynağı için ad veya açıklama girin.']);
        }
        if ($validated['status'] === 'bekleniyor' && !empty($validated['sent_date']) && empty($validated['follow_up_date'])) {
            $validated['follow_up_date'] = app(OfferFollowUpScheduler::class)
                ->dueDate($validated['sent_date'], $validated['tags'])
                ->toDateString();
        }

        $this->requireCompleteCustomerForPositive($validated);
        unset($validated['allow_missing_tax_info']);

        return $validated;
    }

    private function requireCompleteCustomerForPositive(array $values): void
    {
        if (!$this->isPositiveOutcome($values['status'] ?? null)) return;

        $rules = [
            'customer_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:180'],
            'contact_phone' => ['required', 'string', 'max:50'],
            'contact_email' => ['required', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:2000'],
        ];
        if (empty($values['allow_missing_tax_info'])) {
            $rules['tax_office'] = ['required', 'string', 'max:150'];
            $rules['tax_number'] = ['required', 'string', 'max:32'];
        }
        $check = Validator::make($values, $rules, [], [
            'customer_name' => 'unvan', 'tax_office' => 'vergi dairesi', 'tax_number' => 'vergi numarası',
            'contact_name' => 'iletişim kişisi', 'contact_phone' => 'telefon', 'contact_email' => 'e-posta', 'address' => 'adres',
        ]);
        if ($check->fails()) throw new ValidationException($check);
    }

    private function isPositiveOutcome(?string $status): bool
    {
        return in_array($status, ['olumlu', 'sozlesme_yenileme'], true);
    }

    private function createFirmFromOffer(array $values, User $user): Firm
    {
        $items = [];
        foreach (ComplianceEngine::keys() as $key) $items[$key] = ['s' => null];

        $preparer = User::query()->find($values['preparer_id']);
        return Firm::create([
            'id' => (string) Str::uuid(),
            'consultant_user_id' => $preparer?->isConsultantCapable() ? $preparer->id : null,
            'data' => [
                'name' => trim($values['customer_name']), 'sector' => '', 'status' => 'aktif',
                'note' => '', 'contact' => trim((string) ($values['contact_name'] ?? '')),
                'profile' => $this->firmProfile($values), 'items' => $items,
                'originOfferId' => true, 'updatedAt' => now()->toDateTimeString(), 'updatedBy' => $user->name,
            ],
        ]);
    }

    private function syncFirmDetails(string $firmId, array $values, string $updatedBy): void
    {
        $firm = Firm::query()->lockForUpdate()->findOrFail($firmId);
        $data = $firm->data ?? [];
        $data['contact'] = trim((string) ($values['contact_name'] ?? ''));
        $profile = $this->firmProfile($values);
        foreach (['taxOffice' => 'tax_office', 'taxNumber' => 'tax_number'] as $profileKey => $valueKey) {
            if (blank($values[$valueKey] ?? null)) unset($profile[$profileKey]);
        }
        $data['profile'] = array_merge($data['profile'] ?? [], $profile);
        $data['updatedAt'] = now()->toDateTimeString();
        $data['updatedBy'] = $updatedBy;
        $firm->data = $data;
        $firm->save();
    }

    private function syncFirmName(string $firmId, string $name, string $updatedBy): void
    {
        $firm = Firm::query()->lockForUpdate()->findOrFail($firmId);
        $data = $firm->data ?? [];
        $data['name'] = trim($name);
        $data['updatedAt'] = now()->toDateTimeString();
        $data['updatedBy'] = $updatedBy;
        $firm->data = $data;
        $firm->save();
    }

    private function firmProfile(array $values): array
    {
        return [
            'taxOffice' => trim((string) ($values['tax_office'] ?? '')),
            'taxNumber' => trim((string) ($values['tax_number'] ?? '')),
            'contactName' => trim((string) ($values['contact_name'] ?? '')),
            'phone' => trim((string) ($values['contact_phone'] ?? '')),
            'email' => trim((string) ($values['contact_email'] ?? '')),
            'address' => trim((string) ($values['address'] ?? '')),
        ];
    }

    private function normalizeRevisionValue(string $field, mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) return $value->format('Y-m-d');
        if ($field === 'net_amount') return $value === null || $value === '' ? null : number_format((float) $value, 2, '.', '');
        if (in_array($field, ['firm_id', 'preparer_id'], true)) return $value === null || $value === '' ? null : (string) $value;
        if (in_array($field, ['tags', 'cdhs_pricing_snapshot'], true)) return $value === null || $value === '' ? null : $value;
        return $value === '' ? null : $value;
    }

    private function formData(?array $offer = null, array $priceHistory = [], array $revisionHistory = []): array
    {
        $calendarYear = CarbonImmutable::now(BusinessCalendar::TIMEZONE)->year;
        if (!empty($offer['sent_date'])) {
            $calendarYear = min($calendarYear, CarbonImmutable::parse($offer['sent_date'], BusinessCalendar::TIMEZONE)->year);
        }
        $calendarEndYear = max(CarbonImmutable::now(BusinessCalendar::TIMEZONE)->year, $calendarYear) + 2;
        $firms = Firm::query()->orderBy('id')->get(['id', 'data'])->map(function (Firm $firm) {
            $profile = $firm->data['profile'] ?? [];
            return [
                'id' => $firm->id,
                'name' => $firm->data['name'] ?? 'İsimsiz Tesis',
                'tax_office' => $profile['taxOffice'] ?? '', 'tax_number' => $profile['taxNumber'] ?? '',
                'contact_name' => $profile['contactName'] ?? ($firm->data['contact'] ?? ''),
                'contact_phone' => $profile['phone'] ?? '', 'contact_email' => $profile['email'] ?? '',
                'address' => $profile['address'] ?? '',
                'permit_scope' => $this->permitScope($profile['izinKonusu'] ?? ''),
                'permit_topic_keys' => array_values($profile['permitTopicKeys'] ?? []),
                'license_topic_keys' => array_values($profile['licenseTopicKeys'] ?? []),
            ];
        })->values();

        return [
            'offer' => $offer,
            'priceHistory' => $priceHistory,
            'revisionHistory' => $revisionHistory,
            'firms' => $firms,
            'preparers' => User::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'tags' => config('offer_tags'),
            'sourceOptions' => $this->sourceOptions(),
            'statusOptions' => $this->statusOptions(),
            'followUpRules' => config('offer_follow_up'),
            'cdhsPricing' => app(CdhsPricingCalculator::class)->setup(),
            'blockedDates' => app(BusinessCalendar::class)->blockedDates(max(2020, $calendarYear - 1), min(2100, $calendarEndYear)),
        ];
    }

    private function permitScope(string $value): string
    {
        $normalized = mb_strtolower($value, 'UTF-8');
        if (str_contains($normalized, 'ek-1') || str_contains($normalized, 'ek 1')) return 'ek1';
        if (str_contains($normalized, 'ek-2') || str_contains($normalized, 'ek 2')) return 'ek2';
        return 'other';
    }

    private function serialize(Offer $offer, CarbonImmutable $today): array
    {
        $followUpDate = $offer->status === 'bekleniyor' ? $offer->follow_up_date?->toDateString() : null;
        $todayDate = $today->toDateString();

        return [
            'id' => $offer->id, 'firm_id' => $offer->firm_id,
            'customer_type' => $offer->customer_type, 'customer_name' => $offer->customer_name,
            'contact_name' => $offer->contact_name, 'contact_phone' => $offer->contact_phone,
            'contact_email' => $offer->contact_email,
            'additional_phones' => $offer->additional_phones ?? [],
            'additional_emails' => $offer->additional_emails ?? [],
            'note' => $offer->note,
            'note_history' => $offer->noteHistory->map(fn ($item) => [
                'id' => $item->id, 'action' => $item->action, 'note' => $item->note,
                'previous_note' => $item->previous_note, 'changed_by' => $item->user?->name ?? 'Bilinmiyor',
                'created_at' => $item->created_at?->toIso8601String(),
            ])->values(),
            'tags' => $offer->tags ?? [], 'source_type' => $offer->source_type, 'source_detail' => $offer->source_detail,
            'inquiry_date' => $offer->inquiry_date?->toDateString(), 'sent_date' => $offer->sent_date?->toDateString(),
            'follow_up_date' => $followUpDate, 'preparer' => $offer->preparer?->name,
            'status' => $offer->status, 'net_amount' => $offer->net_amount,
            'vat_amount' => $offer->net_amount === null ? null : round((float) $offer->net_amount * 0.20, 2),
            'gross_amount' => $offer->net_amount === null ? null : round((float) $offer->net_amount * 1.20, 2),
            'follow_up_state' => $offer->status !== 'bekleniyor' || !$followUpDate
                ? 'none'
                : ($followUpDate < $todayDate ? 'overdue' : ($followUpDate === $todayDate ? 'today' : 'upcoming')),
        ];
    }

    private function normalizeTurkishPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0090') && strlen($digits) === 14) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '90') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (str_starts_with($digits, '5') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        } elseif (preg_match('/^[2-4]\d{9}$/', $digits) === 1) {
            $digits = '0' . $digits;
        }

        if (preg_match('/^(?:05\d{9}|0[2-4]\d{9})$/', $digits) !== 1) {
            return $phone;
        }

        return substr($digits, 0, 4) . ' ' . substr($digits, 4, 3) . ' ' . substr($digits, 7, 2) . ' ' . substr($digits, 9, 2);
    }

    private function sourceOptions(): array
    {
        return [
            ['value' => 'web', 'label' => 'Web sitesi'], ['value' => 'person', 'label' => 'Kişi ismi'],
            ['value' => 'business', 'label' => 'İşletme ismi'], ['value' => 'other', 'label' => 'Diğer'],
            ['value' => 'e_ihale', 'label' => 'E-ihale'], ['value' => 'direct_procurement', 'label' => 'Doğrudan temin'],
        ];
    }

    private function statusOptions(): array
    {
        return [
            ['value' => 'olumlu', 'label' => 'Olumlu'], ['value' => 'sozlesme_yenileme', 'label' => 'Sözleşme yenileme'],
            ['value' => 'bekleniyor', 'label' => 'Değerlendiriliyor'], ['value' => 'olumsuz', 'label' => 'Olumsuz'],
            ['value' => 'iptal', 'label' => 'İptal'],
        ];
    }
}
