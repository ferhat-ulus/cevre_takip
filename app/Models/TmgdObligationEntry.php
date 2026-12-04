<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TmgdObligationEntry extends Model
{
    protected $fillable = ['facility_id', 'obligation_key', 'period_key', 'state', 'record_date', 'approved_at', 'approved_by', 'note', 'updated_by'];
    protected function casts(): array { return ['record_date' => 'date', 'approved_at' => 'date']; }
    public function facility(): BelongsTo { return $this->belongsTo(TmgdFacility::class, 'facility_id'); }
}
