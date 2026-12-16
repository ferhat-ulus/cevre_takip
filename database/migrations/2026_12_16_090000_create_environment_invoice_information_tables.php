<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('environment_invoice_imports', function (Blueprint $table) {
            $table->id();
            $table->date('period_month');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('row_count')->default(0);
            $table->timestamps();
            $table->unique('period_month');
        });

        Schema::create('environment_invoice_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('environment_invoice_imports')->cascadeOnDelete();
            $table->string('current_account_name', 500);
            $table->string('tax_id', 32)->nullable();
            $table->text('description')->nullable();
            $table->date('document_date')->nullable();
            $table->string('series_no', 30)->nullable();
            $table->string('sequence_no', 50)->nullable();
            $table->timestamps();
            $table->index(['import_id', 'current_account_name'], 'env_invoice_name_idx');
            $table->index(['tax_id', 'document_date'], 'env_invoice_tax_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('environment_invoice_records');
        Schema::dropIfExists('environment_invoice_imports');
    }
};
