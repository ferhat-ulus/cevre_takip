<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_companies', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('tax_office')->nullable();
            $table->string('tax_number', 32)->nullable()->index();
            $table->string('luca_code', 64)->nullable()->index();
            $table->text('address')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_archived')->default(false)->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('accounting_engagements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('accounting_companies')->restrictOnDelete();
            $table->string('service_type', 24)->index();
            $table->string('title')->nullable();
            $table->string('engagement_kind', 16)->default('project');
            $table->unsignedTinyInteger('cadence_months')->nullable();
            $table->date('started_on')->nullable();
            $table->date('completed_on')->nullable();
            $table->decimal('total_net_amount', 14, 2);
            $table->decimal('vat_rate', 5, 2)->default(20);
            $table->string('withholding_type', 32)->default('none');
            $table->decimal('withholding_rate', 5, 2)->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['service_type', 'status']);
        });

        Schema::create('accounting_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('engagement_id')->constrained('accounting_engagements')->cascadeOnDelete();
            $table->unsignedTinyInteger('installment_number');
            $table->string('purpose', 16)->default('other');
            $table->decimal('net_amount', 14, 2);
            $table->date('planned_on')->nullable();
            $table->unsignedSmallInteger('due_days')->nullable();
            $table->boolean('invoice_issued')->default(false);
            $table->string('invoice_number', 100)->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamps();
            $table->unique(['engagement_id', 'installment_number']);
            $table->index(['invoice_issued', 'due_date']);
        });

        Schema::create('accounting_installment_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installment_id')->constrained('accounting_installments')->cascadeOnDelete();
            $table->date('paid_on');
            $table->decimal('net_amount', 14, 2);
            $table->string('reference', 150)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['installment_id', 'paid_on']);
        });

        Schema::create('accounting_change_logs', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 32)->index();
            $table->unsignedBigInteger('entity_id')->index();
            $table->string('action', 24);
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['entity_type', 'entity_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_change_logs');
        Schema::dropIfExists('accounting_installment_payments');
        Schema::dropIfExists('accounting_installments');
        Schema::dropIfExists('accounting_engagements');
        Schema::dropIfExists('accounting_companies');
    }
};
