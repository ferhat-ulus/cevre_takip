<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TmgdFacility extends Model
{
    protected $fillable = ['name', 'address', 'contact_name', 'contact_phone', 'contact_email', 'contact_note', 'additional_contacts', 'contract_date', 'started_at', 'ended_at', 'status', 'consultant_user_id', 'created_by'];

    protected function casts(): array { return ['contract_date' => 'date', 'started_at' => 'date', 'ended_at' => 'date', 'additional_contacts' => 'array']; }

    public function consultant(): BelongsTo { return $this->belongsTo(User::class, 'consultant_user_id'); }
    public function entries(): HasMany { return $this->hasMany(TmgdObligationEntry::class, 'facility_id'); }
    public function visits(): HasMany { return $this->hasMany(TmgdVisit::class, 'facility_id'); }
    public function trainings(): HasMany { return $this->hasMany(TmgdTrainingRecord::class, 'facility_id'); }
}
