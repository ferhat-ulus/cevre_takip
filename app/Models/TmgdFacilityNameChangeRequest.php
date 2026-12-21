<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TmgdFacilityNameChangeRequest extends Model
{
    protected $fillable = ['facility_id', 'requested_by', 'proposed_name', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note'];
    protected $casts = ['reviewed_at' => 'datetime'];

    public function facility() { return $this->belongsTo(TmgdFacility::class, 'facility_id'); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
}
