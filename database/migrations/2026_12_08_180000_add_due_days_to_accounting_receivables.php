<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_receivables', function (Blueprint $table) {
            $table->unsignedSmallInteger('due_days')->nullable()->after('due_date');
            $table->date('due_date')->nullable()->change();
        });

        DB::table('accounting_receivables')->whereNotNull('invoice_date')->whereNotNull('due_date')
            ->orderBy('id')->select(['id', 'invoice_date', 'due_date'])->get()->each(function ($row) {
                $invoiceDate = CarbonImmutable::parse($row->invoice_date);
                $days = max(0, min(3650, $invoiceDate->diffInDays(CarbonImmutable::parse($row->due_date), false)));
                DB::table('accounting_receivables')->where('id', $row->id)->update(['due_days' => $days]);
        });
    }

    public function down(): void
    {
        DB::table('accounting_receivables')->whereNull('due_date')->update([
            'due_date' => DB::raw('COALESCE(invoice_date, period_month)'),
        ]);

        Schema::table('accounting_receivables', function (Blueprint $table) {
            $table->date('due_date')->nullable(false)->change();
            $table->dropColumn('due_days');
        });
    }
};
