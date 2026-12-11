<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_firm_topics', function (Blueprint $table) {
            $table->unsignedTinyInteger('cdhs_cadence_months')->default(1)->after('regular_consulting');
            $table->string('cdhs_start_month', 7)->nullable()->after('cdhs_cadence_months');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_firm_topics', function (Blueprint $table) {
            $table->dropColumn(['cdhs_cadence_months', 'cdhs_start_month']);
        });
    }
};
