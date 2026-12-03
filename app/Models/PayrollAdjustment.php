<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollAdjustment extends Model
{
    protected $table = 'payroll_adjustments';

    public const UPDATED_AT = null;

    protected $fillable = [
        'payroll_period_id',
        'payroll_run_id',
        'employment_period_id',
        'salary_component_id',
        'adjustment_type',
        'amount',
        'reason',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'approved_at' => 'datetime',
        ];
    }

    public function salaryComponent(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }
}
