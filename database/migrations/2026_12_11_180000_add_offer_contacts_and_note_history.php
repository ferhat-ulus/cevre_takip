<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->json('additional_phones')->nullable();
            $table->json('additional_emails')->nullable();
        });

        Schema::create('offer_note_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->text('note');
            $table->text('previous_note')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['offer_id', 'created_at']);
        });

        DB::table('offers')
            ->where('note', 'like', '%Excel durum bilgisi: SÖZLEŞME YENİLEME%')
            ->update(['status' => 'olumlu', 'customer_type' => 'existing', 'follow_up_date' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_note_histories');
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['additional_phones', 'additional_emails']);
        });
    }
};
