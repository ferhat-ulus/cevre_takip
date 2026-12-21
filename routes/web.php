<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Middleware\EnsureEnvironmentModuleSelected;
use App\Http\Middleware\EnsureWasteModuleSelected;
use App\Http\Middleware\EnsureOfferModuleSelected;
use App\Http\Middleware\EnsureTmgdModuleSelected;
use App\Http\Middleware\EnsureAccountingModuleSelected;
use App\Models\AppModule;

// CONTROLLER SINIFLARI
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EmissionController;
use App\Http\Controllers\Api\ExcelController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\FirmController;
use App\Http\Controllers\Api\LicenseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\LogController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\CalendarHolidayController;
use App\Http\Controllers\Api\PersonalWorkPlanController;
use App\Http\Controllers\Api\OfferController;
use App\Http\Controllers\Api\TmgdController;
use App\Http\Controllers\Api\AccountingController;
use App\Http\Controllers\Api\EnvironmentInvoiceController;
use App\Http\Controllers\Api\EnvironmentPermitRoadmapController;

// GİRİŞ VE ÇIKIŞ ROTALARI
Route::get('/login', function () {
    return Inertia::render('auth/Login');
})->name('login')->middleware('guest');

Route::post('/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/api/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');
Route::post('/api/logout', [AuthController::class, 'logout'])->name('api.logout')->middleware('auth');

