<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveRequest extends Model
{
    protected $table = 'leave_requests';

    protected $primaryKey = 'request_id';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'request_type_code',
        'leave_type_id',
        'start_date',
        'end_date',
        'is_partial_day',
        'minutes_per_day',
        'total_minutes',
        'unpaid_shortfall_minutes',
        'limit_breach_level',
        'override_by',
        'override_reason',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_partial_day' => 'boolean',
            'minutes_per_day' => 'integer',
            'total_minutes' => 'integer',
            'unpaid_shortfall_minutes' => 'integer',
        ];
    }

    public function parentRequest(): BelongsTo
    {
        return $this->belongsTo(HrRequest::class, 'request_id');
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function days(): HasMany
    {
        return $this->hasMany(LeaveRequestDay::class, 'leave_request_id', 'request_id')->orderBy('work_date');
    }
}
