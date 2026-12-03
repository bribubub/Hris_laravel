<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeSalary extends Model
{
    protected $table = 'employee_salaries';

    /**
     * Never include STORED GENERATED column (active_period_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'employment_period_id',
        'effective_from',
        'effective_to',
        'change_reason',
        'approved_by',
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

    public function components(): HasMany
    {
        return $this->hasMany(EmployeeSalaryComponent::class, 'employee_salary_id');
    }
}
