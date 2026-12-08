<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tmgd_training_record_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('tmgd_facilities')->cascadeOnDelete();
            $table->foreignId('training_record_id')->nullable()->constrained('tmgd_training_records')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['facility_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tmgd_training_record_histories');
    }
};
