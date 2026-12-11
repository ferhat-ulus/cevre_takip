<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $firmIds = DB::table('firms')
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.status')) = 'aktif'")
                ->whereRaw("COALESCE(JSON_LENGTH(JSON_EXTRACT(data, '$.profile.permitTopicKeys')), 0) = 0")
                ->whereRaw("COALESCE(JSON_LENGTH(JSON_EXTRACT(data, '$.profile.licenseTopicKeys')), 0) = 0")
                ->pluck('id');

            if ($firmIds->isEmpty()) {
                return;
            }

            DB::table('accounting_firm_topics')
                ->whereIn('firm_id', $firmIds)
                ->where(function ($query): void {
                    $query->whereNull('cdhs_scope')->orWhere('cdhs_scope', '!=', 'other');
                })
                ->update(['cdhs_scope' => 'other', 'updated_at' => now()]);

            $existingIds = DB::table('accounting_firm_topics')
                ->whereIn('firm_id', $firmIds)
                ->pluck('firm_id');
            $missingIds = $firmIds->diff($existingIds);
            $now = now();

            foreach ($missingIds as $firmId) {
                DB::table('accounting_firm_topics')->insert([
                    'firm_id' => $firmId,
                    'permit_topic_keys' => json_encode([]),
                    'license_topic_keys' => json_encode([]),
                    'cdhs_scope' => 'other',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Keep the requested accounting scope decisions if this migration is rolled back.
    }
};
