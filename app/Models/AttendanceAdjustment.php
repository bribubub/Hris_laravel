<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceAdjustment extends Model
{
    protected $table = 'attendance_adjustments';

    public const UPDATED_AT = null;

    protected $fillable = [
        'attendance_id',
        'correction_request_id',
        'old_clock_in_at',
        'new_clock_in_at',
        'old_clock_out_at',
        'new_clock_out_at',
        'reason',
        'adjusted_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_clock_in_at' => 'datetime',
            'new_clock_in_at' => 'datetime',
            'old_clock_out_at' => 'datetime',
            'new_clock_out_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }

    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
}
