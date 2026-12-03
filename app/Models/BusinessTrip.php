<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessTrip extends Model
{
    protected $table = 'business_trips';

    protected $fillable = [
        'business_trip_request_id',
        'employment_period_id',
        'per_diem_rate_id',
        'trip_zone',
        'destination',
        'start_date',
        'end_date',
        'per_diem_daily_snapshot',
        'per_diem_snapshot_total',
        'cash_advance_amount',
        'status',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'per_diem_daily_snapshot' => 'float',
            'per_diem_snapshot_total' => 'float',
            'cash_advance_amount' => 'float',
            'settled_at' => 'datetime',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function perDiemRate(): BelongsTo
    {
        return $this->belongsTo(PerDiemRate::class, 'per_diem_rate_id');
    }
}
