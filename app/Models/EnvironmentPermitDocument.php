<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvironmentPermitDocument extends Model
{
    protected $guarded = [];
    public function step(): BelongsTo { return $this->belongsTo(EnvironmentPermitStep::class, 'step_id'); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
}
