<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table): void {
            $table->foreignId('preparer_id')->nullable()->change();
            $table->string('legacy_import_key', 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('offers')->whereNull('preparer_id')->exists()) {
            throw new RuntimeException('Assign every historical offer preparer before rolling back this migration.');
        }

        Schema::table('offers', function (Blueprint $table): void {
            $table->dropUnique(['legacy_import_key']);
            $table->dropColumn('legacy_import_key');
            $table->foreignId('preparer_id')->nullable(false)->change();
        });
    }
};
