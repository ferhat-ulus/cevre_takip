<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('notes');
            $table->foreignId('completed_by_user_id')->nullable()->after('completed_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('visit_approval_requests', function (Blueprint $table) {
            $table->timestamp('requester_notified_at')->nullable()->after('reviewed_at');
        });

        DB::table('visit_approval_requests')
            ->where('request_type', 'delete')
            ->whereIn('status', ['approved', 'rejected', 'expired'])
            ->update(['requester_notified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('visit_approval_requests', function (Blueprint $table) {
            $table->dropColumn('requester_notified_at');
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completed_by_user_id');
            $table->dropColumn('completed_at');
        });
    }
};
