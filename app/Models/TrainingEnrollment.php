<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TrainingEnrollment extends Model
{
    protected $table = 'training_enrollments';

    public const UPDATED_AT = null;

    protected $fillable = [
        'training_id',
        'employment_period_id',
        'status',
        'score',
        'certification_id',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'completed_at' => 'date',
        ];
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class, 'training_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function certification(): BelongsTo
    {
        return $this->belongsTo(EmployeeCertification::class, 'certification_id');
    }

    public function bond(): HasOne
    {
        return $this->hasOne(TrainingBond::class, 'training_enrollment_id');
    }
}
