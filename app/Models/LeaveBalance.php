<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveBalance extends Model
{
    protected $table = 'leave_balances';

    public const CREATED_AT = null;

    protected $fillable = [
        'employment_period_id',
        'leave_type_id',
        'period_year',
        'valid_from',
        'expires_at',
        'entitled_minutes',
        'carried_over_minutes',
        'reserved_minutes',
        'used_minutes',
        'balance_minutes',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'valid_from' => 'date',
            'expires_at' => 'date',
            'entitled_minutes' => 'integer',
            'carried_over_minutes' => 'integer',
            'reserved_minutes' => 'integer',
            'used_minutes' => 'integer',
            'balance_minutes' => 'integer',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(LeaveBalanceTransaction::class, 'leave_balance_id')->orderByDesc('id');
    }
}
