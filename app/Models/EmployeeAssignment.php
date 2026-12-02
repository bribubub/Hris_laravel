<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Effective-dated organizational placement (protected by active_period_id UNIQUE
 * and trigger trg_emp_assignments_no_overlap_bi).
 */
class EmployeeAssignment extends Model
{
    use SoftDeletes;

    protected $table = 'employee_assignments';

    /**
     * Never include STORED GENERATED column (active_period_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'employment_period_id',
        'branch_id',
        'department_id',
        'position_id',
        'manager_period_id',
        'effective_from',
        'effective_to',
        'assignment_reason',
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

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function managerPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'manager_period_id');
    }
}
