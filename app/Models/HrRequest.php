<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Unified parent request header (`requests` table) with composite key `(id, request_type_code)`.
 */
class HrRequest extends Model
{
    protected $table = 'requests';

    protected $fillable = [
        'public_id',
        'company_id',
        'employment_period_id',
        'request_type_code',
        'request_number',
        'status_id',
        'submitted_by',
        'submitted_at',
        'finalized_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $req): void {
            if (empty($req->public_id)) {
                $req->public_id = (string) Str::uuid();
            }
            if (empty($req->submitted_at)) {
                $req->submitted_at = now();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'status_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'request_id')->orderBy('step_order');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(RequestComment::class, 'request_id')->orderBy('created_at');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RequestAttachment::class, 'request_id');
    }

    public function leaveRequest(): HasOne
    {
        return $this->hasOne(LeaveRequest::class, 'request_id');
    }

    public function overtimeRequest(): HasOne
    {
        return $this->hasOne(OvertimeRequest::class, 'request_id');
    }

    public function attendanceCorrectionRequest(): HasOne
    {
        return $this->hasOne(AttendanceCorrectionRequest::class, 'request_id');
    }

    public function shiftChangeRequest(): HasOne
    {
        return $this->hasOne(ShiftChangeRequest::class, 'request_id');
    }

    public function wfhRequest(): HasOne
    {
        return $this->hasOne(WfhRequest::class, 'request_id');
    }

    public function reimbursementRequest(): HasOne
    {
        return $this->hasOne(ReimbursementRequest::class, 'request_id');
    }

    public function businessTripRequest(): HasOne
    {
        return $this->hasOne(BusinessTripRequest::class, 'request_id');
    }
}
