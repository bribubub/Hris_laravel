<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeChecklist extends Model
{
    protected $table = 'employee_checklists';

    public const UPDATED_AT = null;

    protected $fillable = [
        'employment_period_id',
        'termination_id',
        'template_id',
        'stage',
        'title',
        'is_blocking',
        'status',
        'due_date',
        'completed_by',
        'completed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_blocking' => 'boolean',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function termination(): BelongsTo
    {
        return $this->belongsTo(Termination::class, 'termination_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(LifecycleChecklistTemplate::class, 'template_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
