<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    protected $table = 'loans';

    protected $fillable = [
        'employment_period_id',
        'loan_request_id',
        'loan_number',
        'principal_amount',
        'interest_rate',
        'total_payable',
        'remaining_balance',
        'tenor_months',
        'start_deduction_month',
        'status',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'principal_amount' => 'float',
            'interest_rate' => 'float',
            'total_payable' => 'float',
            'remaining_balance' => 'float',
            'tenor_months' => 'integer',
            'start_deduction_month' => 'date',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class, 'loan_id')->orderBy('installment_no');
    }
}
