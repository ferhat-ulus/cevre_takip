<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tmgd_facilities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            $table->foreignId('consultant_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tmgd_obligation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('tmgd_facilities')->cascadeOnDelete();
            $table->string('obligation_key', 40);
            $table->string('period_key', 16)->default('current');
            $table->string('state', 24)->nullable();
            $table->date('record_date')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['facility_id', 'obligation_key', 'period_key'], 'tmgd_entry_period_unique');
        });

        Schema::create('tmgd_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('tmgd_facilities')->cascadeOnDelete();
            $table->foreignId('advisor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('visited_at');
            $table->string('confirmation_status', 24)->default('pending');
            $table->date('confirmation_date')->nullable();
            $table->string('confirming_contact')->nullable();
            $table->text('confirmation_note')->nullable();
            $table->text('visit_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('modules')->updateOrInsert(['key' => 'tmgd'], [
            'name' => 'TMGD Takip', 'description' => 'TMGD tesis ve yükümlülük takibi.',
            'is_active' => true, 'sort_order' => 40, 'updated_at' => now(), 'created_at' => now(),
        ]);
        $moduleId = DB::table('modules')->where('key', 'tmgd')->value('id');
        DB::table('users')->where('role', 'employee')->where('active', true)->orderBy('id')->each(function (object $user) use ($moduleId) {
            DB::table('module_user_accesses')->insertOrIgnore([
                'user_id' => $user->id, 'module_id' => $moduleId, 'role' => 'advisor',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        $moduleId = DB::table('modules')->where('key', 'tmgd')->value('id');
        if ($moduleId) DB::table('module_user_accesses')->where('module_id', $moduleId)->delete();
        Schema::dropIfExists('tmgd_visits');
        Schema::dropIfExists('tmgd_obligation_entries');
        Schema::dropIfExists('tmgd_facilities');
        DB::table('modules')->where('key', 'tmgd')->delete();
    }
};
