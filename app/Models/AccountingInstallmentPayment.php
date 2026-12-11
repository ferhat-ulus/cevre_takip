<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingInstallmentPayment extends Model
{
    protected $fillable = ['installment_id', 'paid_on', 'net_amount', 'reference', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d', 'net_amount' => 'decimal:2'];
    }

    public function installment(): BelongsTo { return $this->belongsTo(AccountingInstallment::class, 'installment_id'); }
}
