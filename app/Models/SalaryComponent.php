<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryComponent extends Model
{
    protected $table = 'salary_components';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'component_type',
        'calc_type',
        'is_fixed_wage',
        'is_taxable',
        'is_benefit_in_kind',
        'is_non_cash',
        'is_employer_paid',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_fixed_wage' => 'boolean',
            'is_taxable' => 'boolean',
            'is_benefit_in_kind' => 'boolean',
            'is_non_cash' => 'boolean',
            'is_employer_paid' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
