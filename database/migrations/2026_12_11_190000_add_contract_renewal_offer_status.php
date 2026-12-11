<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('offers')
            ->where('note', 'like', '%SÖZLEŞME YENİLEME%')
            ->update([
                'status' => 'sozlesme_yenileme',
                'customer_type' => 'existing',
                'follow_up_date' => null,
            ]);
    }

    public function down(): void
    {
        DB::table('offers')
            ->where('status', 'sozlesme_yenileme')
            ->update(['status' => 'olumlu']);
    }
};
