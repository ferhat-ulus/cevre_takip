<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnvironmentInvoiceImport extends Model
{
    protected $fillable = ['period_month', 'uploaded_by', 'row_count'];

    protected function casts(): array
    {
        return ['period_month' => 'date:Y-m-d', 'row_count' => 'integer'];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function records(): HasMany
    {
        return $this->hasMany(EnvironmentInvoiceRecord::class, 'import_id');
    }
}
