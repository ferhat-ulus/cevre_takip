<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PersonalWorkPlan;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        return $request->user()->personalWorkPlans()
            ->whereBetween('plan_date', [$from, $to])
            ->orderBy('plan_date')->orderByRaw('plan_time is null')->orderBy('plan_time')
            ->get()->map(fn (PersonalWorkPlan $plan) => $this->serialize($plan))->all();
    }

    private function serialize(PersonalWorkPlan $plan): array
    {
        return [
            'id' => $plan->id,
            'plan_date' => $plan->plan_date->format('Y-m-d'),
            'plan_time' => $plan->plan_time ? substr((string) $plan->plan_time, 0, 5) : null,
            'title' => $plan->title,
            'notes' => $plan->notes,
            'facility_label' => $plan->facility_label,
            'is_completed' => (bool) $plan->is_completed,
        ];
    }

    private function ensureEnabled(): void
    {
        abort_unless(config('work_planner.enabled'), 404);
    }
}
