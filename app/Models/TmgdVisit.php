<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TmgdVisit extends Model
{
    protected $fillable = ['facility_id', 'advisor_user_id', 'visited_at', 'edevlet_notified_at', 'confirmation_status', 'confirmation_date', 'confirming_contact', 'confirmation_note', 'visit_note', 'created_by'];
    protected function casts(): array { return ['visited_at' => 'date', 'edevlet_notified_at' => 'date', 'confirmation_date' => 'date']; }
    public function facility(): BelongsTo { return $this->belongsTo(TmgdFacility::class, 'facility_id'); }
    public function advisor(): BelongsTo { return $this->belongsTo(User::class, 'advisor_user_id'); }
}
