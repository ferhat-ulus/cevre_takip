<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountingPayment extends Model
{
    protected $fillable = ['receivable_id', 'paid_on', 'net_amount', 'reference', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d', 'net_amount' => 'decimal:2'];
    }
}
