<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $matches = require base_path('config/accounting_cdhs_approved_matches.php');
        $now = now();

        foreach ($matches as $scope => $firmIds) {
            foreach ($firmIds as $firmId) {
                $profile = DB::table('accounting_firm_topics')->where('firm_id', $firmId);

                if ($profile->exists()) {
                    $profile->update(['cdhs_scope' => $scope, 'updated_at' => $now]);
                } else {
                    DB::table('accounting_firm_topics')->insert([
                        'firm_id' => $firmId,
                        'cdhs_scope' => $scope,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Keep user-approved matches intact on rollback.
    }
};
