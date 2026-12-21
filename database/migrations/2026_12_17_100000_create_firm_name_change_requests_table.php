<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firm_name_change_requests', function (Blueprint $table) {
            $table->id();
            $table->string('firm_id');
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('proposed_name', 255);
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->foreign('firm_id')->references('id')->on('firms')->cascadeOnDelete();
            $table->index(['firm_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firm_name_change_requests');
    }
};
