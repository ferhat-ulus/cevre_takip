<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tmgd_facilities', function (Blueprint $table) {
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_note', 500)->nullable();
        });

        Schema::table('tmgd_visits', function (Blueprint $table) {
            $table->date('edevlet_notified_at')->nullable()->after('visited_at');
        });

        Schema::create('tmgd_visit_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->nullable()->constrained('tmgd_visits')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('action', 16);
            $table->json('payload')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['visit_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tmgd_visit_change_requests');
        Schema::table('tmgd_visits', fn (Blueprint $table) => $table->dropColumn('edevlet_notified_at'));
        Schema::table('tmgd_facilities', fn (Blueprint $table) => $table->dropColumn(['contact_name', 'contact_phone', 'contact_email', 'contact_note']));
    }
};
