<?php

namespace Tests\Feature;

use App\Models\AppModule;
use App\Models\Firm;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonalPlanVisitTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUpTraits()
    {
        // Older data migrations use MySQL JSON functions.
        $pdo = DB::connection()->getPdo();
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($value) => $value, 1);
            $pdo->sqliteCreateFunction('JSON_LENGTH', function ($value) {
                $decoded = is_string($value) ? json_decode($value, true) : $value;
                return is_array($decoded) ? count($decoded) : ($decoded === null ? null : 1);
            }, 1);
        }
        return parent::setUpTraits();
    }

    public function test_transfer_uses_visit_rules_and_prevents_duplicate_submission(): void
    {
        $this->travelTo(Carbon::parse('2026-11-05 09:00:00', 'Europe/Istanbul'));
        [$user, $firm, $plan] = $this->createPlan();
        $this->actingAs($user)->withSession(['active_module' => 'environment'])
            ->postJson("/api/calisma-planim/{$plan->id}/ziyarete-aktar", ['firm_id' => $firm->id])
            ->assertOk()->assertJsonPath('plan.visit_transfer_status', 'transferred');
        $this->assertDatabaseHas('visits', ['firm_id' => $firm->id, 'user_id' => $user->id, 'visit_date' => '2026-11-06']);
        $this->postJson("/api/calisma-planim/{$plan->id}/ziyarete-aktar", ['firm_id' => $firm->id])->assertConflict();
        $this->assertDatabaseCount('visits', 1);
    }

    public function test_same_day_conflict_requires_reason_and_approval(): void
    {
        $this->travelTo(Carbon::parse('2026-11-05 09:00:00', 'Europe/Istanbul'));
        [$user, $firm, $plan] = $this->createPlan();
        Visit::create(['firm_id' => $firm->id, 'user_id' => $user->id, 'visit_date' => '2026-11-06', 'title' => 'Önceki']);
        $this->actingAs($user)->withSession(['active_module' => 'environment'])
            ->postJson("/api/calisma-planim/{$plan->id}/ziyarete-aktar", ['firm_id' => $firm->id])
            ->assertConflict()->assertJsonPath('same_day_conflict', true);
        $this->postJson("/api/calisma-planim/{$plan->id}/ziyarete-aktar", [
            'firm_id' => $firm->id, 'request_approval' => true, 'approval_note' => 'Aynı bölgede ek ziyaret.',
        ])->assertAccepted()->assertJsonPath('plan.visit_transfer_status', 'pending');
        $this->assertDatabaseCount('visits', 1);
    }

    public function test_monthly_limit_requires_approval_and_other_firms_are_not_available(): void
    {
        $this->travelTo(Carbon::parse('2026-11-05 09:00:00', 'Europe/Istanbul'));
        [$user, $firm, $plan] = $this->createPlan();
        $other = User::factory()->create();
        $otherFirm = Firm::create(['id' => 'other-plan-test', 'consultant_user_id' => $other->id, 'data' => ['name' => 'Başka tesis']]);
        Visit::create(['firm_id' => $firm->id, 'user_id' => $user->id, 'visit_date' => '2026-11-04', 'title' => 'Önceki']);
        $this->actingAs($user)->withSession(['active_module' => 'environment'])
            ->getJson('/api/calisma-planim/tesis-arama?q=Test')->assertOk()
            ->assertJsonCount(1, 'facilities');
        $this->postJson("/api/calisma-planim/{$plan->id}/ziyarete-aktar", ['firm_id' => $otherFirm->id])->assertForbidden();
        $this->postJson("/api/calisma-planim/{$plan->id}/ziyarete-aktar", ['firm_id' => $firm->id])
            ->assertConflict()->assertJsonPath('monthly_limit_conflict', true);
        $this->postJson("/api/calisma-planim/{$plan->id}/ziyarete-aktar", [
            'firm_id' => $firm->id, 'request_approval' => true, 'approval_note' => 'Ek ziyaret gerekli.',
        ])->assertAccepted()->assertJsonPath('plan.visit_transfer_status', 'pending');
    }

    public function test_facility_search_ignores_turkish_case_and_accents(): void
    {
        [$user] = $this->createPlan();
        Firm::create(['id' => 'turkish-plan-test', 'consultant_user_id' => $user->id, 'data' => ['name' => 'İSTANBUL IŞIKÇI ŞİŞLİ']]);
        $this->actingAs($user)->withSession(['active_module' => 'environment']);
        foreach (['istanbul', 'ışıkçı', 'isikci', 'şişli', 'sisli'] as $query) {
            $this->getJson('/api/calisma-planim/tesis-arama?q='.rawurlencode($query))
                ->assertOk()->assertJsonFragment(['id' => 'turkish-plan-test']);
        }
    }

    private function createPlan(): array
    {
        $user = User::factory()->create(['role' => 'employee']);
        $module = AppModule::firstOrCreate(['key' => 'environment'], ['name' => 'Çevre', 'is_active' => true]);
        $user->moduleAccesses()->create(['module_id' => $module->id, 'role' => 'advisor']);
        $firm = Firm::create(['id' => 'plan-test', 'consultant_user_id' => $user->id, 'data' => ['name' => 'Test tesisi', 'status' => 'aktif']]);
        $plan = $user->personalWorkPlans()->create(['plan_date' => '2026-11-06', 'title' => 'Tesis Ziyareti']);
        return [$user, $firm, $plan];
    }
}
