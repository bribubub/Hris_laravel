<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeShift extends Model
{
    protected $table = 'employee_shifts';

    /**
     * Never include STORED GENERATED column (active_period_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'employment_period_id',
        'work_system_id',
        'shift_id',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function workSystem(): BelongsTo
    {
        return $this->belongsTo(WorkSystem::class, 'work_system_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }
}
