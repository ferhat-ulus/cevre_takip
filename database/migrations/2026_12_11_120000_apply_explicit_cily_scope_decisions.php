<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $decisions = require base_path('config/accounting_cdhs_scope_decisions.php');
        $now = now();

        foreach ($decisions['other'] as $firmId) {
            $this->saveScope($firmId, 'other', $now);
        }

        foreach ($decisions['ek2_air_emission'] as $firmId) {
            $this->saveScope($firmId, 'ek2', $now, [
                'permit_topic_keys' => json_encode(['air_emission']),
                'license_topic_keys' => json_encode([]),
            ]);
        }
    }

    private function saveScope(string $firmId, string $scope, $now, array $extra = []): void
    {
        $query = DB::table('accounting_firm_topics')->where('firm_id', $firmId);
        $values = ['cdhs_scope' => $scope, 'updated_at' => $now] + $extra;

        if ($query->exists()) {
            $query->update($values);
            return;
        }

        DB::table('accounting_firm_topics')->insert($values + [
            'firm_id' => $firmId,
            'created_at' => $now,
        ]);
    }

    public function down(): void
    {
        // User-provided scope decisions must remain intact on rollback.
    }
};
