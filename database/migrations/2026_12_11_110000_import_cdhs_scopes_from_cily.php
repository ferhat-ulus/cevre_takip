<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Import confident matches only and preserve any scope already chosen by a user. */
    public function up(): void
    {
        $now = now();
        $scopeMap = require base_path('config/accounting_cdhs_scope_import.php');

        foreach ($scopeMap as $scope => $firmIds) {
            foreach ($firmIds as $firmId) {
                $profile = DB::table('accounting_firm_topics')->where('firm_id', $firmId);

                if ($profile->exists()) {
                    $profile->whereNull('cdhs_scope')->update([
                        'cdhs_scope' => $scope,
                        'updated_at' => $now,
                    ]);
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
        // Keep imported selections on rollback: some may be edited by users
        // after deployment, and removing them would destroy their work.
    }
};
