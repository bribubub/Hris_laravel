<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReimbursementBalance extends Model
{
    protected $table = 'reimbursement_balances';

    public const CREATED_AT = null;

    protected $fillable = [
        'employment_period_id',
        'reimbursement_type_id',
        'period_year',
        'limit_amount',
        'reserved_amount',
        'used_amount',
        'remaining_amount',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'limit_amount' => 'float',
            'reserved_amount' => 'float',
            'used_amount' => 'float',
            'remaining_amount' => 'float',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function reimbursementType(): BelongsTo
    {
        return $this->belongsTo(ReimbursementType::class, 'reimbursement_type_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ReimbursementBalanceTransaction::class, 'reimbursement_balance_id')->orderByDesc('id');
    }
}
