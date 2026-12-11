<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingCompany extends Model
{
    protected $fillable = ['title', 'tax_office', 'tax_number', 'luca_code', 'address', 'contact_name', 'phone', 'email', 'note', 'is_archived', 'created_by'];

    protected function casts(): array
    {
        return ['is_archived' => 'boolean'];
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(AccountingEngagement::class, 'company_id');
    }
}
