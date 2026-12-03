<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinalSettlement extends Model
{
    protected $table = 'final_settlements';

    protected $fillable = [
        'termination_id',
        'employment_period_id',
        'payroll_run_id',
        'tenure_years_snapshot',
        'total_entitlements',
        'total_deductions',
        'pph21_final_severance',
        'net_settlement_amount',
        'status',
        'approved_by',
        'approved_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'tenure_years_snapshot' => 'float',
            'total_entitlements' => 'float',
            'total_deductions' => 'float',
            'pph21_final_severance' => 'float',
            'net_settlement_amount' => 'float',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function termination(): BelongsTo
    {
        return $this->belongsTo(Termination::class, 'termination_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FinalSettlementItem::class, 'final_settlement_id')->orderBy('id');
    }
}
