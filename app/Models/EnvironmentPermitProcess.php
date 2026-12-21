<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnvironmentPermitProcess extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['answers' => 'array', 'permit_expires_at' => 'date:Y-m-d', 'gfb_issued_at' => 'date:Y-m-d', 'suitability_issued_at' => 'date:Y-m-d', 'change_occurred_at' => 'date:Y-m-d'];
    }

    public function startedBy(): BelongsTo { return $this->belongsTo(User::class, 'started_by'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assignee_id'); }
    public function steps(): HasMany { return $this->hasMany(EnvironmentPermitStep::class, 'process_id')->orderBy('sort_order'); }
    public function events(): HasMany { return $this->hasMany(EnvironmentPermitEvent::class, 'process_id')->latest(); }
}
