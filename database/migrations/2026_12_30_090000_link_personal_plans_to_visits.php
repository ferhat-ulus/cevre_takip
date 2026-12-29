<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('personal_work_plans', function (Blueprint $table) {
            $table->foreignId('visit_id')->nullable()->constrained('visits')->nullOnDelete();
            $table->foreignId('visit_approval_id')->nullable()->constrained('visit_approval_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('personal_work_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('visit_approval_id');
            $table->dropConstrainedForeignId('visit_id');
        });
    }
};
