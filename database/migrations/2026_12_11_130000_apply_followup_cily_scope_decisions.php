<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $decisions = require base_path('config/accounting_cdhs_scope_followup_decisions.php');
        $now = now();

        foreach ($decisions['other'] as $firmId) {
            $profile = DB::table('accounting_firm_topics')->where('firm_id', $firmId);

            if ($profile->exists()) {
                $profile->update(['cdhs_scope' => 'other', 'updated_at' => $now]);
            } else {
                DB::table('accounting_firm_topics')->insert([
                    'firm_id' => $firmId,
                    'cdhs_scope' => 'other',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Keep the user's explicit decisions intact on rollback.
    }
};
