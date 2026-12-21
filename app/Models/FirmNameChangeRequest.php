<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FirmNameChangeRequest extends Model
{
    protected $fillable = [
        'firm_id', 'requested_by', 'proposed_name', 'reason', 'status',
        'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function firm()
    {
        return $this->belongsTo(Firm::class, 'firm_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
