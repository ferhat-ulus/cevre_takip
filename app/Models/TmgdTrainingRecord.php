<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TmgdTrainingRecord extends Model
{
    protected $fillable = ['facility_id', 'training_type', 'trained_at', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['trained_at' => 'date'];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(TmgdFacility::class, 'facility_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
