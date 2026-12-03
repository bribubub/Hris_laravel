<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerDiemRate extends Model
{
    protected $table = 'per_diem_rates';

    protected $fillable = [
        'company_id',
        'job_level_id',
        'trip_zone',
        'currency_code',
        'daily_rate',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'daily_rate' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function jobLevel(): BelongsTo
    {
        return $this->belongsTo(JobLevel::class, 'job_level_id');
    }
}
