<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingEngagement extends Model
{
    protected $fillable = ['company_id', 'service_type', 'title', 'engagement_kind', 'cadence_months', 'started_on', 'completed_on', 'total_net_amount', 'vat_rate', 'withholding_type', 'withholding_rate', 'status', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['started_on' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d', 'total_net_amount' => 'decimal:2', 'vat_rate' => 'decimal:2', 'withholding_rate' => 'decimal:2', 'cadence_months' => 'integer'];
    }

    public function company(): BelongsTo { return $this->belongsTo(AccountingCompany::class, 'company_id'); }
    public function installments(): HasMany { return $this->hasMany(AccountingInstallment::class, 'engagement_id')->orderBy('installment_number'); }
}
