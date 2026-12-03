<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPeriod extends Model
{
    protected $table = 'payroll_periods';

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'period_year',
        'period_month',
        'period_start_date',
        'period_end_date',
        'attendance_start_date',
        'attendance_end_date',
        'status',
        'closed_by',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'period_start_date' => 'date',
            'period_end_date' => 'date',
            'attendance_start_date' => 'date',
            'attendance_end_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PayrollRun::class, 'payroll_period_id')->orderByDesc('id');
    }
}
