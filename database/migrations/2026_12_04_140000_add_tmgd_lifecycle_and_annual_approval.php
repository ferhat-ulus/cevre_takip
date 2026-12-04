<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tmgd_facilities', function (Blueprint $table) {
            $table->date('contract_date')->nullable()->after('address');
            $table->date('started_at')->nullable()->after('contract_date');
            $table->date('ended_at')->nullable()->after('started_at');
            $table->string('status', 20)->default('active')->after('ended_at')->index();
        });

        Schema::table('tmgd_obligation_entries', function (Blueprint $table) {
            $table->date('approved_at')->nullable()->after('record_date');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tmgd_obligation_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });
        Schema::table('tmgd_facilities', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['contract_date', 'started_at', 'ended_at', 'status']);
        });
    }
};
