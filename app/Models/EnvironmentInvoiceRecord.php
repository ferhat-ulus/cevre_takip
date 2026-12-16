<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvironmentInvoiceRecord extends Model
{
    protected $fillable = [
        'import_id', 'current_account_name', 'tax_id', 'description',
        'document_date', 'series_no', 'sequence_no',
    ];

    protected function casts(): array
    {
        return ['document_date' => 'date:Y-m-d'];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(EnvironmentInvoiceImport::class, 'import_id');
    }
}
