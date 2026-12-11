<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferNoteHistory extends Model
{
    protected $fillable = ['offer_id', 'action', 'note', 'previous_note', 'changed_by'];

    public function offer(): BelongsTo { return $this->belongsTo(Offer::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
}
