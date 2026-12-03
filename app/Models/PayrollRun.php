<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PayrollRun extends Model
{
    protected $table = 'payroll_runs';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_CALCULATED = 'calculated';
    public const STATUS_FINALIZED = 'finalized';
    public const STATUS_PAID = 'paid';
    public const STATUS_VOID = 'void';

    protected $fillable = [
        'public_id',
        'payroll_period_id',
        'run_code',
        'run_type',
        'pay_date',
        'status',
        'calculated_by',
        'calculated_at',
        'finalized_by',
        'finalized_at',
        'paid_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $run): void {
            if (empty($run->public_id)) {
                $run->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'pay_date' => 'date',
            'calculated_at' => 'datetime',
            'finalized_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'payroll_run_id');
    }
}
