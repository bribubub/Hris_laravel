<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceFlag extends Model
{
    protected $table = 'attendance_flags';

    public const UPDATED_AT = null;

    public const FLAG_LATE = 'LATE';
    public const FLAG_EARLY_OUT = 'EARLY_OUT';
    public const FLAG_OUT_OF_RADIUS = 'OUT_OF_RADIUS';
    public const FLAG_MISSING_CLOCK_OUT = 'MISSING_CLOCK_OUT';

    protected $fillable = [
        'attendance_id',
        'flag_code',
        'severity',
        'details',
        'is_resolved',
        'resolved_by',
        'resolved_at',
        'resolution_note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_resolved' => 'boolean',
            'resolved_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
