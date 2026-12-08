<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingReceivable extends Model
{
    protected $fillable = ['firm_id', 'period_month', 'service_type', 'due_date', 'due_days', 'net_amount', 'vat_rate', 'invoice_issued', 'invoice_number', 'invoice_date', 'tariff_snapshot', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['period_month' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'due_days' => 'integer', 'invoice_date' => 'date:Y-m-d', 'net_amount' => 'decimal:2', 'vat_rate' => 'decimal:2', 'invoice_issued' => 'boolean', 'tariff_snapshot' => 'array'];
    }

    public function payments(): HasMany { return $this->hasMany(AccountingPayment::class, 'receivable_id')->orderBy('paid_on')->orderBy('id'); }
}
