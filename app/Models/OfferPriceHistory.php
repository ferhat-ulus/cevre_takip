<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferPriceHistory extends Model
{
    protected $fillable = ['offer_id', 'old_net_amount', 'new_net_amount', 'changed_by'];
    protected function casts(): array { return ['old_net_amount' => 'decimal:2', 'new_net_amount' => 'decimal:2']; }
    public function offer(): BelongsTo { return $this->belongsTo(Offer::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
}
