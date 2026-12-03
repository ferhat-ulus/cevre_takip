<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferDeletionRequest extends Model
{
    protected $fillable = [
        'offer_id', 'offer_snapshot', 'reason', 'requested_by', 'status', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['offer_snapshot' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function offer(): BelongsTo { return $this->belongsTo(Offer::class); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
