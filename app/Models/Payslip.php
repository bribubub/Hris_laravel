<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Payslip extends Model
{
    protected $table = 'payslips';

    public const UPDATED_AT = null;

    protected $fillable = [
        'public_id',
        'payroll_run_id',
        'employment_period_id',
        'working_days_count',
        'attended_days_count',
        'tax_method_snapshot',
        'ptkp_code_snapshot',
        'gross_earnings',
        'total_non_cash_benefits',
        'total_employer_contributions',
        'total_deductions',
        'pph21_amount',
        'net_take_home_pay',
        'is_locked',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $slip): void {
            if (empty($slip->public_id)) {
                $slip->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'working_days_count' => 'integer',
            'attended_days_count' => 'integer',
            'gross_earnings' => 'float',
            'total_non_cash_benefits' => 'float',
            'total_employer_contributions' => 'float',
            'total_deductions' => 'float',
            'pph21_amount' => 'float',
            'net_take_home_pay' => 'float',
            'is_locked' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayslipItem::class, 'payslip_id');
    }

    public function pph21Monthly(): HasOne
    {
        return $this->hasOne(Pph21Monthly::class, 'payslip_id');
    }
}
