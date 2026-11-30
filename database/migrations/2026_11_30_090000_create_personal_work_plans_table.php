<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_work_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('plan_date')->index();
            $table->time('plan_time')->nullable();
            $table->string('title', 120);
            $table->text('notes')->nullable();
            $table->string('facility_label', 180)->nullable();
            $table->boolean('is_completed')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'plan_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_work_plans');
    }
};
