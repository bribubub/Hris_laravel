<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrectionRequest extends Model
{
    protected $table = 'attendance_correction_requests';

    protected $primaryKey = 'request_id';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'request_type_code',
        'attendance_id',
        'work_date',
        'requested_clock_in_at',
        'requested_clock_out_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'requested_clock_in_at' => 'datetime',
            'requested_clock_out_at' => 'datetime',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }
}
