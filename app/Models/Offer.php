<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Offer extends Model
{
    protected $fillable = [
        'firm_id', 'customer_type', 'customer_name', 'tax_office', 'tax_number',
        'contact_name', 'contact_phone', 'contact_email', 'additional_phones', 'additional_emails', 'address', 'tags',
        'source_type', 'source_detail', 'inquiry_date', 'sent_date', 'follow_up_date',
        'preparer_id', 'status', 'net_amount', 'note', 'cdhs_pricing_snapshot', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'additional_phones' => 'array',
            'additional_emails' => 'array',
            'cdhs_pricing_snapshot' => 'array',
            'inquiry_date' => 'date:Y-m-d',
            'sent_date' => 'date:Y-m-d',
            'follow_up_date' => 'date:Y-m-d',
            'net_amount' => 'decimal:2',
        ];
    }

    public function firm(): BelongsTo { return $this->belongsTo(Firm::class); }
    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'preparer_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function priceHistory(): HasMany { return $this->hasMany(OfferPriceHistory::class); }
    public function revisionHistory(): HasMany { return $this->hasMany(OfferRevisionHistory::class)->latest('id'); }
    public function deletionRequests(): HasMany { return $this->hasMany(OfferDeletionRequest::class); }
    public function noteHistory(): HasMany { return $this->hasMany(OfferNoteHistory::class)->with('user:id,name')->latest('id'); }
}
