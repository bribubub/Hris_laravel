<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalaryComponent extends Model
{
    protected $table = 'employee_salary_components';

    public const UPDATED_AT = null;

    protected $fillable = [
        'employee_salary_id',
        'salary_component_id',
        'amount',
        'rate_percentage',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'rate_percentage' => 'float',
        ];
    }

    public function salaryHeader(): BelongsTo
    {
        return $this->belongsTo(EmployeeSalary::class, 'employee_salary_id');
    }

    public function salaryComponent(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }
}
