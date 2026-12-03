<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appraisal extends Model
{
    protected $table = 'appraisals';

    protected $fillable = [
        'review_cycle_id',
        'employment_period_id',
        'reviewer_user_id',
        'status',
        'final_score',
        'rating_scale_id',
        'probation_outcome',
        'employee_feedback',
        'manager_feedback',
        'acknowledged_at',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'final_score' => 'float',
            'acknowledged_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    public function reviewCycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'review_cycle_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    public function ratingScale(): BelongsTo
    {
        return $this->belongsTo(RatingScale::class, 'rating_scale_id');
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(Kpi::class, 'appraisal_id')->orderBy('id');
    }
}
