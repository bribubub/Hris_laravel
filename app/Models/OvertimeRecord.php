<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeRecord extends Model
{
    protected $table = 'overtime_records';

    public const UPDATED_AT = null;

    protected $fillable = [
        'employment_period_id',
        'overtime_request_id',
        'attendance_id',
        'work_date',
        'day_type_id',
        'actual_minutes',
        'payable_minutes',
        'hourly_wage_snapshot',
        'multiplier_breakdown_json',
        'calculated_amount',
        'is_paid',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'actual_minutes' => 'integer',
            'payable_minutes' => 'integer',
            'hourly_wage_snapshot' => 'float',
            'multiplier_breakdown_json' => 'array',
            'calculated_amount' => 'float',
            'is_paid' => 'boolean',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function dayType(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'day_type_id');
    }
}
