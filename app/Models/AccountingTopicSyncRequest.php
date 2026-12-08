<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingTopicSyncRequest extends Model
{
    protected $fillable = ['firm_id', 'source_module', 'target_module', 'before_topics', 'proposed_topics', 'status', 'requested_by', 'decided_by', 'decision_note', 'decided_at'];

    protected function casts(): array
    {
        return ['before_topics' => 'array', 'proposed_topics' => 'array', 'decided_at' => 'datetime'];
    }

    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
}
