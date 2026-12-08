<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_firm_topics', function (Blueprint $table) {
            $table->boolean('regular_consulting')->default(false)->after('license_topic_keys');
            $table->string('cdhs_scope', 10)->nullable()->after('regular_consulting');
        });

        Schema::table('accounting_receivables', function (Blueprint $table) {
            $table->string('service_type', 20)->default('cdhs')->after('period_month');
            $table->dropUnique(['firm_id', 'period_month']);
            $table->unique(['firm_id', 'period_month', 'service_type'], 'accounting_receivables_firm_period_service_unique');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_receivables', function (Blueprint $table) {
            $table->dropUnique('accounting_receivables_firm_period_service_unique');
            $table->dropColumn('service_type');
            $table->unique(['firm_id', 'period_month']);
        });

        Schema::table('accounting_firm_topics', function (Blueprint $table) {
            $table->dropColumn(['regular_consulting', 'cdhs_scope']);
        });
    }
};
