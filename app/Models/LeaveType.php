<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveType extends Model
{
    protected $table = 'leave_types';

    protected $fillable = [
        'company_id',
        'code',
        'label_id',
        'label_en',
        'unit_id',
        'is_paid',
        'partial_allowed',
        'minimum_duration_minutes',
        'step_minutes',
        'deduct_from_leave_type_id',
        'annual_entitlement_minutes',
        'max_carry_over_minutes',
        'carry_over_expiry_months',
        'soft_limit_monthly_minutes',
        'hard_limit_monthly_minutes',
        'requires_attachment',
        'allow_unpaid_shortfall',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean',
            'partial_allowed' => 'boolean',
            'minimum_duration_minutes' => 'integer',
            'step_minutes' => 'integer',
            'annual_entitlement_minutes' => 'integer',
            'max_carry_over_minutes' => 'integer',
            'carry_over_expiry_months' => 'integer',
            'soft_limit_monthly_minutes' => 'integer',
            'hard_limit_monthly_minutes' => 'integer',
            'requires_attachment' => 'boolean',
            'allow_unpaid_shortfall' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function deductFromLeaveType(): BelongsTo
    {
        return $this->belongsTo(self::class, 'deduct_from_leave_type_id');
    }

    public function effectiveBalanceLeaveTypeId(): int
    {
        return (int) ($this->deduct_from_leave_type_id ?? $this->id);
    }
}
