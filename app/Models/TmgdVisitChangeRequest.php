<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TmgdVisitChangeRequest extends Model
{
    protected $fillable = ['visit_id', 'requested_by', 'action', 'payload', 'status', 'reviewed_by', 'reviewed_at'];
    protected function casts(): array { return ['payload' => 'array', 'reviewed_at' => 'datetime']; }
    public function visit(): BelongsTo { return $this->belongsTo(TmgdVisit::class, 'visit_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
}
