<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnvironmentPermitStep extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['due_at' => 'date:Y-m-d', 'completed_at' => 'date:Y-m-d']; }
    public function process(): BelongsTo { return $this->belongsTo(EnvironmentPermitProcess::class, 'process_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assignee_id'); }
    public function documents(): HasMany { return $this->hasMany(EnvironmentPermitDocument::class, 'step_id')->latest(); }
}
