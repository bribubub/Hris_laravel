<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Termination extends Model
{
    protected $table = 'terminations';

    protected $fillable = [
        'employment_period_id',
        'termination_type_id',
        'resignation_request_id',
        'notice_date',
        'effective_termination_date',
        'reason',
        'is_eligible_for_rehire',
        'clearance_status',
        'exit_interview_notes',
        'decree_file_id',
        'processed_by',
    ];

    protected function casts(): array
    {
        return [
            'notice_date' => 'date',
            'effective_termination_date' => 'date',
            'is_eligible_for_rehire' => 'boolean',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function terminationType(): BelongsTo
    {
        return $this->belongsTo(TerminationType::class, 'termination_type_id');
    }

    public function decreeFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'decree_file_id');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(EmployeeChecklist::class, 'termination_id')->orderBy('id');
    }

    public function finalSettlement(): HasOne
    {
        return $this->hasOne(FinalSettlement::class, 'termination_id');
    }
}
