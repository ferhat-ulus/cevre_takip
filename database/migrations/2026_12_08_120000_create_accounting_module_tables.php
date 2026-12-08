<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_firm_topics', function (Blueprint $table) {
            $table->string('firm_id')->primary();
            $table->json('permit_topic_keys')->nullable();
            $table->json('license_topic_keys')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('accounting_topic_sync_requests', function (Blueprint $table) {
            $table->id();
            $table->string('firm_id')->index();
            $table->string('source_module', 24);
            $table->string('target_module', 24);
            $table->json('before_topics');
            $table->json('proposed_topics');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['firm_id', 'status']);
        });

        Schema::create('accounting_receivables', function (Blueprint $table) {
            $table->id();
            $table->string('firm_id')->index();
            $table->date('period_month');
            $table->date('due_date');
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_rate', 5, 2)->default(20);
            $table->boolean('invoice_issued')->default(false);
            $table->string('invoice_number', 100)->nullable();
            $table->date('invoice_date')->nullable();
            $table->json('tariff_snapshot')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['firm_id', 'period_month']);
            $table->index(['period_month', 'due_date']);
        });

        Schema::create('accounting_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receivable_id')->constrained('accounting_receivables')->cascadeOnDelete();
            $table->date('paid_on');
            $table->decimal('net_amount', 14, 2);
            $table->string('reference', 150)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['receivable_id', 'paid_on']);
        });

        $now = now();
        DB::table('modules')->updateOrInsert(
            ['key' => 'accounting'],
            ['name' => 'Muhasebe', 'description' => 'Asgari tarife, aylık vade ve tahsilat takibi.', 'is_active' => true, 'sort_order' => 50, 'updated_at' => $now, 'created_at' => $now],
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_payments');
        Schema::dropIfExists('accounting_receivables');
        Schema::dropIfExists('accounting_topic_sync_requests');
        Schema::dropIfExists('accounting_firm_topics');
        DB::table('module_user_accesses')->whereIn('module_id', DB::table('modules')->where('key', 'accounting')->select('id'))->delete();
        DB::table('modules')->where('key', 'accounting')->delete();
    }
};