// SADECE GİRİŞ YAPANLARIN ERİŞEBİLECEĞİ SAYFALAR VE API İŞLEMLERİ
Route::middleware(['auth', 'session.current'])->group(function () {
    Route::get('/sifre-degistir', function () {
        return Inertia::render('auth/ChangePassword');
    })->name('password.change');
    Route::post('/api/sifre-degistir', [AuthController::class, 'changePassword'])->name('password.change.store');

    Route::middleware(['password.changed', 'admin'])->group(function () {
        Route::get('/yonetim/kullanicilar', [UserController::class, 'index'])->name('platform.users.index');
        Route::redirect('/kullanicilar', '/yonetim/kullanicilar')->name('users.index');
        Route::post('/api/users', [UserController::class, 'store']);
        Route::put('/api/users/{id}', [UserController::class, 'update']);
        Route::post('/api/users/{id}/consultant-handover', [UserController::class, 'handoverConsultant']);
    });

    Route::middleware(['password.changed'])->group(function () {
    
    // SAYFALAR (Inertia)
    Route::get('/moduller', function (Request $request) {
        $request->session()->forget('active_module');

        $query = AppModule::query()->orderBy('sort_order');
        if ($request->user()->role !== 'admin') {
            $query->whereIn('id', $request->user()->moduleAccesses()->select('module_id'));
        }

        return Inertia::render('ModulSecimi', [
            'modules' => $query->get()->map(fn (AppModule $module) => [
                'name' => $module->name,
                'description' => $module->description,
                'available' => $module->is_active && in_array($module->key, ['environment', 'waste', 'offers', 'tmgd', 'accounting'], true),
                'href' => $module->is_active ? match ($module->key) {
                    'environment' => '/moduller/cevre-takip',
                    'waste' => '/moduller/atik-takip',
                    'offers' => '/moduller/teklif-takip',
                    'tmgd' => '/moduller/tmgd-takip',
                    'accounting' => '/moduller/muhasebe',
                    default => null,
                } : null,
            ])->values(),
        ]);
    })->name('modules.index');
    Route::post('/moduller/cevre-takip', function (Request $request) {
        $request->session()->put('active_module', 'environment');

        return redirect()->route('dashboard');
    })->middleware('module.access:environment')->name('modules.select.environment');

    Route::post('/moduller/atik-takip', function (Request $request) {
        abort_unless(AppModule::where('key', 'waste')->where('is_active', true)->exists(), 404);
        $request->session()->put('active_module', 'waste');

        $moduleRole = $request->user()->moduleAccesses()
            ->whereHas('module', fn ($query) => $query->where('key', 'waste'))
            ->value('role');
        return redirect()->route($moduleRole === AppModule::ROLE_VIEWER ? 'waste.statistics' : 'waste.dashboard');
    })->middleware('module.access:waste')->name('modules.select.waste');

    Route::post('/moduller/teklif-takip', function (Request $request) {
        abort_unless(AppModule::where('key', 'offers')->where('is_active', true)->exists(), 404);
        $request->session()->put('active_module', 'offers');

        return redirect()->route('offers.index');
    })->middleware('module.access:offers')->name('modules.select.offers');

    Route::post('/moduller/tmgd-takip', function (Request $request) {
        abort_unless(AppModule::where('key', 'tmgd')->where('is_active', true)->exists(), 404);
        $request->session()->put('active_module', 'tmgd');
        return redirect()->route('tmgd.index');
    })->middleware('module.access:tmgd')->name('modules.select.tmgd');

    Route::post('/moduller/muhasebe', function (Request $request) {
        abort_unless(AppModule::where('key', 'accounting')->where('is_active', true)->exists(), 404);
        $selection = $request->validate([
            'section' => ['nullable', \Illuminate\Validation\Rule::in(['overview', 'companies', 'cdhs', 'ced_ptd', 'cys_csed_pir', 'kzcdhs', 'waste_transport', 'd_class_treatment', 'tmgd', 'project'])],
        ]);
        $request->session()->put('active_module', 'accounting');
        return redirect()->route('accounting.index', array_filter([
            'section' => $selection['section'] ?? 'overview',
        ], fn ($value) => $value !== null));
    })->middleware('module.access:accounting')->name('modules.select.accounting');

    Route::middleware([EnsureAccountingModuleSelected::class, 'module.access:accounting'])->group(function () {
        Route::get('/muhasebe', [AccountingController::class, 'index'])->name('accounting.index');
        Route::get('/muhasebe/fatura-listesi', [EnvironmentInvoiceController::class, 'index'])->name('accounting.environment-invoices.index');
        Route::post('/api/muhasebe/fatura-listesi', [EnvironmentInvoiceController::class, 'import'])->middleware('module.write:accounting')->name('accounting.environment-invoices.import');
        Route::post('/api/muhasebe/vadeler', [AccountingController::class, 'storeReceivable'])->middleware('module.write:accounting')->name('accounting.receivables.store');
        Route::post('/api/muhasebe/cariler', [AccountingController::class, 'storeAccountingCompany'])->middleware('module.write:accounting')->name('accounting.companies.store');
        Route::put('/api/muhasebe/cariler/{company}', [AccountingController::class, 'updateAccountingCompany'])->middleware('module.write:accounting')->name('accounting.companies.update');
        Route::post('/api/muhasebe/cariler/{company}/arsiv', [AccountingController::class, 'archiveAccountingCompany'])->middleware('module.write:accounting')->name('accounting.companies.archive');
        Route::post('/api/muhasebe/isler', [AccountingController::class, 'storeEngagement'])->middleware('module.write:accounting')->name('accounting.engagements.store');
        Route::put('/api/muhasebe/isler/{engagement}', [AccountingController::class, 'updateEngagement'])->middleware('module.write:accounting')->name('accounting.engagements.update');
        Route::post('/api/muhasebe/isler/{engagement}/arsiv', [AccountingController::class, 'archiveEngagement'])->middleware('module.write:accounting')->name('accounting.engagements.archive');
        Route::put('/api/muhasebe/taksitler/{installment}/fatura', [AccountingController::class, 'updateInstallmentInvoice'])->middleware('module.write:accounting')->name('accounting.installments.invoice');
        Route::post('/api/muhasebe/taksitler/{installment}/tahsilatlar', [AccountingController::class, 'storeInstallmentPayment'])->middleware('module.write:accounting')->name('accounting.installments.payments.store');
        Route::post('/api/muhasebe/cdhs/{firm}/tercihler', [AccountingController::class, 'saveCdhsSettings'])->middleware('module.write:accounting')->name('accounting.cdhs.settings');
        Route::post('/api/muhasebe/vadeler/{receivable}/tahsilatlar', [AccountingController::class, 'storePayment'])->whereNumber('receivable')->middleware('module.write:accounting')->name('accounting.payments.store');
        Route::post('/api/muhasebe/konu-degisikligi', [AccountingController::class, 'proposeTopics'])->middleware('module.write:accounting')->name('accounting.topics.propose');
    });

    Route::middleware([EnsureTmgdModuleSelected::class, 'module.access:tmgd'])->group(function () {
        Route::get('/tmgd-takip', [TmgdController::class, 'index'])->name('tmgd.index');
        Route::get('/tmgd-takip/takvim', [TmgdController::class, 'calendar'])->name('tmgd.calendar');
        Route::get('/tmgd-takip/rapor.pdf', [TmgdController::class, 'report'])->name('tmgd.report');
        Route::get('/tmgd-takip/gorsel-rapor', [TmgdController::class, 'visualReport'])->name('tmgd.visual-report');
        Route::post('/api/tmgd/tesisler', [TmgdController::class, 'storeFacility'])->middleware('module.write:tmgd');
        Route::put('/api/tmgd/tesisler/{facility}', [TmgdController::class, 'updateFacility'])->whereNumber('facility')->middleware('module.write:tmgd');
        Route::post('/api/tmgd/tesisler/{facility}/unvan-talebi', [TmgdController::class, 'requestFacilityNameChange'])->whereNumber('facility')->middleware('module.write:tmgd');
        Route::post('/api/tmgd/unvan-talepleri/{changeRequest}/{decision}', [TmgdController::class, 'decideFacilityNameChange'])
            ->whereNumber('changeRequest')->whereIn('decision', ['approve', 'reject'])->middleware('module.write:tmgd');
        Route::put('/api/tmgd/tesisler/{facility}/yetkili', [TmgdController::class, 'updateContact'])->whereNumber('facility')->middleware('module.write:tmgd');
        Route::put('/api/tmgd/tesisler/{facility}/calisma-donemi', [TmgdController::class, 'updateEngagement'])->whereNumber('facility')->middleware('module.write:tmgd');
        Route::post('/api/tmgd/danisman-devri', [TmgdController::class, 'handover'])->middleware('module.write:tmgd');
        Route::get('/tmgd-takip/tesis/{facility}', [TmgdController::class, 'show'])->whereNumber('facility')->name('tmgd.facility');
        Route::put('/api/tmgd/tesisler/{facility}/yukumlulukler', [TmgdController::class, 'saveObligations'])->whereNumber('facility')->middleware('module.write:tmgd');
        Route::post('/api/tmgd/tesisler/{facility}/ziyaretler', [TmgdController::class, 'storeVisit'])->whereNumber('facility')->middleware('module.write:tmgd');
        Route::put('/api/tmgd/ziyaretler/{visit}', [TmgdController::class, 'updateVisit'])->whereNumber('visit')->middleware('module.write:tmgd');
        Route::delete('/api/tmgd/ziyaretler/{visit}', [TmgdController::class, 'deleteVisit'])->whereNumber('visit')->middleware('module.write:tmgd');
        Route::patch('/api/tmgd/ziyaret-degisiklikleri/{changeRequest}', [TmgdController::class, 'reviewVisitChange'])->whereNumber('changeRequest')->middleware('module.write:tmgd');
        Route::post('/api/tmgd/tesisler/{facility}/egitimler', [TmgdController::class, 'storeTraining'])->whereNumber('facility')->middleware('module.write:tmgd');
        Route::patch('/api/tmgd/tesisler/{facility}/egitimler/{training}', [TmgdController::class, 'updateTraining'])->whereNumber('facility')->whereNumber('training')->middleware('module.write:tmgd');
        Route::delete('/api/tmgd/tesisler/{facility}/egitimler/{training}', [TmgdController::class, 'deleteTraining'])->whereNumber('facility')->whereNumber('training')->middleware('module.write:tmgd');
        Route::patch('/api/tmgd/ziyaretler/{visit}/onay', [TmgdController::class, 'confirmVisit'])->whereNumber('visit')->middleware('module.write:tmgd');
    });

    Route::middleware([EnsureOfferModuleSelected::class, 'module.access:offers'])->group(function () {
        Route::get('/teklif-takip', [OfferController::class, 'index'])->name('offers.index');
        Route::get('/teklif-takip/tanimlar', [OfferController::class, 'definitions'])->name('offers.definitions');
        Route::put('/api/teklif-takip/tanimlar', [OfferController::class, 'updateDefinitions'])->middleware('admin')->name('offers.definitions.update');
        Route::get('/teklif-takip/yeni', [OfferController::class, 'create'])->name('offers.create');
        Route::get('/teklif-takip/{offer}/duzenle', [OfferController::class, 'edit'])->whereNumber('offer')->name('offers.edit');
        Route::post('/api/teklifler', [OfferController::class, 'store'])->middleware('module.write:offers')->name('offers.store');
        Route::put('/api/teklifler/{offer}', [OfferController::class, 'update'])->whereNumber('offer')->middleware('module.write:offers')->name('offers.update');
        Route::post('/api/teklifler/{offer}/not', [OfferController::class, 'addNote'])->whereNumber('offer')->middleware('module.write:offers')->name('offers.note.add');
        Route::put('/api/teklifler/{offer}/not', [OfferController::class, 'editNote'])->whereNumber('offer')->middleware('module.write:offers')->name('offers.note.edit');
        Route::post('/api/teklifler/{offer}/silme-talebi', [OfferController::class, 'requestDeletion'])->whereNumber('offer')->name('offers.deletion-request');
        Route::post('/api/teklif-silme-talepleri/{id}/{decision}', [OfferController::class, 'decideDeletion'])->whereNumber('id')->middleware('admin')->name('offers.deletion-decision');
    });

    Route::middleware([EnsureWasteModuleSelected::class, 'module.access:waste', 'waste.statistics-only'])->group(function () {
        Route::get('/atik-takip/yedek', [\App\Http\Controllers\Api\WasteBackupController::class, 'download'])->middleware('admin')->name('waste.backup');
        Route::post('/atik-takip/ice-aktar/onizleme', [\App\Http\Controllers\Api\WasteImportController::class, 'preview'])->middleware('admin');
        Route::post('/atik-takip/ice-aktar/onay', [\App\Http\Controllers\Api\WasteImportController::class, 'commit'])->middleware('admin');
        Route::put('/atik-takip/tesis-karti', [\App\Http\Controllers\Api\WasteTransportController::class, 'saveFacilityCard'])->middleware('admin');
        Route::get('/atik-takip', function () {
            $today = now('Europe/Istanbul')->startOfDay();
            $weekStart = $today->copy()->startOfWeek(\Carbon\Carbon::MONDAY);
            $weekEnd = $weekStart->copy()->endOfWeek(\Carbon\Carbon::SUNDAY);
            $monthStart = $today->copy()->startOfMonth()->toDateString();
            $monthEnd = $today->copy()->endOfMonth()->toDateString();
            $week = DB::table('waste_imports')->whereDate('waste_date', '>=', $weekStart->toDateString())
                ->whereDate('waste_date', '<=', $weekEnd)
                ->where(fn ($query) => $query->whereNull('transport_status')->orWhere('transport_status', '!=', 'cancelled'));
            $weekRecords = (clone $week)->select(['waste_date', 'producer_name', 'processor_name', 'waste_code'])
                ->orderBy('waste_date')->get()
                ->groupBy(fn ($record) => substr((string) $record->waste_date, 0, 10))
                ->map(function ($records, $date) {
                    $companies = $records->pluck('producer_name')->merge($records->pluck('processor_name'))
                        ->filter()->map(fn ($name) => trim((string) $name))->filter()->unique()->values();
                    $producers = $records->filter(fn ($record) => filled($record->producer_name))
                        ->groupBy(fn ($record) => trim((string) $record->producer_name))
                        ->map(function ($producerRecords, $name) use ($date) {
                            return [
                                'name' => $name,
                                'transport_count' => $producerRecords->count(),
                                'waste_type_count' => $producerRecords->pluck('waste_code')->filter()->unique()->count(),
                                'url' => '/atik-takip/kayitlar?'.http_build_query(
                                    ['from' => $date, 'to' => $date, 'producer' => $name],
                                    '', '&', PHP_QUERY_RFC3986,
                                ),
                            ];
                        })->values();

                    return [
                        'waste_date' => $date,
                        'transport_count' => $records->count(),
                        'company_count' => $companies->count(),
                        'producer_count' => $producers->count(),
                        'waste_type_count' => $records->pluck('waste_code')->filter()->unique()->count(),
                        'producers' => $producers,
                    ];
                })->values();
            return Inertia::render('AtikTakipDashboard', [
                'weekCount' => (clone $week)->count(),
                'weekRecords' => $weekRecords,
                'weekUrl' => '/atik-takip/kayitlar?from='.$weekStart->toDateString().'&to='.$weekEnd->toDateString(),
                'todayUrl' => '/atik-takip/kayitlar?from='.$today->toDateString().'&to='.$today->toDateString(),
                'monthUrl' => '/atik-takip/kayitlar?from='.$monthStart.'&to='.$monthEnd,
            ]);
        })->name('waste.dashboard');
        Route::get('/atik-takip/kayitlar', [\App\Http\Controllers\Api\WasteTransportController::class, 'index'])->name('waste.records');
        Route::get('/atik-takip/kayitlar/excel', [\App\Http\Controllers\Api\WasteTransportController::class, 'exportExcel'])->name('waste.records.excel');
        Route::patch('/atik-takip/kayitlar/{id}/adr', [\App\Http\Controllers\Api\WasteTransportController::class, 'classifyAdr'])->whereNumber('id');
        Route::patch('/atik-takip/kayitlar/{id}/plaka', [\App\Http\Controllers\Api\WasteTransportController::class, 'updatePlate'])->whereNumber('id')->middleware('admin');
        Route::patch('/atik-takip/adr-yetki', [\App\Http\Controllers\Api\WasteTransportController::class, 'updateAdrAccess'])->middleware('admin');
        Route::post('/atik-takip/kayitlar', [\App\Http\Controllers\Api\WasteTransportController::class, 'save'])->middleware('module.write:waste');
        Route::put('/atik-takip/kayitlar/{id}', [\App\Http\Controllers\Api\WasteTransportController::class, 'save'])->whereNumber('id')->middleware('module.write:waste');
        Route::patch('/atik-takip/kayitlar/{id}/gerceklesmedi', [\App\Http\Controllers\Api\WasteTransportController::class, 'cancel'])->whereNumber('id')->middleware('admin');
        Route::get('/atik-takip/ureticiler', [\App\Http\Controllers\Api\WasteTransportController::class, 'index'])->defaults('facilityView', 'producer')->name('waste.producers');
        Route::get('/atik-takip/isleme-tesisleri', [\App\Http\Controllers\Api\WasteTransportController::class, 'index'])->defaults('facilityView', 'processor')->name('waste.processors');
        Route::get('/atik-takip/istatistikler', [\App\Http\Controllers\Api\WasteTransportController::class, 'index'])->middleware('waste.statistics-access')->defaults('statisticsView', true)->name('waste.statistics');
    });

    Route::middleware([EnsureEnvironmentModuleSelected::class, 'module.access:environment'])->group(function () {
    Route::get('/calisma-planim', [PersonalWorkPlanController::class, 'index'])->name('work-plans.index');
    Route::get('/api/calisma-planim', [PersonalWorkPlanController::class, 'list']);
    Route::post('/api/calisma-planim', [PersonalWorkPlanController::class, 'store']);
    Route::put('/api/calisma-planim/{plan}', [PersonalWorkPlanController::class, 'update'])->whereNumber('plan');
    Route::delete('/api/calisma-planim/{plan}', [PersonalWorkPlanController::class, 'destroy'])->whereNumber('plan');
    Route::get('/duyurular', [\App\Http\Controllers\Api\AnnouncementController::class, 'index']);
    Route::post('/duyurular/{announcement}/okudum', [\App\Http\Controllers\Api\AnnouncementController::class, 'acknowledge'])
        ->where('announcement', '[a-z0-9-]{1,100}');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/tesisler', [FirmController::class, 'index'])->name('firms.index');
    Route::get('/firma/{id}', [FirmController::class, 'show'])->name('firms.show');
    Route::get('/fatura-bilgileri', [EnvironmentInvoiceController::class, 'index'])->name('invoices.environment.index');
    Route::get('/izin-lisans', [LicenseController::class, 'index'])->name('licenses.index');
    Route::get('/izin-yol-haritasi', [EnvironmentPermitRoadmapController::class, 'index'])->name('permit-roadmap.index');
    Route::get('/izin-yol-haritasi/{process}/rapor.pdf', [EnvironmentPermitRoadmapController::class, 'report'])->whereNumber('process')->name('permit-roadmap.report');
    Route::get('/izin-yol-haritasi/{process}', [EnvironmentPermitRoadmapController::class, 'show'])->whereNumber('process')->name('permit-roadmap.show');
    Route::post('/api/izin-yol-haritasi', [EnvironmentPermitRoadmapController::class, 'store'])->middleware('module.write:environment')->name('permit-roadmap.store');
    Route::put('/api/izin-yol-haritasi/{process}', [EnvironmentPermitRoadmapController::class, 'update'])->whereNumber('process')->middleware('module.write:environment')->name('permit-roadmap.update');
    Route::put('/api/izin-yol-haritasi/adimlar/{step}', [EnvironmentPermitRoadmapController::class, 'updateStep'])->whereNumber('step')->middleware('module.write:environment')->name('permit-roadmap.steps.update');
    Route::post('/api/izin-yol-haritasi/adimlar/{step}/belge', [EnvironmentPermitRoadmapController::class, 'upload'])->whereNumber('step')->middleware('module.write:environment')->name('permit-roadmap.documents.upload');
    Route::get('/izin-yol-haritasi/belge/{document}', [EnvironmentPermitRoadmapController::class, 'download'])->whereNumber('document')->name('permit-roadmap.documents.download');
    Route::get('/emisyon', [EmissionController::class, 'index'])->name('emissions.index');
    Route::get('/ziyaret-takvimi', [VisitController::class, 'index'])->name('visits.index'); 
    
    // EXCEL, RAPOR VE LOG SAYFALARI
    Route::get('/excel-aktar', [ExcelController::class, 'index'])->name('excel.index'); 
    Route::get('/raporlar', [ReportController::class, 'index'])->name('reports.index'); 
    Route::redirect('/rapor-indir', '/raporlar');
    Route::get('/islem-gecmisi', [LogController::class, 'index'])->name('logs.index');

    // SADECE ADMIN YETKİSİ GEREKTİREN SAYFALAR VE İŞLEMLER
    Route::middleware(['admin'])->group(function () { // BURASI 'admin' OLARAK DEĞİŞTİRİLDİ
        Route::get('/ayarlar', [SettingsController::class, 'index'])->name('settings.index');
        Route::get('/danisman-takibi', [UserController::class, 'consultantOverview'])->name('consultants.overview');
        Route::get('/yedekler', [BackupController::class, 'index'])->name('backups.index');
        Route::get('/takvim-ayarlari', [CalendarHolidayController::class, 'index'])->name('calendar.settings.index');
        
        Route::post('/api/settings', [SettingsController::class, 'update']);
        Route::delete('/api/settings/obligation/{key}', [SettingsController::class, 'destroyObligation']);
        Route::post('/api/backups/run', [BackupController::class, 'run']);
        Route::get('/api/backups/download/{filename}', [BackupController::class, 'download']);
        Route::delete('/api/backups/{filename}', [BackupController::class, 'destroy']);
        Route::get('/api/calendar-holidays', [CalendarHolidayController::class, 'list']);
        Route::post('/api/calendar-holidays', [CalendarHolidayController::class, 'store']);
        Route::delete('/api/calendar-holidays/{calendarHoliday}', [CalendarHolidayController::class, 'destroy']);
        Route::post('/api/excel/upload-template', [ExcelController::class, 'uploadTemplate']);
    });

    // DİĞER API İŞLEMLERİ
    Route::get('/api/visits/form-data', [VisitController::class, 'getFormData']);
    Route::get('/api/visits', [VisitController::class, 'getEvents']);
    Route::post('/api/visits', [VisitController::class, 'store'])->middleware('module.write:environment');
    Route::post('/api/visits/{id}/completion', [VisitController::class, 'setCompletion'])
        ->whereNumber('id')->middleware('module.write:environment');
    Route::post('/api/visits/{id}/ministry-transfer', [VisitController::class, 'setMinistryTransfer'])
        ->whereNumber('id')->middleware(['admin', 'module.write:environment']);
    Route::delete('/api/visits/{id}', [VisitController::class, 'destroy'])->middleware('module.write:environment');
    Route::post('/api/visits/approvals/{id}/{decision}', [VisitController::class, 'decideApproval'])
        ->whereNumber('id')->whereIn('decision', ['approve', 'reject'])->middleware('admin');
    Route::post('/api/visits/approvals/{id}/notice-read', [VisitController::class, 'acknowledgeApprovalNotice'])
        ->whereNumber('id');
    
    Route::get('/visit-data', [VisitController::class, 'getFormData']);
    Route::get('/visit-events', [VisitController::class, 'getEvents']);
    Route::post('/visit-events', [VisitController::class, 'store'])->middleware('module.write:environment');
    Route::delete('/visit-events/{id}', [VisitController::class, 'destroy'])->middleware('module.write:environment');

    Route::post('/api/firms', [FirmController::class, 'store'])->middleware('module.write:environment');
        Route::put('/api/firms/{id}', [FirmController::class, 'update'])->middleware('module.write:environment');
        Route::post('/api/firms/{id}/name-change-request', [FirmController::class, 'requestNameChange'])->middleware('module.write:environment');
        Route::post('/api/firm-name-change-requests/{nameChangeRequest}/{decision}', [FirmController::class, 'decideNameChange'])
            ->whereNumber('nameChangeRequest')->whereIn('decision', ['approve', 'reject'])->middleware('admin');
        Route::put('/api/firms/{id}/engagement', [FirmController::class, 'updateEngagement'])->middleware('module.write:environment');
        Route::put('/api/firms/{id}/wastewater-verification', [FirmController::class, 'updateWastewaterVerification'])->middleware('module.write:environment');
    Route::delete('/api/firms/{id}', [FirmController::class, 'destroy'])->middleware('module.write:environment');
    Route::post('/api/firms/{id}/archive', [FirmController::class, 'archive'])->middleware('module.write:environment');
    Route::get('/api/firms/{id}/logs', [FirmController::class, 'getLogs']);
    Route::post('/api/excel/preview', [ExcelController::class, 'preview']);
    Route::post('/api/excel/import', [ExcelController::class, 'import'])->middleware('module.write:environment');

    Route::get('/api/export-excel', [ExportController::class, 'exportExcel']);
    Route::get('/api/export-pdf', [ReportController::class, 'exportPdf']);
    });
    });
});
