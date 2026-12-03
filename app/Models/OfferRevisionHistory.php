<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferRevisionHistory extends Model
{
    protected $fillable = ['offer_id', 'changes', 'changed_by'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function offer(): BelongsTo { return $this->belongsTo(Offer::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
}
