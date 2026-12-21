<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('environment_permit_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('started_by')->constrained('users');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('facility_name');
            $table->text('facility_address')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('process_type', 32);
            $table->string('title');
            $table->string('status', 32)->default('not_started');
            $table->json('answers')->nullable();
            $table->date('permit_expires_at')->nullable();
            $table->date('gfb_issued_at')->nullable();
            $table->date('suitability_issued_at')->nullable();
            $table->date('change_occurred_at')->nullable();
            $table->timestamps();
            $table->index(['facility_name', 'status']);
            $table->index(['assignee_id', 'status']);
            $table->index(['process_type', 'status']);
        });

        Schema::create('environment_permit_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('process_id')->constrained('environment_permit_processes')->cascadeOnDelete();
            $table->string('step_key', 64);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 32)->default('not_started');
            $table->date('due_at')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('completed_at')->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['process_id', 'step_key']);
            $table->index(['status', 'due_at']);
        });

        Schema::create('environment_permit_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('step_id')->constrained('environment_permit_steps')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('original_name');
            $table->string('storage_path');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();
        });

        Schema::create('environment_permit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('process_id')->constrained('environment_permit_processes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->string('event_type', 48);
            $table->text('description');
            $table->json('changes')->nullable();
            $table->timestamps();
            $table->index(['process_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('environment_permit_events');
        Schema::dropIfExists('environment_permit_documents');
        Schema::dropIfExists('environment_permit_steps');
        Schema::dropIfExists('environment_permit_processes');
    }
};
