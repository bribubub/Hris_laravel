<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attendance extends Model
{
    protected $table = 'attendances';

    public const STATUS_AUTO_APPROVED = 'auto_approved';
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'employment_period_id',
        'work_date',
        'shift_id',
        'attendance_type_id',
        'clock_in_at',
        'clock_out_at',
        'clock_in_lat',
        'clock_in_lng',
        'clock_out_lat',
        'clock_out_lng',
        'matched_office_in_id',
        'distance_in_meters',
        'matched_office_out_id',
        'distance_out_meters',
        'selfie_in_file_id',
        'selfie_out_file_id',
        'is_offsite_in',
        'is_offsite_out',
        'late_minutes',
        'early_out_minutes',
        'worked_minutes',
        'approval_status',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'clock_in_lat' => 'float',
            'clock_in_lng' => 'float',
            'clock_out_lat' => 'float',
            'clock_out_lng' => 'float',
            'distance_in_meters' => 'integer',
            'distance_out_meters' => 'integer',
            'is_offsite_in' => 'boolean',
            'is_offsite_out' => 'boolean',
            'late_minutes' => 'integer',
            'early_out_minutes' => 'integer',
            'worked_minutes' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function attendanceType(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'attendance_type_id');
    }

    public function matchedOfficeIn(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'matched_office_in_id');
    }

    public function matchedOfficeOut(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'matched_office_out_id');
    }

    public function selfieInFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'selfie_in_file_id');
    }

    public function selfieOutFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'selfie_out_file_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(AttendanceAdjustment::class, 'attendance_id');
    }

    public function flags(): HasMany
    {
        return $this->hasMany(AttendanceFlag::class, 'attendance_id');
    }
}
