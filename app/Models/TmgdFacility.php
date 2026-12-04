<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TmgdFacility extends Model
{
    protected $fillable = ['name', 'address', 'consultant_user_id', 'created_by'];

    public function consultant(): BelongsTo { return $this->belongsTo(User::class, 'consultant_user_id'); }
    public function entries(): HasMany { return $this->hasMany(TmgdObligationEntry::class, 'facility_id'); }
    public function visits(): HasMany { return $this->hasMany(TmgdVisit::class, 'facility_id'); }
}
