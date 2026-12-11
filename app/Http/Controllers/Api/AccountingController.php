<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountingFirmTopics;
use App\Models\AccountingCompany;
use App\Models\AccountingEngagement;
use App\Models\AccountingInstallment;
use App\Models\AccountingPayment;
use App\Models\AccountingReceivable;
use App\Models\AccountingTopicSyncRequest;
use App\Models\Firm;
use App\Models\FirmLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AccountingController extends Controller
{
    private const SERVICE_SECTIONS = [
        'cdhs' => 'ÇDHS',
        'ced_ptd' => 'ÇED-PTD',
        'cys_csed_pir' => 'ÇYPS-ÇSED-PİRHS',
        'kzcdhs' => 'KZÇDHS',
        'waste_transport' => 'Atık Taşıma',
        'd_class_treatment' => 'D SINIFI ATSHS',
        'tmgd' => 'TMGD',
        'project' => 'Proje',
    ];

    public function index(Request $request)
    {
        $period = $request->query('period', now('Europe/Istanbul')->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) $period = now('Europe/Istanbul')->format('Y-m');
        $section = (string) $request->query('section', 'overview');
        if ($section !== 'overview' && $section !== 'companies' && !array_key_exists($section, self::SERVICE_SECTIONS)) $section = 'overview';
        $periodDate = $period.'-01';

        $overviewMode = (string) $request->query('overview_mode', 'month');
        if (!in_array($overviewMode, ['month', 'year', 'range'], true)) $overviewMode = 'month';
        $overviewYear = (string) $request->query('overview_year', now('Europe/Istanbul')->format('Y'));
        if (!preg_match('/^\d{4}$/', $overviewYear) || (int) $overviewYear < 2000 || (int) $overviewYear > 2100) $overviewYear = now('Europe/Istanbul')->format('Y');
        $overviewFrom = null;
        $overviewTo = null;
        if ($overviewMode === 'year') {
            $overviewFrom = CarbonImmutable::createFromFormat('!Y-m-d', $overviewYear.'-01-01');
            $overviewTo = $overviewFrom->endOfYear();
        } elseif ($overviewMode === 'range') {
            try {
                $overviewFrom = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('overview_from'));
                $overviewTo = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('overview_to'));
                if ($overviewFrom->gt($overviewTo)) throw new \RuntimeException('Invalid range');
            } catch (\Throwable) {
                $overviewMode = 'month';
                $overviewFrom = null;
                $overviewTo = null;
            }
        }
        if ($overviewMode === 'month' || $overviewFrom === null || $overviewTo === null) {
            $overviewFrom = CarbonImmutable::createFromFormat('!Y-m-d', $periodDate)->startOfMonth();
            $overviewTo = $overviewFrom->endOfMonth();
        }

        $firms = Firm::query()->orderBy('id')->get(['id', 'data'])
            ->filter(fn (Firm $firm) => ($firm->data['status'] ?? 'aktif') === 'aktif')
            ->values();
        foreach ($firms as $firm) {
            $profile = $firm->data['profile'] ?? [];
            AccountingFirmTopics::query()->firstOrCreate(
                ['firm_id' => $firm->id],
                [
                    'permit_topic_keys' => array_values($profile['permitTopicKeys'] ?? []),
                    'license_topic_keys' => array_values($profile['licenseTopicKeys'] ?? []),
                    'approved_at' => now(),
                ],
            );
        }

        $receivables = in_array($section, ['overview','companies'], true) ? collect() : AccountingReceivable::query()->with('payments')
            ->whereDate('period_month', $periodDate)->where('service_type', $section)->orderBy('due_date')->orderBy('firm_id')->get();
        $accountingCompanies = AccountingCompany::query()->orderBy('is_archived')->orderBy('title')->get();
        $engagements = AccountingEngagement::query()->with(['company', 'installments.payments'])->latest()->get();
        $accountingChangeLogs = DB::table('accounting_change_logs')
            ->join('users', 'users.id', '=', 'accounting_change_logs.user_id')
            ->orderByDesc('accounting_change_logs.created_at')->limit(50)
            ->get(['accounting_change_logs.id','accounting_change_logs.entity_type','accounting_change_logs.entity_id','accounting_change_logs.action','accounting_change_logs.note','accounting_change_logs.created_at','users.name as actor'])
            ->map(fn ($log) => ['id' => $log->id, 'type' => $log->entity_type, 'entity_id' => $log->entity_id, 'action' => $log->action, 'note' => $log->note, 'created_at' => $log->created_at, 'actor' => $log->actor]);
        $firmIds = $firms->pluck('id')->merge($receivables->pluck('firm_id'))->unique()->values();
        $firmNames = Firm::query()->whereIn('id', $firmIds)->get(['id', 'data'])
            ->mapWithKeys(fn (Firm $firm) => [$firm->id => $firm->data['name'] ?? 'İsimsiz tesis']);
        $topicProfiles = AccountingFirmTopics::query()->whereIn('firm_id', $firmIds)->get()->keyBy('firm_id');
        $incoming = AccountingTopicSyncRequest::query()->with(['requester:id,name', 'decider:id,name'])
            ->where('target_module', 'accounting')->where('status', 'pending')->latest()->get();
        $outgoing = AccountingTopicSyncRequest::query()->with(['requester:id,name', 'decider:id,name'])
            ->where('source_module', 'accounting')->where('target_module', 'environment')
            ->where('status', 'pending')->latest()->get();
        $recentTopicRequests = AccountingTopicSyncRequest::query()->with(['requester:id,name', 'decider:id,name'])
            ->whereIn('status', ['accepted', 'rejected'])->latest('decided_at')->limit(10)->get();

        $catalog = config('environment_permit_catalog');
        $topicOptions = static fn (array $items) => collect($items)->map(fn ($item) => ['key' => $item['key'], 'label' => $item['label']])->values();
        $today = now('Europe/Istanbul')->toDateString();
        $rows = $receivables->map(function (AccountingReceivable $record) use ($firmNames, $today) {
            $paidNet = round((float) $record->payments->sum('net_amount'), 2);
            $net = (float) $record->net_amount;
            $vat = (float) $record->vat_rate;
            return [
                'id' => $record->id,
                'firm_id' => $record->firm_id,
                'firm_name' => $firmNames[$record->firm_id] ?? 'Silinmiş tesis',
                'period_month' => $record->period_month?->format('Y-m'),
                'due_date' => $record->due_date?->format('Y-m-d'),
                'due_days' => $record->due_days === null ? null : (int) $record->due_days,
                'net_amount' => round($net, 2),
                'vat_rate' => $vat,
                'vat_amount' => round($net * $vat / 100, 2),
                'gross_amount' => round($net * (100 + $vat) / 100, 2),
                'paid_net' => $paidNet,
                'remaining_net' => max(0, round($net - $paidNet, 2)),
                'status' => $paidNet >= $net ? 'paid' : ($paidNet > 0 ? 'partial' : ($record->due_date && $record->due_date->format('Y-m-d') < $today ? 'overdue' : 'open')),
                'invoice_issued' => $record->invoice_issued,
                'invoice_number' => $record->invoice_number,
                'invoice_date' => $record->invoice_date?->format('Y-m-d'),
                'note' => $record->note,
                'cdhs_pricing_mode' => $record->tariff_snapshot['cdhs_pricing_mode'] ?? null,
                'statutory_minimum_net_amount' => isset($record->tariff_snapshot['statutory_minimum_net_amount'])
                    ? (float) $record->tariff_snapshot['statutory_minimum_net_amount']
                    : null,
                'payments' => $record->payments->map(fn (AccountingPayment $payment) => [
                    'id' => $payment->id,
                    'paid_on' => $payment->paid_on?->format('Y-m-d'),
                    'net_amount' => (float) $payment->net_amount,
                    'vat_amount' => round((float) $payment->net_amount * $vat / 100, 2),
                    'gross_amount' => round((float) $payment->net_amount * (100 + $vat) / 100, 2),
                    'reference' => $payment->reference,
                    'note' => $payment->note,
                ])->values(),
            ];
        })->values();

        $byService = collect(self::SERVICE_SECTIONS)->map(fn ($label, $key) => [
            'key' => $key,
            'label' => $label,
            'invoice_count' => 0,
            'invoice_net' => 0.0,
            'invoice_vat' => 0.0,
            'invoice_gross' => 0.0,
            'collected_net' => 0.0,
            'collected_vat' => 0.0,
            'collected_gross' => 0.0,
            'outstanding_net' => 0.0,
            'overdue_net' => 0.0,
            'uninvoiced_net' => 0.0,
        ])->keyBy('key')->all();
        $overviewTotals = [
            'invoice_count' => 0, 'invoice_net' => 0.0, 'invoice_vat' => 0.0, 'invoice_gross' => 0.0,
            'collected_count' => 0, 'collected_net' => 0.0, 'collected_vat' => 0.0, 'collected_gross' => 0.0,
            'outstanding_net' => 0.0, 'overdue_net' => 0.0, 'uninvoiced_net' => 0.0,
        ];
        $overviewRecords = $section === 'overview' ? AccountingReceivable::query()->with('payments')->get() : collect();
        $startDate = $overviewFrom->toDateString();
        $endDate = $overviewTo->toDateString();
        $periodStart = $overviewFrom->startOfMonth()->toDateString();
        $periodEnd = $overviewTo->endOfMonth()->toDateString();
        foreach ($overviewRecords as $record) {
            $service = $record->service_type;
            if (!isset($byService[$service])) continue;
            $net = (float) $record->net_amount;
            $rate = (float) $record->vat_rate;
            $invoiceDate = $record->invoice_date?->toDateString();
            if ($record->invoice_issued && $invoiceDate && $invoiceDate >= $startDate && $invoiceDate <= $endDate) {
                $vat = round($net * $rate / 100, 2);
                $byService[$service]['invoice_count']++;
                $byService[$service]['invoice_net'] += $net;
                $byService[$service]['invoice_vat'] += $vat;
                $byService[$service]['invoice_gross'] += $net + $vat;
                $overviewTotals['invoice_count']++;
                $overviewTotals['invoice_net'] += $net;
                $overviewTotals['invoice_vat'] += $vat;
                $overviewTotals['invoice_gross'] += $net + $vat;
            }
            if (!$record->invoice_issued && $record->period_month && $record->period_month->toDateString() >= $periodStart && $record->period_month->toDateString() <= $periodEnd) {
                $byService[$service]['uninvoiced_net'] += $net;
                $overviewTotals['uninvoiced_net'] += $net;
            }
            $paidByEnd = 0.0;
            foreach ($record->payments as $payment) {
                $paidOn = $payment->paid_on?->toDateString();
                $paymentNet = (float) $payment->net_amount;
                if ($paidOn && $paidOn <= $endDate) $paidByEnd += $paymentNet;
                if ($paidOn && $paidOn >= $startDate && $paidOn <= $endDate) {
                    $paymentVat = round($paymentNet * $rate / 100, 2);
                    $byService[$service]['collected_net'] += $paymentNet;
                    $byService[$service]['collected_vat'] += $paymentVat;
                    $byService[$service]['collected_gross'] += $paymentNet + $paymentVat;
                    $overviewTotals['collected_count']++;
                    $overviewTotals['collected_net'] += $paymentNet;
                    $overviewTotals['collected_vat'] += $paymentVat;
                    $overviewTotals['collected_gross'] += $paymentNet + $paymentVat;
                }
            }
            if ($record->invoice_issued && $invoiceDate && $invoiceDate <= $endDate) {
                $outstanding = max(0, round($net - $paidByEnd, 2));
                $byService[$service]['outstanding_net'] += $outstanding;
                $overviewTotals['outstanding_net'] += $outstanding;
                if ($outstanding > 0 && $record->due_date && $record->due_date->toDateString() < $endDate) {
                    $byService[$service]['overdue_net'] += $outstanding;
                    $overviewTotals['overdue_net'] += $outstanding;
                }
            }
        }
        foreach ($engagements as $engagement) {
            $service = $engagement->service_type;
            if (!isset($byService[$service])) continue;
            $vatRate = (float) $engagement->vat_rate;
            foreach ($engagement->installments as $installment) {
                $net = (float) $installment->net_amount;
                $invoiceDate = $installment->invoice_date?->toDateString();
                if ($installment->invoice_issued && $invoiceDate && $invoiceDate >= $startDate && $invoiceDate <= $endDate) {
                    $vat = round($net * $vatRate / 100, 2);
                    $byService[$service]['invoice_count']++;
                    $byService[$service]['invoice_net'] += $net;
                    $byService[$service]['invoice_vat'] += $vat;
                    $byService[$service]['invoice_gross'] += $net + $vat;
                    $overviewTotals['invoice_count']++;
                    $overviewTotals['invoice_net'] += $net;
                    $overviewTotals['invoice_vat'] += $vat;
                    $overviewTotals['invoice_gross'] += $net + $vat;
                }
                $paidByEnd = 0.0;
                foreach ($installment->payments as $payment) {
                    $paidOn = $payment->paid_on?->toDateString();
                    $paymentNet = (float) $payment->net_amount;
                    if ($paidOn && $paidOn <= $endDate) $paidByEnd += $paymentNet;
                    if ($paidOn && $paidOn >= $startDate && $paidOn <= $endDate) {
                        $paymentVat = round($paymentNet * $vatRate / 100, 2);
                        $byService[$service]['collected_net'] += $paymentNet;
                        $byService[$service]['collected_vat'] += $paymentVat;
                        $byService[$service]['collected_gross'] += $paymentNet + $paymentVat;
                        $overviewTotals['collected_count']++;
                        $overviewTotals['collected_net'] += $paymentNet;
                        $overviewTotals['collected_vat'] += $paymentVat;
                        $overviewTotals['collected_gross'] += $paymentNet + $paymentVat;
                    }
                }
                $triggerDate = $installment->purpose === 'finish'
                    ? $engagement->completed_on?->toDateString()
                    : $engagement->started_on?->toDateString();
                if (!$installment->invoice_issued && $triggerDate && $triggerDate >= $startDate && $triggerDate <= $endDate) {
                    $byService[$service]['uninvoiced_net'] += $net;
                    $overviewTotals['uninvoiced_net'] += $net;
                }
                if ($installment->invoice_issued && $invoiceDate && $invoiceDate <= $endDate) {
                    $outstanding = max(0, round($net - $paidByEnd, 2));
                    $byService[$service]['outstanding_net'] += $outstanding;
                    $overviewTotals['outstanding_net'] += $outstanding;
                    if ($outstanding > 0 && $installment->due_date && $installment->due_date->toDateString() < $endDate) {
                        $byService[$service]['overdue_net'] += $outstanding;
                        $overviewTotals['overdue_net'] += $outstanding;
                    }
                }
            }
        }
        foreach ($byService as &$serviceTotals) {
            foreach ($serviceTotals as $key => $value) {
                if (is_float($value)) $serviceTotals[$key] = round($value, 2);
            }
        }
        unset($serviceTotals);
        foreach ($overviewTotals as $key => $value) {
            if (is_float($value)) $overviewTotals[$key] = round($value, 2);
        }

        $topicLabels = collect($catalog['permits'] ?? [])->merge($catalog['licenses'] ?? [])->keyBy('key')->map(fn ($item) => $item['label']);
        $receivableByFirm = $rows->keyBy('firm_id');
        $pricingSetup = app(\App\Services\CdhsPricingCalculator::class)->setup();
        $pricingAvailable = (int) substr($period, 0, 4) === $pricingSetup['year']
            && $pricingSetup['year'] === $pricingSetup['fee_catalog_year'];
        $cdhsFirms = $firms->map(function (Firm $firm) use ($topicProfiles, $receivableByFirm, $pricingAvailable, $period) {
            $topicProfile = $topicProfiles[$firm->id] ?? null;
            $regular = (bool) ($topicProfile?->regular_consulting ?? false);
            $scope = in_array($topicProfile?->cdhs_scope, ['ek1', 'ek2', 'other'], true) ? $topicProfile->cdhs_scope : null;
            $pricing = null;
            if ($pricingAvailable && $scope !== null) {
                $pricing = app(\App\Services\CdhsPricingCalculator::class)->calculate(
                    $scope,
                    $topicProfile?->permit_topic_keys ?? [],
                    $topicProfile?->license_topic_keys ?? [],
                );
            }
            $receivable = $receivableByFirm[$firm->id] ?? null;

            return [
                'id' => $firm->id,
                'name' => $firm->data['name'] ?? 'İsimsiz tesis',
                'regular_consulting' => $regular,
                'cadence_months' => (int) ($topicProfile?->cdhs_cadence_months ?: 1),
                'start_month' => $topicProfile?->cdhs_start_month,
                'service_due_for_period' => $this->isCdhsServiceDue($topicProfile?->cdhs_start_month, (int) ($topicProfile?->cdhs_cadence_months ?: 1), $period),
                'cdhs_scope' => $scope,
                'scope_label' => ['ek1' => 'Ek-1', 'ek2' => 'Ek-2', 'other' => 'Kapsam dışı'][$scope] ?? '',
                'scope_configured' => $scope !== null,
                'permit_topic_keys' => $topicProfile?->permit_topic_keys ?? [],
                'license_topic_keys' => $topicProfile?->license_topic_keys ?? [],
                'pricing' => $pricing ? [
                    'minimum_wage_amount' => $pricing['base_amount'],
                    'document_fee_amount' => $pricing['topic_addition_total'],
                    'document_fee_lines' => array_map(fn ($line) => [
                        'label' => $line['label'],
                        'unit_net_fee' => $line['unit_net_fee'],
                        'amount' => $line['amount'],
                    ], $pricing['topic_additions']),
                    'net_total' => $pricing['minimum_net_amount'],
                    'vat_amount' => round($pricing['minimum_net_amount'] * 0.20, 2),
                    'gross_total' => round($pricing['minimum_net_amount'] * 1.20, 2),
                ] : null,
                'receivable' => $receivable,
            ];
        })->values();
        $serializeRequest = fn (AccountingTopicSyncRequest $sync) => [
            'id' => $sync->id,
            'firm_id' => $sync->firm_id,
            'firm_name' => $firmNames[$sync->firm_id] ?? 'Silinmiş tesis',
            'source_module' => $sync->source_module,
            'before_topics' => $sync->before_topics,
            'proposed_topics' => $sync->proposed_topics,
            'requested_by' => $sync->requester?->name ?? 'Bilinmiyor',
            'created_at' => $sync->created_at?->toIso8601String(),
            'status' => $sync->status,
            'decided_by' => $sync->decider?->name,
            'decided_at' => $sync->decided_at?->toIso8601String(),
            'decision_note' => $sync->decision_note,
            'can_decide' => $sync->target_module === 'accounting' || $request->user()->role === 'admin',
        ];

        return Inertia::render('Muhasebe', [
            'period' => $period,
            'section' => $section,
            'showTopicApprovals' => $request->boolean('topic_approvals'),
            'sectionLabel' => $section === 'overview' ? 'Genel Bakış' : ($section === 'companies' ? 'Cari Firmalar' : self::SERVICE_SECTIONS[$section]),
            'sections' => collect(['overview' => 'Genel Bakış', 'companies' => 'Cari Firmalar'] + self::SERVICE_SECTIONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'overview' => [
                'mode' => $overviewMode,
                'year' => $overviewFrom->format('Y'),
                'from' => $startDate,
                'to' => $endDate,
                'totals' => $overviewTotals,
                'by_service' => array_values($byService),
            ],
            'firms' => $firms->map(fn (Firm $firm) => [
                'id' => $firm->id,
                'name' => $firm->data['name'] ?? 'İsimsiz tesis',
                'topics' => [
                    'permit_topic_keys' => $topicProfiles[$firm->id]?->permit_topic_keys ?? [],
                    'license_topic_keys' => $topicProfiles[$firm->id]?->license_topic_keys ?? [],
                ],
                'regular_consulting' => (bool) ($topicProfiles[$firm->id]?->regular_consulting ?? false),
                'cdhs_scope' => $topicProfiles[$firm->id]?->cdhs_scope,
            ])->values(),
            'cdhsFirms' => $cdhsFirms,
            'cdhsTariffYear' => $pricingSetup['year'],
            'cdhsFeeCatalogYear' => $pricingSetup['fee_catalog_year'],
            'cdhsPricingAvailable' => $pricingAvailable,
            'receivables' => $rows,
            'accountingCompanies' => $accountingCompanies->map(fn (AccountingCompany $company) => [
                'id' => $company->id, 'title' => $company->title, 'tax_office' => $company->tax_office,
                'tax_number' => $company->tax_number, 'luca_code' => $company->luca_code, 'address' => $company->address,
                'contact_name' => $company->contact_name, 'phone' => $company->phone, 'email' => $company->email, 'note' => $company->note, 'is_archived' => $company->is_archived,
            ])->values(),
            'engagements' => $engagements->map(fn (AccountingEngagement $engagement) => [
                'id' => $engagement->id, 'company_id' => $engagement->company_id,
                'company' => $engagement->company?->title ?? 'Firma kaydı bulunamadı',
                'service_type' => $engagement->service_type, 'service_label' => self::SERVICE_SECTIONS[$engagement->service_type] ?? $engagement->service_type,
                'title' => $engagement->title, 'kind' => $engagement->engagement_kind, 'cadence_months' => $engagement->cadence_months,
                'started_on' => $engagement->started_on?->format('Y-m-d'), 'completed_on' => $engagement->completed_on?->format('Y-m-d'),
                'total_net_amount' => (float) $engagement->total_net_amount, 'vat_rate' => (float) $engagement->vat_rate,
                'withholding_type' => $engagement->withholding_type, 'withholding_rate' => (float) $engagement->withholding_rate,
                'status' => $engagement->status, 'note' => $engagement->note,
                'installments' => $engagement->installments->map(fn (AccountingInstallment $installment) => [
                    'id' => $installment->id, 'number' => $installment->installment_number, 'purpose' => $installment->purpose,
                    'net_amount' => (float) $installment->net_amount, 'planned_on' => $installment->planned_on?->format('Y-m-d'),
                    'due_days' => $installment->due_days, 'invoice_issued' => $installment->invoice_issued,
                    'invoice_number' => $installment->invoice_number, 'invoice_date' => $installment->invoice_date?->format('Y-m-d'),
                    'due_date' => $installment->due_date?->format('Y-m-d'),
                    'paid_net' => (float) $installment->payments->sum('net_amount'),
                    'payments' => $installment->payments->map(fn ($payment) => ['id' => $payment->id, 'paid_on' => $payment->paid_on?->format('Y-m-d'), 'net_amount' => (float) $payment->net_amount, 'reference' => $payment->reference, 'note' => $payment->note])->values(),
                ])->values(),
            ])->values(),
            'accountingChangeLogs' => $accountingChangeLogs,
            'incomingTopicRequests' => $incoming->map($serializeRequest)->values(),
            'outgoingTopicRequests' => $outgoing->map($serializeRequest)->values(),
            'recentTopicRequests' => $recentTopicRequests->map($serializeRequest)->values(),
            'topicLabels' => $topicLabels->all(),
            'permitTopics' => $topicOptions($catalog['permits'] ?? []),
            'licenseTopics' => $topicOptions($catalog['licenses'] ?? []),
            'summary' => [
                'expected_net' => round((float) $rows->sum('net_amount'), 2),
                'collected_net' => round((float) $rows->sum('paid_net'), 2),
                'remaining_net' => round((float) $rows->sum('remaining_net'), 2),
                'vat_rate' => 20,
            ],
            'isAdmin' => $request->user()->role === 'admin',
        ]);
    }

    public function storeAccountingCompany(Request $request)
    {
        $values = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'tax_office' => ['nullable', 'string', 'max:150'],
            'tax_number' => ['nullable', 'string', 'max:32'], 'luca_code' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:3000'], 'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:3000'],
        ]);
        $company = AccountingCompany::create([...$values, 'created_by' => $request->user()->id]);
        $this->logAccountingChange($request, 'company', $company->id, 'created', null, $company->only(['title','tax_office','tax_number','luca_code','address','contact_name','phone','email','note']));
        return back()->with('success', 'Cari firma kaydedildi.');
    }

    public function updateAccountingCompany(Request $request, AccountingCompany $company)
    {
        abort_if($company->is_archived, 409, 'Arşivlenmiş cari firma düzenlenemez.');
        $values = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'tax_office' => ['nullable', 'string', 'max:150'],
            'tax_number' => ['nullable', 'string', 'max:32'], 'luca_code' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:3000'], 'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:3000'], 'change_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $before = $company->only(['title','tax_office','tax_number','luca_code','address','contact_name','phone','email','note']);
        $company->fill(collect($values)->except('change_note')->all())->save();
        $this->logAccountingChange($request, 'company', $company->id, 'updated', $before, $company->only(array_keys($before)), $values['change_note'] ?? null);
        return back()->with('success', 'Cari firma bilgileri güncellendi.');
    }

    public function archiveAccountingCompany(Request $request, AccountingCompany $company)
    {
        $values = $request->validate(['confirmation' => ['required', 'accepted'], 'change_note' => ['nullable', 'string', 'max:2000']]);
        if ($company->engagements()->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['confirmation' => 'Aktif işi bulunan firma arşivlenemez; önce iş durumunu tamamlandı veya iptal olarak güncelleyin.']);
        }
        $before = $company->only(['title','tax_office','tax_number','luca_code','address','contact_name','phone','email','note','is_archived']);
        $company->is_archived = true;
        $company->save();
        $this->logAccountingChange($request, 'company', $company->id, 'archived', $before, $company->only(array_keys($before)), $values['change_note'] ?? null);
        return back()->with('success', 'Cari firma arşivlendi.');
    }

    public function storeEngagement(Request $request)
    {
        $values = $request->validate([
            'company_id' => ['required', 'integer', 'exists:accounting_companies,id'],
            'service_type' => ['required', Rule::in(['ced_ptd','cys_csed_pir','kzcdhs','waste_transport','project'])],
            'title' => ['nullable', 'string', 'max:255'],
            'started_on' => ['nullable', 'date_format:Y-m-d'], 'total_net_amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'withholding_type' => ['required', Rule::in(['none','consulting_9_10','road_freight_2_10','road_service_5_10','other_5_10','manual'])],
            'withholding_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'installments' => ['required', 'array', 'min:2', 'max:3'],
            'installments.*.net_amount' => ['required', 'numeric', 'min:0.01'],
            'installments.*.planned_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $fixedWithholdingRates = ['none' => 0, 'consulting_9_10' => 90, 'road_freight_2_10' => 20, 'road_service_5_10' => 50, 'other_5_10' => 50];
        if (isset($fixedWithholdingRates[$values['withholding_type']]) && (float) $values['withholding_rate'] !== (float) $fixedWithholdingRates[$values['withholding_type']]) {
            throw ValidationException::withMessages(['withholding_rate' => 'Seçilen tevkifat türünün oranı değiştirilemez; özel bir oran gerekiyorsa “Muhasebe tarafından belirlenecek” seçeneğini kullanın.']);
        }
        $installmentTotal = round(collect($values['installments'])->sum(fn ($row) => (float) $row['net_amount']), 2);
        if (abs($installmentTotal - round((float) $values['total_net_amount'], 2)) > 0.01) {
            throw ValidationException::withMessages(['installments' => 'Taksit tutarlarının toplamı işin KDV hariç toplam tutarına eşit olmalıdır.']);
        }
        $company = AccountingCompany::query()->where('is_archived', false)->findOrFail($values['company_id']);
        $engagement = DB::transaction(function () use ($request, $values, $company) {
            $engagement = AccountingEngagement::create([
                'company_id' => $company->id, 'service_type' => $values['service_type'], 'title' => $values['title'] ?? null,
                'engagement_kind' => 'project', 'cadence_months' => null,
                'started_on' => $values['started_on'] ?? null, 'total_net_amount' => round((float) $values['total_net_amount'], 2),
                'vat_rate' => $values['vat_rate'], 'withholding_type' => $values['withholding_type'], 'withholding_rate' => $values['withholding_rate'],
                'note' => $values['note'] ?? null, 'created_by' => $request->user()->id,
            ]);
            foreach (array_values($values['installments']) as $index => $row) {
                $purpose = count($values['installments']) === 1 ? 'start' : ($index === 0 ? 'start' : ($index === count($values['installments']) - 1 ? 'finish' : 'other'));
                $engagement->installments()->create(['installment_number' => $index + 1, 'purpose' => $purpose, 'net_amount' => round((float) $row['net_amount'], 2), 'planned_on' => $row['planned_on'] ?? null]);
            }
            $this->logAccountingChange($request, 'engagement', $engagement->id, 'created', null, $engagement->toArray());
            return $engagement;
        });
        return back()->with('success', 'Muhasebe işi ve ödeme planı kaydedildi.');
    }

    public function updateEngagement(Request $request, AccountingEngagement $engagement)
    {
        $values = $request->validate([
            'title' => ['nullable', 'string', 'max:255'], 'started_on' => ['nullable', 'date_format:Y-m-d'],
            'completed_on' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:5000'],
            'change_note' => ['nullable', 'string', 'max:2000'], 'confirmation' => ['required', 'accepted'],
        ]);
        $before = $engagement->only(['title','started_on','completed_on','note','status']);
        $engagement->fill(collect($values)->only(['title','started_on','completed_on','note'])->all());
        if (array_key_exists('completed_on', $values)) $engagement->status = !empty($values['completed_on']) ? 'completed' : 'active';
        $engagement->save();
        $this->logAccountingChange($request, 'engagement', $engagement->id, 'updated', $before, $engagement->only(array_keys($before)), $values['change_note'] ?? null);
        return back()->with('success', 'İş bilgileri güncellendi.');
    }

    public function archiveEngagement(Request $request, AccountingEngagement $engagement)
    {
        $values = $request->validate(['confirmation' => ['required', 'accepted'], 'change_note' => ['nullable', 'string', 'max:2000']]);
        $before = $engagement->only(['status','completed_on']);
        $engagement->status = 'archived';
        $engagement->save();
        $this->logAccountingChange($request, 'engagement', $engagement->id, 'archived', $before, $engagement->only(array_keys($before)), $values['change_note'] ?? null);
        return back()->with('success', 'İş arşivlendi.');
    }

    public function updateInstallmentInvoice(Request $request, AccountingInstallment $installment)
    {
        $values = $request->validate([
            'invoice_issued' => ['required','boolean'], 'invoice_number' => ['nullable','string','max:100','required_if:invoice_issued,true'],
            'invoice_date' => ['nullable','date_format:Y-m-d','required_if:invoice_issued,true'], 'due_days' => ['nullable','integer','min:0','max:3650'],
            'confirmation' => ['required','accepted'], 'change_note' => ['nullable','string','max:2000'],
        ]);
        $before = $installment->only(['invoice_issued','invoice_number','invoice_date','due_days','due_date']);
        $installment->invoice_issued = $values['invoice_issued'];
        $installment->invoice_number = $values['invoice_issued'] ? ($values['invoice_number'] ?? null) : null;
        $installment->invoice_date = $values['invoice_issued'] ? ($values['invoice_date'] ?? null) : null;
        $installment->due_days = $values['due_days'] ?? null;
        $installment->due_date = $values['invoice_issued'] && isset($values['invoice_date']) && isset($values['due_days'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $values['invoice_date'])->addDays((int) $values['due_days'])->toDateString() : null;
        $installment->save();
        $this->logAccountingChange($request, 'installment', $installment->id, 'invoice_updated', $before, $installment->only(array_keys($before)), $values['change_note'] ?? null);
        return back()->with('success', 'Fatura durumu kaydedildi.');
    }

    public function storeInstallmentPayment(Request $request, AccountingInstallment $installment)
    {
        $values = $request->validate([
            'paid_on' => ['required','date_format:Y-m-d'], 'net_amount' => ['required','numeric','min:0.01','max:999999999999.99'],
            'reference' => ['nullable','string','max:150'], 'note' => ['nullable','string','max:2000'],
        ]);
        DB::transaction(function () use ($request, $installment, $values) {
            $locked = AccountingInstallment::query()->lockForUpdate()->findOrFail($installment->id);
            $paid = (float) $locked->payments()->sum('net_amount');
            if (round($paid + (float) $values['net_amount'], 2) > (float) $locked->net_amount + 0.001) {
                throw ValidationException::withMessages(['net_amount' => 'Tahsilat, taksit tutarını aşamaz.']);
            }
            $locked->payments()->create([...$values, 'created_by' => $request->user()->id]);
        });
        return back()->with('success', 'Taksit tahsilatı kaydedildi.');
    }

    private function logAccountingChange(Request $request, string $type, int $id, string $action, ?array $before, ?array $after, ?string $note = null): void
    {
        DB::table('accounting_change_logs')->insert([
            'entity_type' => $type, 'entity_id' => $id, 'action' => $action,
            'before_data' => $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : null,
            'after_data' => $after ? json_encode($after, JSON_UNESCAPED_UNICODE) : null,
            'note' => $note, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function storeReceivable(Request $request)
    {
        $values = $request->validate([
            'firm_id' => ['required', 'string', 'exists:firms,id'],
            'period_month' => ['required', 'date_format:Y-m'],
            'service_type' => ['required', Rule::in(array_keys(self::SERVICE_SECTIONS))],
            'due_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'net_amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'cdhs_pricing_mode' => ['nullable', Rule::in(['formula', 'special'])],
            'invoice_issued' => ['required', 'boolean'],
            'invoice_number' => ['nullable', 'string', 'max:100', 'required_if:invoice_issued,true'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d', 'required_if:invoice_issued,true'],
            'note' => ['nullable', 'string', 'max:3000'],
        ]);
        $firm = Firm::findOrFail($values['firm_id']);
        if (($firm->data['status'] ?? 'aktif') !== 'aktif') throw ValidationException::withMessages(['firm_id' => 'Arşivdeki tesis için yeni muhasebe dönemi açılamaz.']);
        $topics = AccountingFirmTopics::query()->firstOrCreate(
            ['firm_id' => $firm->id],
            ['permit_topic_keys' => $firm->data['profile']['permitTopicKeys'] ?? [], 'license_topic_keys' => $firm->data['profile']['licenseTopicKeys'] ?? [], 'approved_at' => now()],
        );
        $netAmount = round((float) $values['net_amount'], 2);
        $tariffSnapshot = [
            'permit_topic_keys' => $topics->permit_topic_keys ?? [],
            'license_topic_keys' => $topics->license_topic_keys ?? [],
            'snapshot_at' => now()->toIso8601String(),
        ];
        if ($values['service_type'] === 'cdhs') {
            if ($topics->regular_consulting && !$this->isCdhsServiceDue($topics->cdhs_start_month, (int) ($topics->cdhs_cadence_months ?: 1), $values['period_month'])) {
                throw ValidationException::withMessages(['period_month' => 'Seçilen ay bu tesisin ÇDHS hizmet periyoduna denk gelmiyor. Hizmet verilen dönemi seçin.']);
            }
            $calculator = app(\App\Services\CdhsPricingCalculator::class);
            $scope = in_array($topics->cdhs_scope, ['ek1', 'ek2', 'other'], true) ? $topics->cdhs_scope : null;
            if ($scope === null) {
                throw ValidationException::withMessages(['firm_id' => 'Muhasebe modülünde ÇDHS ek kapsamı seçilmemiş. Bu tesis için ek kapsam belirlenene kadar fiyat oluşturulamaz.']);
            }
            $pricingSetup = $calculator->setup();
            $pricingYearAvailable = (int) substr($values['period_month'], 0, 4) === $pricingSetup['year']
                && $pricingSetup['year'] === $pricingSetup['fee_catalog_year'];
            if ($pricingYearAvailable) {
                $minimum = $calculator->calculate(
                    $scope,
                    $topics->permit_topic_keys ?? [],
                    $topics->license_topic_keys ?? [],
                )['minimum_net_amount'];
                $pricingMode = $values['cdhs_pricing_mode'] ?? 'formula';
                if ($pricingMode === 'formula') {
                    $netAmount = (float) $minimum;
                } elseif ($netAmount + 0.001 < (float) $minimum) {
                    throw ValidationException::withMessages(['net_amount' => 'Özel ÇDHS fiyatı, Bakanlık formülünün belirlediği alt sınırdan düşük olamaz.']);
                }
                $tariffSnapshot['cdhs_pricing_mode'] = $pricingMode;
                $tariffSnapshot['statutory_minimum_net_amount'] = (float) $minimum;
            }
        }
        try {
            AccountingReceivable::create([
                'firm_id' => $firm->id,
                'period_month' => $values['period_month'].'-01',
                'service_type' => $values['service_type'],
                'due_days' => $values['due_days'],
                'due_date' => $values['invoice_issued'] && !empty($values['invoice_date'])
                    ? CarbonImmutable::createFromFormat('Y-m-d', $values['invoice_date'])->addDays((int) $values['due_days'])->toDateString()
                    : null,
                'net_amount' => $netAmount,
                'vat_rate' => 20,
                'invoice_issued' => $values['invoice_issued'],
                'invoice_number' => $values['invoice_issued'] ? ($values['invoice_number'] ?? null) : null,
                'invoice_date' => $values['invoice_issued'] ? ($values['invoice_date'] ?? null) : null,
                'tariff_snapshot' => $tariffSnapshot,
                'note' => $values['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);
        } catch (\Illuminate\Database\QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                throw ValidationException::withMessages(['firm_id' => 'Bu tesis ve bölüm için seçilen ayda kayıt zaten var.']);
            }
            throw $exception;
        }

        return redirect()->route('accounting.index', ['period' => $values['period_month'], 'section' => $values['service_type']])->with('success', 'Aylık vade kaydı oluşturuldu.');
    }

    public function saveCdhsSettings(Request $request, string $firm)
    {
        $values = $request->validate([
            'regular_consulting' => ['required', 'boolean'],
            'cadence_months' => ['required', 'integer', Rule::in([1, 3, 4])],
            'start_month' => ['required', 'date_format:Y-m'],
            'cdhs_scope' => ['nullable', 'string', Rule::in(['ek1', 'ek2', 'other'])],
        ]);
        $facility = Firm::query()->findOrFail($firm);
        $profile = $facility->data['profile'] ?? [];
        $topics = AccountingFirmTopics::query()->firstOrCreate(
            ['firm_id' => $facility->id],
            ['permit_topic_keys' => $profile['permitTopicKeys'] ?? [], 'license_topic_keys' => $profile['licenseTopicKeys'] ?? [], 'approved_at' => now()],
        );
        $scope = array_key_exists('cdhs_scope', $values) ? $values['cdhs_scope'] : $topics->cdhs_scope;
        if ($values['regular_consulting'] && !in_array($scope, ['ek1', 'ek2', 'other'], true)) {
            throw ValidationException::withMessages(['cdhs_scope' => 'Düzenli ÇDHS tercihi için önce Ek-1, Ek-2 veya Kapsam dışı seçin.']);
        }
        $topics->regular_consulting = $values['regular_consulting'];
        $topics->cdhs_scope = $scope;
        $topics->cdhs_cadence_months = (int) $values['cadence_months'];
        $topics->cdhs_start_month = $values['start_month'];
        $topics->save();

        return redirect()->route('accounting.index', ['section' => 'cdhs', 'period' => $request->input('period', now('Europe/Istanbul')->format('Y-m'))])->with('success', 'ÇDHS danışmanlık tercihi kaydedildi.');
    }

    private function isCdhsServiceDue(?string $startMonth, int $cadenceMonths, string $period): bool
    {
        if (!$startMonth) return $cadenceMonths === 1;
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $startMonth)) return false;
        $start = CarbonImmutable::createFromFormat('!Y-m', $startMonth, 'Europe/Istanbul');
        $selected = CarbonImmutable::createFromFormat('!Y-m', $period, 'Europe/Istanbul');
        $months = (($selected->year - $start->year) * 12) + $selected->month - $start->month;

        return $months >= 0 && $months % max(1, $cadenceMonths) === 0;
    }

    public function storePayment(Request $request, AccountingReceivable $receivable)
    {
        $values = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'net_amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'reference' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $receivable, $values) {
            $locked = AccountingReceivable::query()->lockForUpdate()->findOrFail($receivable->id);
            $paid = (float) $locked->payments()->sum('net_amount');
            if (round($paid + (float) $values['net_amount'], 2) > (float) $locked->net_amount + 0.001) {
                throw ValidationException::withMessages(['net_amount' => 'Tahsilat, kalan KDV hariç tutarı aşamaz.']);
            }
            $locked->payments()->create([...$values, 'net_amount' => round((float) $values['net_amount'], 2), 'created_by' => $request->user()->id]);
        });

        return redirect()->route('accounting.index', ['period' => $receivable->period_month->format('Y-m'), 'section' => $receivable->service_type])->with('success', 'Tahsilat kaydedildi.');
    }

    public function proposeTopics(Request $request)
    {
        $permitKeys = array_column(config('environment_permit_catalog.permits'), 'key');
        $licenseKeys = array_column(config('environment_permit_catalog.licenses'), 'key');
        $values = $request->validate([
            'firm_id' => ['required', 'string', 'exists:firms,id'],
            'period' => ['nullable', 'date_format:Y-m'],
            'permit_topic_keys' => ['required', 'array', 'max:20'],
            'permit_topic_keys.*' => ['string', 'distinct', Rule::in($permitKeys)],
            'license_topic_keys' => ['required', 'array', 'max:100'],
            'license_topic_keys.*' => ['string', 'distinct', Rule::in($licenseKeys)],
        ]);
        $firm = Firm::findOrFail($values['firm_id']);
        $profile = $firm->data['profile'] ?? [];
        $topics = AccountingFirmTopics::query()->firstOrCreate(
            ['firm_id' => $firm->id],
            ['permit_topic_keys' => $profile['permitTopicKeys'] ?? [], 'license_topic_keys' => $profile['licenseTopicKeys'] ?? [], 'approved_at' => now()],
        );
        $proposed = ['permit_topic_keys' => array_values($values['permit_topic_keys']), 'license_topic_keys' => array_values($values['license_topic_keys'])];
        $before = ['permit_topic_keys' => $topics->permit_topic_keys ?? [], 'license_topic_keys' => $topics->license_topic_keys ?? []];
        if ($proposed === $before) throw ValidationException::withMessages(['permit_topic_keys' => 'Seçimlerde değişiklik yok.']);
        $this->ensureNoPendingRequest($firm->id);
        AccountingTopicSyncRequest::create([
            'firm_id' => $firm->id, 'source_module' => 'accounting', 'target_module' => 'environment',
            'before_topics' => $before, 'proposed_topics' => $proposed, 'requested_by' => $request->user()->id,
        ]);

        return redirect()->route('accounting.index', ['section' => 'cdhs', 'period' => $values['period'] ?? now('Europe/Istanbul')->format('Y-m')])->with('success', 'Konu değişikliği Çevre Takip onayına gönderildi.');
    }

    public function decideTopicRequest(Request $request, AccountingTopicSyncRequest $syncRequest, string $decision)
    {
        abort_unless(in_array($decision, ['accept', 'reject'], true), 404);
        $values = $request->validate(['decision_note' => [$decision === 'reject' ? 'required' : 'nullable', 'string', 'max:2000']]);
        $isAdmin = $request->user()->role === 'admin';
        if ($syncRequest->target_module === 'environment' && !$isAdmin) abort(403, 'Çevre Takip hedefli konu talebini yalnızca yönetici karara bağlayabilir.');
        abort_unless($syncRequest->status === 'pending', 409, 'Bu konu talebi daha önce sonuçlandırılmış.');

        DB::transaction(function () use ($request, $syncRequest, $decision, $values) {
            $locked = AccountingTopicSyncRequest::query()->lockForUpdate()->findOrFail($syncRequest->id);
            abort_unless($locked->status === 'pending', 409, 'Bu konu talebi daha önce sonuçlandırılmış.');
            $snapshot = AccountingFirmTopics::query()->firstOrCreate(
                ['firm_id' => $locked->firm_id],
                ['permit_topic_keys' => [], 'license_topic_keys' => [], 'approved_at' => now()],
            );
            $current = ['permit_topic_keys' => $snapshot->permit_topic_keys ?? [], 'license_topic_keys' => $snapshot->license_topic_keys ?? []];
            if ($decision === 'accept' && $current !== $locked->before_topics) {
                throw ValidationException::withMessages(['decision_note' => 'Tesisin onaylı konu listesi bu talep oluşturulduktan sonra değişmiş. Güncel listeyle yeni bir talep oluşturulmalı.']);
            }

            if ($decision === 'accept') {
                if ($locked->target_module === 'environment') {
                    $firm = Firm::query()->lockForUpdate()->findOrFail($locked->firm_id);
                    $data = $firm->data;
                    $data['profile'] = array_merge($data['profile'] ?? [], $locked->proposed_topics);
                    $data['updatedAt'] = now()->toDateTimeString();
                    $data['updatedBy'] = $request->user()->name;
                    $firm->data = $data;
                    $firm->save();
                    FirmLog::create([
                        'firm_id' => $firm->id, 'user_id' => $request->user()->id,
                        'action' => 'accounting_topics_approved',
                        'description' => 'Muhasebe modülünden gelen izin/lisans konusu değişikliği onaylandı ve tesis kaydına işlendi.',
                    ]);
                }
                $snapshot->permit_topic_keys = $locked->proposed_topics['permit_topic_keys'] ?? [];
                $snapshot->license_topic_keys = $locked->proposed_topics['license_topic_keys'] ?? [];
                $snapshot->approved_at = now();
                $snapshot->approved_by = $request->user()->id;
                $snapshot->save();
                $locked->status = 'accepted';
            } else {
                $locked->status = 'rejected';
            }
            $locked->decided_by = $request->user()->id;
            $locked->decision_note = $values['decision_note'] ?? null;
            $locked->decided_at = now();
            $locked->save();
        });

        return redirect()->route('accounting.index', ['section' => 'cdhs'])->with('success', $decision === 'accept' ? 'Konu değişikliği onaylandı.' : 'Konu değişikliği reddedildi.');
    }

    private function ensureNoPendingRequest(string $firmId): void
    {
        if (AccountingTopicSyncRequest::query()->where('firm_id', $firmId)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['firm_id' => 'Bu tesis için sonuçlanmamış bir konu değişikliği var. Önce mevcut talep karara bağlanmalı.']);
        }
    }
}
