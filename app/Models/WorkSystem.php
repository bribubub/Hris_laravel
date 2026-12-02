<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkSystem extends Model
{
    protected $table = 'work_systems';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'weekly_working_minutes',
        'is_mon',
        'is_tue',
        'is_wed',
        'is_thu',
        'is_fri',
        'is_sat',
        'is_sun',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'weekly_working_minutes' => 'integer',
            'is_mon' => 'boolean',
            'is_tue' => 'boolean',
            'is_wed' => 'boolean',
            'is_thu' => 'boolean',
            'is_fri' => 'boolean',
            'is_sat' => 'boolean',
            'is_sun' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function isWorkingDayIso(int $isoDayOfWeek): bool
    {
        return match ($isoDayOfWeek) {
            1 => $this->is_mon,
            2 => $this->is_tue,
            3 => $this->is_wed,
            4 => $this->is_thu,
            5 => $this->is_fri,
            6 => $this->is_sat,
            7 => $this->is_sun,
            default => false,
        };
    }
}
