<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PersonalWorkPlan;
use App\Models\Firm;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PersonalWorkPlanController extends Controller
{
    public function index(Request $request)
    {
        $this->ensureEnabled();
        $month = now('Europe/Istanbul')->startOfMonth();

        return Inertia::render('CalismaPlanim', [
            'initialDate' => $month->toDateString(),
            'plans' => $this->plansFor($request, $month->toDateString(), $month->copy()->endOfMonth()->toDateString()),
            'announcements' => array_values(array_filter(
                AnnouncementController::visible($request),
                fn (array $announcement) => ($announcement['context'] ?? null) === 'work-planner',
            )),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if (CarbonImmutable::parse($validated['from'])->diffInDays(CarbonImmutable::parse($validated['to'])) > 42) {
            throw ValidationException::withMessages(['to' => 'Tek seferde en fazla 43 günlük plan görüntülenebilir.']);
        }

        return response()->json(['plans' => $this->plansFor($request, $validated['from'], $validated['to'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $validated = $this->validatePlan($request);
        $plan = $request->user()->personalWorkPlans()->create($validated);

        return response()->json(['plan' => $this->serialize($plan)], 201);
    }

    public function update(Request $request, PersonalWorkPlan $plan): JsonResponse
    {
        $this->ensureEnabled();
        abort_unless($plan->user_id === $request->user()->id, 404);
        $validated = $this->validatePlan($request, true);
        $plan->fill($validated)->save();

        return response()->json(['plan' => $this->serialize($plan->fresh())]);
    }

    public function destroy(Request $request, PersonalWorkPlan $plan): JsonResponse
    {
        $this->ensureEnabled();
        abort_unless($plan->user_id === $request->user()->id, 404);
        $plan->delete();

        return response()->json(['ok' => true]);
    }

    public function searchFacilities(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $query = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];
        $needle = $this->normalizeFacilitySearch($query);
        if (mb_strlen($needle, 'UTF-8') < 2) {
            return response()->json(['facilities' => []]);
        }
        $firms = Firm::query()->where('consultant_user_id', $request->user()->id)
            ->select(['id', 'data'])->orderBy('id')->cursor()
            ->filter(fn (Firm $firm) => !in_array($firm->data['status'] ?? 'aktif', ['arsiv', 'sonlandi'], true)
                && str_contains($this->normalizeFacilitySearch($firm->data['name'] ?? ''), $needle))
            ->take(10)->map(fn (Firm $firm) => ['id' => $firm->id, 'name' => $firm->data['name'] ?? $firm->id])->values();

        return response()->json(['facilities' => $firms]);
    }

    private function normalizeFacilitySearch(string $value): string
    {
        $value = strtr(trim($value), [
            'İ' => 'i', 'I' => 'i', 'ı' => 'i',
            'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g',
            'Ö' => 'o', 'ö' => 'o', 'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u',
        ]);
        return preg_replace('/\s+/u', ' ', mb_strtolower($value, 'UTF-8')) ?? $value;
    }

    public function transferToVisit(Request $request, PersonalWorkPlan $plan, VisitController $visits): JsonResponse
    {
        $this->ensureEnabled();
        abort_unless((int) $plan->user_id === (int) $request->user()->id, 404);
        $input = $request->validate([
            'firm_id' => ['required', 'string', 'exists:firms,id'],
            'approval_note' => ['nullable', 'string', 'max:2000'],
            'request_approval' => ['sometimes', 'boolean'],
            'admin_override' => ['sometimes', 'boolean'],
        ]);

        return DB::transaction(function () use ($request, $plan, $input, $visits) {
            $locked = PersonalWorkPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $approval = $locked->visitApproval;
            if ($locked->visit_id || ($approval && ($approval->status === 'pending' || ($approval->status === 'approved' && $approval->visit_id)))) {
                return response()->json(['error' => 'Bu plan zaten aktarıldı veya yönetici onayını bekliyor.'], 409);
            }
            $firm = Firm::query()->findOrFail($input['firm_id']);
            abort_unless((int) $firm->consultant_user_id === (int) $request->user()->id, 403, 'Yalnızca size atanmış tesisleri aktarabilirsiniz.');
            abort_if(in_array($firm->data['status'] ?? 'aktif', ['arsiv', 'sonlandi'], true), 422, 'Arşivdeki tesis aktarılamaz.');

            $notes = trim((string) $locked->notes);
            if (!empty($input['approval_note'])) {
                $notes = trim($notes."\nYöneticiye açıklama: ".$input['approval_note']);
            }
            $visitRequest = Request::create('/api/visits', 'POST', [
                'firm_id' => $firm->id,
                'user_id' => $request->user()->id,
                'visit_date' => $locked->plan_date->format('Y-m-d'),
                'title' => $locked->title,
                'notes' => $notes !== '' ? $notes : null,
                'request_approval' => $request->boolean('request_approval'),
                'admin_override' => $request->boolean('admin_override'),
            ], [], [], ['REMOTE_ADDR' => $request->ip(), 'HTTP_ACCEPT' => 'application/json']);
            $visitRequest->setUserResolver(fn () => $request->user());
            $response = $visits->store($visitRequest);
            $result = $response->getData(true);
            if ($response->isSuccessful() && !empty($result['ok'])) {
                $locked->visit_id = $result['visit_id'] ?? null;
                $locked->visit_approval_id = $result['approval_id'] ?? null;
                $locked->save();
                $result['plan'] = $this->serialize($locked->fresh());
            }
            return response()->json($result, $response->getStatusCode());
        });
    }

    private function validatePlan(Request $request, bool $partial = false): array
    {
        $rules = [
            'plan_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:2100-12-31'],
            'plan_time' => ['nullable', 'date_format:H:i'],
            'title' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'facility_label' => ['nullable', 'string', 'max:180'],
            'is_completed' => ['sometimes', 'boolean'],
        ];

        return $request->validate($partial ? array_map(
            fn (array $rule) => in_array('required', $rule, true) ? array_values(array_diff($rule, ['required'])) : $rule,
            $rules,
        ) : $rules);
    }

    private function plansFor(Request $request, string $from, string $to): array
    {
        return $request->user()->personalWorkPlans()->with('visitApproval')
            ->whereBetween('plan_date', [$from, $to])
            ->orderBy('plan_date')->orderByRaw('plan_time is null')->orderBy('plan_time')
            ->get()->map(fn (PersonalWorkPlan $plan) => $this->serialize($plan))->all();
    }

    private function serialize(PersonalWorkPlan $plan): array
    {
        $approval = $plan->visitApproval;
        return [
            'id' => $plan->id,
            'plan_date' => $plan->plan_date->format('Y-m-d'),
            'plan_time' => $plan->plan_time ? substr((string) $plan->plan_time, 0, 5) : null,
            'title' => $plan->title,
            'notes' => $plan->notes,
            'facility_label' => $plan->facility_label,
            'is_completed' => (bool) $plan->is_completed,
            'visit_transfer_status' => $plan->visit_id || ($approval?->status === 'approved' && $approval?->visit_id)
                ? 'transferred' : ($approval?->status === 'pending' ? 'pending' : null),
        ];
    }

    private function ensureEnabled(): void
    {
        abort_unless(config('work_planner.enabled'), 404);
    }
}
