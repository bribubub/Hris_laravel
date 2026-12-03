<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingBond extends Model
{
    protected $table = 'training_bonds';

    public const UPDATED_AT = null;

    protected $fillable = [
        'training_enrollment_id',
        'employment_period_id',
        'bond_start_date',
        'bond_end_date',
        'total_penalty_amount',
        'is_prorated',
        'agreement_file_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'bond_start_date' => 'date',
            'bond_end_date' => 'date',
            'total_penalty_amount' => 'float',
            'is_prorated' => 'boolean',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(TrainingEnrollment::class, 'training_enrollment_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function agreementFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'agreement_file_id');
    }
}
