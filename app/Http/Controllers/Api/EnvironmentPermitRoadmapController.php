<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppModule;
use App\Models\EnvironmentPermitDocument;
use App\Models\EnvironmentPermitEvent;
use App\Models\EnvironmentPermitProcess;
use App\Models\EnvironmentPermitStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;

class EnvironmentPermitRoadmapController extends Controller
{
    private const PROCESS_TYPES = [
        'initial' => 'İlk başvuru',
        'renewal' => 'Belge yenileme',
        'change' => 'Faaliyet / proses değişikliği',
        'title_update' => 'Unvan / vergi numarası güncellemesi',
    ];

    private const STEP_STATUSES = [
        'not_started' => 'Başlanmadı', 'preparing' => 'Hazırlanıyor', 'submitted' => 'Başvuru yapıldı',
        'under_review' => 'Kurum değerlendirmesinde', 'deficiency' => 'Eksiklik bildirildi', 'completed' => 'Tamamlandı',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $processes = $this->visibleProcesses($user)->with(['assignee:id,name', 'startedBy:id,name', 'steps'])
            ->when($request->query('q'), function ($query, $term) {
                $query->where('facility_name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($term)).'%');
            })
            ->latest('updated_at')->limit(250)->get();

        $coordinator = $this->isCoordinator($user);
        return Inertia::render('IzinYolHaritasi', [
            'processes' => $processes->map(fn (EnvironmentPermitProcess $process) => $this->serializeProcess($process))->values(),
            'selectedProcess' => null,
            'processTypes' => self::PROCESS_TYPES,
            'stepStatuses' => self::STEP_STATUSES,
            'canManageAll' => $user->role === 'admin' || $coordinator,
            'consultants' => ($user->role === 'admin' || $coordinator)
                ? User::activeModuleConsultants('environment', [AppModule::ROLE_ADVISOR, 'coordinator'])->orderBy('name')->get(['id', 'name'])
                : [],
        ]);
    }

    public function show(Request $request, EnvironmentPermitProcess $process)
    {
        $this->authorizeProcess($request, $process);
        $user = $request->user();
        $coordinator = $this->isCoordinator($user);
        return Inertia::render('IzinYolHaritasi', [
            'processes' => [], 'selectedProcess' => $this->serializeProcess($process->load(['assignee:id,name', 'startedBy:id,name', 'steps.assignee:id,name', 'steps.documents.uploader:id,name', 'events.user:id,name'])),
            'processTypes' => self::PROCESS_TYPES, 'stepStatuses' => self::STEP_STATUSES,
            'canManageAll' => $user->role === 'admin' || $coordinator,
            'consultants' => ($user->role === 'admin' || $coordinator)
                ? User::activeModuleConsultants('environment', [AppModule::ROLE_ADVISOR, 'coordinator'])->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function report(Request $request, EnvironmentPermitProcess $process)
    {
        $this->authorizeProcess($request, $process);
        $process->load(['assignee:id,name', 'startedBy:id,name', 'steps.assignee:id,name', 'events.user:id,name']);
        $payload = $this->serializeProcess($process);
        $payload['process_type_label'] = self::PROCESS_TYPES[$process->process_type] ?? $process->title;
        $payload['status_label'] = self::STEP_STATUSES[$process->status] ?? 'Başlanmadı';
        return Pdf::loadView('reports.environment-permit-roadmap', ['process' => $payload, 'generatedAt' => now('Europe/Istanbul')->format('d.m.Y H:i')])
            ->setPaper('a4')
            ->download('izin-yol-haritasi-'.$process->id.'.pdf');
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'facility_name' => ['required', 'string', 'max:220'], 'facility_address' => ['nullable', 'string', 'max:1000'],
            'contact_name' => ['nullable', 'string', 'max:160'], 'contact_phone' => ['nullable', 'string', 'max:40'], 'contact_email' => ['nullable', 'email', 'max:190'],
            'process_type' => ['required', Rule::in(array_keys(self::PROCESS_TYPES))],
            'scope' => ['required', Rule::in(['ek1', 'ek2', 'outside', 'undetermined'])], 'scope_item' => ['nullable', 'string', 'max:120'],
            'has_current_document' => ['required', 'boolean'], 'has_suitability_letter' => ['required', 'boolean'],
            'process_change_requires_gfb' => ['nullable', 'boolean'], 'permit_expires_at' => ['nullable', 'date_format:Y-m-d'],
            'gfb_issued_at' => ['nullable', 'date_format:Y-m-d'], 'suitability_issued_at' => ['nullable', 'date_format:Y-m-d'],
            'change_occurred_at' => ['nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        if ($request->user()->role !== 'admin' && !$this->isCoordinator($request->user())) unset($validated['assignee_id']);
        if ($validated['process_type'] === 'initial' && $validated['has_current_document']) {
            return back()->withErrors(['has_current_document' => 'Mevcut izin/lisans belgesi varsa ilk başvuru yerine yenileme, değişiklik veya unvan güncelleme sürecini seçin.']);
        }

        $canManageAll = $user->role === 'admin' || $this->isCoordinator($user);
        if (!$canManageAll) $validated['assignee_id'] = $user->id;
        elseif (empty($validated['assignee_id'])) $validated['assignee_id'] = $user->id;
        if ($validated['assignee_id'] && !User::activeModuleConsultants('environment', [AppModule::ROLE_ADVISOR, 'coordinator'])->whereKey($validated['assignee_id'])->exists() && (int) $validated['assignee_id'] !== (int) $user->id) {
            return back()->withErrors(['assignee_id' => 'Sorumlu kişi Çevre Takip danışmanı olarak yetkili değil.']);
        }

        $process = EnvironmentPermitProcess::create([
            'started_by' => $user->id, 'assignee_id' => $validated['assignee_id'],
            'facility_name' => trim($validated['facility_name']), 'facility_address' => $validated['facility_address'] ?? null,
            'contact_name' => $validated['contact_name'] ?? null, 'contact_phone' => $validated['contact_phone'] ?? null, 'contact_email' => $validated['contact_email'] ?? null,
            'process_type' => $validated['process_type'], 'title' => self::PROCESS_TYPES[$validated['process_type']],
            'status' => 'not_started', 'answers' => [
                'scope' => $validated['scope'], 'scope_item' => $validated['scope_item'] ?? null,
                'has_current_document' => (bool) $validated['has_current_document'], 'has_suitability_letter' => (bool) $validated['has_suitability_letter'],
                'process_change_requires_gfb' => $validated['process_change_requires_gfb'] ?? null,
            ],
            'permit_expires_at' => $validated['permit_expires_at'] ?? null, 'gfb_issued_at' => $validated['gfb_issued_at'] ?? null,
            'suitability_issued_at' => $validated['suitability_issued_at'] ?? null,
            'change_occurred_at' => $validated['change_occurred_at'] ?? null,
        ]);

        $this->seedSteps($process);
        $this->syncDueDates($process);
        $this->event($process, $user, 'created', 'Yol haritası süreci oluşturuldu.');
        return redirect()->route('permit-roadmap.show', $process)->with('success', 'Yol haritası oluşturuldu.');
    }

    public function update(Request $request, EnvironmentPermitProcess $process)
    {
        $this->authorizeProcess($request, $process, true);
        $validated = $request->validate([
            'facility_name' => ['sometimes', 'required', 'string', 'max:220'], 'facility_address' => ['nullable', 'string', 'max:1000'],
            'contact_name' => ['nullable', 'string', 'max:160'], 'contact_phone' => ['nullable', 'string', 'max:40'], 'contact_email' => ['nullable', 'email', 'max:190'],
            'scope' => ['sometimes', Rule::in(['ek1', 'ek2', 'outside', 'undetermined'])], 'scope_item' => ['nullable', 'string', 'max:120'],
            'has_current_document' => ['sometimes', 'boolean'], 'has_suitability_letter' => ['sometimes', 'boolean'],
            'process_change_requires_gfb' => ['nullable', 'boolean'], 'permit_expires_at' => ['nullable', 'date_format:Y-m-d'],
            'gfb_issued_at' => ['nullable', 'date_format:Y-m-d'], 'suitability_issued_at' => ['nullable', 'date_format:Y-m-d'],
            'change_occurred_at' => ['nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        if ($request->user()->role !== 'admin' && !$this->isCoordinator($request->user())) unset($validated['assignee_id']);
        $answers = $process->answers ?? [];
        $flowChanged = collect(['scope', 'has_suitability_letter', 'process_change_requires_gfb', 'has_current_document'])
            ->contains(fn ($key) => array_key_exists($key, $validated) && ($answers[$key] ?? null) !== $validated[$key]);
        if ($flowChanged && $process->steps()->where(fn ($query) => $query->where('status', '!=', 'not_started')->orWhereNotNull('note')->orWhereHas('documents'))->exists()) {
            return response()->json(['message' => 'Karar değişikliği, adımlarda kayıt oluştuktan sonra geriye dönük akışı değiştiremez. Bu durumda yeni süreç açın; henüz işlem görmemiş adımlarda akışı güncelleyebilirsiniz.'], 422);
        }
        foreach (['scope' => 'scope', 'scope_item' => 'scope_item', 'has_current_document' => 'has_current_document', 'has_suitability_letter' => 'has_suitability_letter', 'process_change_requires_gfb' => 'process_change_requires_gfb'] as $input => $key) {
            if (array_key_exists($input, $validated)) { $answers[$key] = $validated[$input]; unset($validated[$input]); }
        }
        if (!empty($validated['assignee_id']) && !User::activeModuleConsultants('environment', [AppModule::ROLE_ADVISOR, 'coordinator'])->whereKey($validated['assignee_id'])->exists()) {
            return response()->json(['message' => 'Sorumlu kişi Çevre Takip danışmanı olarak yetkili değil.'], 422);
        }
        $oldAssigneeId = $process->assignee_id;
        $oldDates = [$process->permit_expires_at?->format('Y-m-d'), $process->gfb_issued_at?->format('Y-m-d'), $process->suitability_issued_at?->format('Y-m-d'), $process->change_occurred_at?->format('Y-m-d')];
        $process->fill($validated);
        $process->answers = $answers;
        $process->save();
        if ($oldAssigneeId !== $process->assignee_id) {
            $process->steps()->where('assignee_id', $oldAssigneeId)->update(['assignee_id' => $process->assignee_id]);
        }
        $newDates = [$process->permit_expires_at?->format('Y-m-d'), $process->gfb_issued_at?->format('Y-m-d'), $process->suitability_issued_at?->format('Y-m-d'), $process->change_occurred_at?->format('Y-m-d')];
        if ($flowChanged) {
            $process->steps()->delete();
            $this->seedSteps($process);
        }
        if ($oldDates !== $newDates || $flowChanged) $this->syncDueDates($process);
        $this->event($process, $request->user(), 'details_updated', 'Süreç bilgileri güncellendi.');
        return response()->json(['process' => $this->serializeProcess($process->fresh()->load(['assignee:id,name', 'startedBy:id,name', 'steps.assignee:id,name', 'steps.documents', 'events.user:id,name']))]);
    }

    public function updateStep(Request $request, EnvironmentPermitStep $step)
    {
        $process = $step->process;
        $this->authorizeProcess($request, $process, true);
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(self::STEP_STATUSES))], 'due_at' => ['nullable', 'date_format:Y-m-d'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'], 'note' => ['nullable', 'string', 'max:5000'],
        ]);
        if ($request->user()->role !== 'admin' && !$this->isCoordinator($request->user())) unset($validated['assignee_id']);
        if (!empty($validated['assignee_id']) && !User::activeModuleConsultants('environment', [AppModule::ROLE_ADVISOR, 'coordinator'])->whereKey($validated['assignee_id'])->exists()) {
            return response()->json(['message' => 'Sorumlu kişi Çevre Takip danışmanı olarak yetkili değil.'], 422);
        }
        $before = $step->only(['status', 'due_at', 'assignee_id', 'note']);
        $step->fill($validated);
        $step->completed_at = $validated['status'] === 'completed' ? ($step->completed_at ?? today()) : null;
        $step->save();
        $process->status = $this->processStatus($process);
        $process->save();
        $this->event($process, $request->user(), 'step_updated', "“{$step->title}” adımı güncellendi.", ['before' => $before, 'after' => $step->only(['status', 'due_at', 'assignee_id', 'note'])]);
        $freshProcess = $process->fresh()->load(['events.user:id,name']);
        return response()->json([
            'step' => $this->serializeStep($step->fresh()->load(['assignee:id,name', 'documents'])),
            'process_status' => $freshProcess->status,
            'events' => $freshProcess->events->map(fn ($event) => ['id' => $event->id, 'type' => $event->event_type, 'description' => $event->description, 'user' => $event->user?->name, 'created_at' => $event->created_at?->format('Y-m-d H:i')])->values(),
        ]);
    }

    public function upload(Request $request, EnvironmentPermitStep $step)
    {
        $this->authorizeProcess($request, $step->process, true);
        $validated = $request->validate(['document' => ['required', 'file', 'max:25600', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png']]);
        $file = $validated['document'];
        $path = $file->store("permit-roadmap/{$step->process_id}", 'local');
        $document = $step->documents()->create(['uploaded_by' => $request->user()->id, 'original_name' => $file->getClientOriginalName(), 'storage_path' => $path, 'mime_type' => $file->getMimeType(), 'size_bytes' => $file->getSize()]);
        $this->event($step->process, $request->user(), 'document_uploaded', "“{$step->title}” adımına {$document->original_name} belgesi yüklendi.");
        return response()->json(['document' => $this->serializeDocument($document->load('uploader:id,name'))], 201);
    }

    public function download(Request $request, EnvironmentPermitDocument $document)
    {
        $this->authorizeProcess($request, $document->step->process);
        abort_unless(Storage::disk('local')->exists($document->storage_path), 404);
        return Storage::disk('local')->download($document->storage_path, $document->original_name);
    }

    private function seedSteps(EnvironmentPermitProcess $process): void
    {
        $answers = $process->answers ?? [];
        $rows = [['scope_check', 'Kapsam ve izin konularını doğrula', 'Ek-1 / Ek-2 maddesi, faaliyet ve gerekli izin/lisans konularını kontrol edip kaydedin.', null]];
        if (($answers['scope'] ?? '') === 'outside') {
            $rows[] = ['outside_scope_opinion', 'Kapsam dışı görüşünü kaydet', 'Gerekli kapsam dışı görüş yazısını veya değerlendirme notunu ekleyin.', null];
        } else {
            if (empty($answers['has_suitability_letter'])) $rows[] = ['suitability_application', 'İl Müdürlüğü Uygunluk Yazısı başvurusu', 'Fiziki şartları, proses, kapasite, konuları ve Sıfır Atık belgesi/muafiyetini kontrol ederek e-izin başvurusunu yapın.', null];
            else $rows[] = ['suitability_verify', 'İl Müdürlüğü Uygunluk Yazısını doğrula', 'Düzenlenme tarihi, geçerlilik süresi, faaliyet kapsamı ve şartlarını kaydedin. VTR ayrı bir kayıttır.', null];
            if ($process->suitability_issued_at) $rows[] = ['suitability_validity', 'Uygunluk yazısı geçerlilik süresini izle', 'Uygunluk yazısı düzenlenme tarihinden itibaren bir yıl geçerlidir; ilgili başvuru türü için geçerliliğini doğrulayın.', CarbonImmutable::parse($process->suitability_issued_at)->addYear()->toDateString()];

            if ($process->process_type === 'title_update') {
                $rows[] = ['title_change', 'Unvan / vergi numarası değişikliğini bildir', 'Ticaret sicilindeki değişiklik tarihinden itibaren 90 takvim günlük başvuru süresini takip edin.', $process->change_occurred_at ? CarbonImmutable::parse($process->change_occurred_at)->addDays(90)->toDateString() : null];
            } elseif ($process->process_type === 'renewal') {
                $rows[] = ['renewal_documents', 'Yenileme dosyasını hazırla', 'Ek-3C belgeleri, iş akım şeması/proses özeti, kapasite raporu, ÇED kararı, gerekli ölçümler ve konuya bağlı TUR/VTR kontrolü.', null];
                $rows[] = ['renewal_application', 'Yenileme başvurusunu yap', 'Belge bitişinden en az 180 takvim günü önce başvurun. İl uygunluk başvurusu bu tarihten en az iki ay önce olmalıdır.', null];
                $rows[] = ['renewal_review', 'Kurum değerlendirmesini takip et', 'Eksiklik bildirimlerini ve tamamlanma tarihlerini kaydedin.', null];
                $rows[] = ['renewal_document', 'Yeni izin / lisans belgesini kaydet', 'Yeni belgenin düzenlenme ve bitiş tarihlerini kaydedin.', null];
            } elseif ($process->process_type === 'change') {
                $rows[] = ['change_assessment', 'Değişikliğin niteliğini değerlendir', 'Yer, faaliyet, yakıt/yakma sistemi, kapasite ve proses değişikliğini; GFB gerekip gerekmediğini belirleyin.', null];
                if (!empty($answers['process_change_requires_gfb'])) $this->appendInitialSteps($rows);
                else {
                    $rows[] = ['change_documents', 'Değişiklik yenileme belgelerini hazırla', 'Değişikliğe bağlı yenileme için gerekli uygunluk yazısı ve Ek-3C belgelerini tamamlayın.', null];
                    $rows[] = ['change_application', 'Değişiklik başvurusunu yap', 'Değişikliği takiben 90 takvim günü içinde başvuruyu başlatın.', null];
                }
            } else {
                $this->appendInitialSteps($rows);
            }

            if ($process->gfb_issued_at && ($process->process_type === 'initial' || ($process->process_type === 'change' && !empty($answers['process_change_requires_gfb'])))) {
                $gfb = CarbonImmutable::parse($process->gfb_issued_at);
                $rows[] = ['gfb_final_application_deadline', 'GFB sonrası nihai izin/lisans başvurusu', 'GFB tarihinden itibaren 180 günlük süreyi izleyin.', $gfb->addDays(180)->toDateString()];
                $rows[] = ['gfb_document_deadline', 'GFB geçerlilik süresi içinde belgeyi tamamla', 'GFB tarihinden itibaren bir yıl içinde nihai izin/lisans belgesinin alınmasını takip edin.', $gfb->addYear()->toDateString()];
            }
        }
        foreach ($rows as $index => [$key, $title, $description, $due]) {
            $process->steps()->firstOrCreate(['step_key' => $key], ['title' => $title, 'description' => $description, 'due_at' => $due, 'assignee_id' => $process->assignee_id, 'sort_order' => $index + 1]);
        }
    }

    private function appendInitialSteps(array &$rows): void
    {
        $rows[] = ['gfb_documents', 'GFB başvuru belgelerini tamamla', 'Ek-3A / Ek-3B belgeleri, izin konuları, gerekli ölçümler ve raporları tamamlayın.', null];
        $rows[] = ['gfb_application', 'GFB başvurusunu yap', 'e-izin üzerinden başvuruyu gönderin; eksiklik varsa tarihi ve yanıtı kaydedin.', null];
        $rows[] = ['gfb_review', 'GFB değerlendirmesini takip et', 'Kurum bildirimleri ve eksiklikleri işlem geçmişine ekleyin.', null];
        $rows[] = ['measurements', 'Ölçüm ve teknik raporları tamamla', 'Hava emisyonu, atıksu, gürültü ve lisans konularına göre gereken ölçüm/analiz, VTR ve TUR adımlarını kaydedin.', null];
        $rows[] = ['final_application', 'Nihai izin/lisans başvurusunu yap', 'GFB sonrası son tarihi dikkate alarak başvuruyu gönderin.', null];
        $rows[] = ['final_document', 'İzin / lisans belgesini kaydet', 'Düzenlenme ve bitiş tarihlerini girip belgeyi ekleyin.', null];
    }

    private function syncDueDates(EnvironmentPermitProcess $process): void
    {
        $answers = $process->answers ?? [];
        $scope = $answers['scope'] ?? 'undetermined';
        $gfbFlow = $process->process_type === 'initial' || ($process->process_type === 'change' && !empty($answers['process_change_requires_gfb']));
        if ($process->gfb_issued_at && $scope !== 'outside' && $gfbFlow) {
            $gfb = CarbonImmutable::parse($process->gfb_issued_at);
            foreach ([['gfb_final_application_deadline', 'GFB sonrası nihai izin/lisans başvurusu', 'GFB tarihinden itibaren 180 günlük süreyi izleyin.', $gfb->addDays(180)], ['gfb_document_deadline', 'GFB geçerlilik süresi içinde belgeyi tamamla', 'GFB tarihinden itibaren bir yıl içinde nihai izin/lisans belgesinin alınmasını takip edin.', $gfb->addYear()]] as $row) {
                [$key, $title, $description, $due] = $row;
                $process->steps()->updateOrCreate(['step_key' => $key], ['title' => $title, 'description' => $description, 'due_at' => $due->toDateString(), 'assignee_id' => $process->assignee_id, 'sort_order' => 90]);
            }
        } else {
            $process->steps()->whereIn('step_key', ['gfb_final_application_deadline', 'gfb_document_deadline'])->update(['due_at' => null]);
        }
        if ($process->process_type === 'renewal') {
            $renewal = $process->steps()->where('step_key', 'renewal_application')->first();
            $suitability = $process->steps()->where('step_key', 'suitability_application')->first();
            $expiry = $process->permit_expires_at ? CarbonImmutable::parse($process->permit_expires_at) : null;
            if ($renewal) { $renewal->due_at = $expiry?->subDays(180)->toDateString(); $renewal->save(); }
            if ($suitability) { $suitability->due_at = $expiry?->subDays(180)->subMonthsNoOverflow(2)->toDateString(); $suitability->save(); }
        }
        if ($process->change_occurred_at && in_array($process->process_type, ['change', 'title_update'], true)) {
            $key = $process->process_type === 'title_update' ? 'title_change' : 'change_application';
            $changeStep = $process->steps()->where('step_key', $key)->first();
            if ($changeStep) { $changeStep->due_at = CarbonImmutable::parse($process->change_occurred_at)->addDays(90)->toDateString(); $changeStep->save(); }
        } elseif (in_array($process->process_type, ['change', 'title_update'], true)) {
            $key = $process->process_type === 'title_update' ? 'title_change' : 'change_application';
            $process->steps()->where('step_key', $key)->update(['due_at' => null]);
        }
        if ($process->suitability_issued_at && $scope !== 'outside') {
            $process->steps()->updateOrCreate(['step_key' => 'suitability_validity'], ['title' => 'Uygunluk yazısı geçerlilik süresini izle', 'description' => 'Uygunluk yazısı düzenlenme tarihinden itibaren bir yıl geçerlidir; ilgili başvuru türü için geçerliliğini doğrulayın.', 'due_at' => CarbonImmutable::parse($process->suitability_issued_at)->addYear()->toDateString(), 'assignee_id' => $process->assignee_id, 'sort_order' => 3]);
        } else {
            $process->steps()->where('step_key', 'suitability_validity')->update(['due_at' => null]);
        }
        $process->status = $this->processStatus($process);
        $process->save();
    }

    private function processStatus(EnvironmentPermitProcess $process): string
    {
        $steps = $process->steps()->get();
        if ($steps->isNotEmpty() && $steps->every(fn ($step) => $step->status === 'completed')) return 'completed';
        foreach (['deficiency', 'under_review', 'submitted', 'preparing'] as $status) if ($steps->contains('status', $status)) return $status;
        return 'not_started';
    }

    private function visibleProcesses(User $user)
    {
        $query = EnvironmentPermitProcess::query();
        if ($user->role === 'admin' || $this->isCoordinator($user)) return $query;
        return $query->where(fn ($q) => $q->where('assignee_id', $user->id)->orWhere('started_by', $user->id));
    }

    private function authorizeProcess(Request $request, EnvironmentPermitProcess $process, bool $write = false): void
    {
        $user = $request->user();
        abort_unless($this->visibleProcesses($user)->whereKey($process->id)->exists(), 404);
        if ($write && $user->role !== 'admin' && !$this->isCoordinator($user)) abort_unless((int) $process->assignee_id === (int) $user->id || (int) $process->started_by === (int) $user->id, 403);
    }

    private function isCoordinator(User $user): bool
    {
        return $user->moduleAccesses()->whereHas('module', fn ($q) => $q->where('key', 'environment'))->where('role', 'coordinator')->exists();
    }

    private function event(EnvironmentPermitProcess $process, User $user, string $type, string $description, ?array $changes = null): void
    {
        $process->events()->create(['user_id' => $user->id, 'event_type' => $type, 'description' => $description, 'changes' => $changes]);
    }

    private function serializeProcess(EnvironmentPermitProcess $process): array
    {
        return [
            'id' => $process->id, 'facility_name' => $process->facility_name, 'facility_address' => $process->facility_address,
            'contact_name' => $process->contact_name, 'contact_phone' => $process->contact_phone, 'contact_email' => $process->contact_email,
            'process_type' => $process->process_type, 'title' => $process->title, 'status' => $process->status, 'answers' => $process->answers ?? [],
            'permit_expires_at' => $process->permit_expires_at?->format('Y-m-d'), 'gfb_issued_at' => $process->gfb_issued_at?->format('Y-m-d'),
            'suitability_issued_at' => $process->suitability_issued_at?->format('Y-m-d'), 'assignee_id' => $process->assignee_id,
            'change_occurred_at' => $process->change_occurred_at?->format('Y-m-d'),
            'assignee' => $process->assignee?->name, 'started_by' => $process->startedBy?->name,
            'steps' => $process->relationLoaded('steps') ? $process->steps->map(fn ($step) => $this->serializeStep($step))->values()->all() : [],
            'events' => $process->relationLoaded('events') ? $process->events->map(fn ($event) => ['id' => $event->id, 'type' => $event->event_type, 'description' => $event->description, 'user' => $event->user?->name, 'created_at' => $event->created_at?->format('Y-m-d H:i')])->values()->all() : [],
            'created_at' => $process->created_at?->format('Y-m-d H:i'), 'updated_at' => $process->updated_at?->format('Y-m-d H:i'),
        ];
    }

    private function serializeStep(EnvironmentPermitStep $step): array
    {
        return ['id' => $step->id, 'key' => $step->step_key, 'title' => $step->title, 'description' => $step->description, 'status' => $step->status,
            'due_at' => $step->due_at?->format('Y-m-d'), 'assignee_id' => $step->assignee_id, 'assignee' => $step->assignee?->name,
            'completed_at' => $step->completed_at?->format('Y-m-d'), 'note' => $step->note,
            'documents' => $step->relationLoaded('documents') ? $step->documents->map(fn ($document) => $this->serializeDocument($document))->values()->all() : []];
    }

    private function serializeDocument(EnvironmentPermitDocument $document): array
    {
        return ['id' => $document->id, 'name' => $document->original_name, 'size_bytes' => $document->size_bytes, 'uploaded_by' => $document->uploader?->name, 'created_at' => $document->created_at?->format('Y-m-d H:i'), 'url' => route('permit-roadmap.documents.download', $document)];
    }
}
