<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalWorkPlan extends Model
{
    protected $fillable = [
        'user_id', 'plan_date', 'plan_time', 'title', 'notes', 'facility_label', 'is_completed',
    ];

    protected function casts(): array
    {
        return [
            'plan_date' => 'date:Y-m-d',
            'is_completed' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function visitApproval(): BelongsTo
    {
        return $this->belongsTo(VisitApprovalRequest::class, 'visit_approval_id');
    }
}
