<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingInstallment extends Model
{
    protected $fillable = ['engagement_id', 'installment_number', 'purpose', 'net_amount', 'planned_on', 'due_days', 'invoice_issued', 'invoice_number', 'invoice_date', 'due_date'];

    protected function casts(): array
    {
        return ['net_amount' => 'decimal:2', 'planned_on' => 'date:Y-m-d', 'due_days' => 'integer', 'invoice_issued' => 'boolean', 'invoice_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d'];
    }

    public function engagement(): BelongsTo { return $this->belongsTo(AccountingEngagement::class, 'engagement_id'); }
    public function payments(): HasMany { return $this->hasMany(AccountingInstallmentPayment::class, 'installment_id')->orderBy('paid_on')->orderBy('id'); }
}
