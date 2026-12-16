<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->index('visit_date', 'visits_visit_date_index');
            $table->index(['user_id', 'visit_date'], 'visits_user_date_index');
            $table->index(['firm_id', 'visit_date'], 'visits_firm_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex('visits_visit_date_index');
            $table->dropIndex('visits_user_date_index');
            $table->dropIndex('visits_firm_date_index');
        });
    }
};
