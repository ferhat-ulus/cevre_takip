<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tmgd_training_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('tmgd_facilities')->cascadeOnDelete();
            $table->string('training_type', 32);
            $table->date('trained_at');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['facility_id', 'training_type', 'trained_at'], 'tmgd_training_due_idx');
        });

        // Keep legacy single-date entries visible as historical records without
        // guessing whether they were basic or specialist training.
        DB::table('tmgd_obligation_entries')
            ->where('obligation_key', 'training')
            ->whereNotNull('record_date')
            ->orderBy('id')
            ->get()
            ->each(function (object $entry): void {
                DB::table('tmgd_training_records')->insert([
                    'facility_id' => $entry->facility_id,
                    'training_type' => 'legacy',
                    'trained_at' => $entry->record_date,
                    'note' => $entry->note,
                    'created_by' => $entry->updated_by,
                    'created_at' => $entry->created_at ?? now(),
                    'updated_at' => $entry->updated_at ?? now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('tmgd_training_records');
    }
};
