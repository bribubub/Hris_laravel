<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Immutable minute-based leave ledger (`leave_balance_transactions`).
 */
class LeaveBalanceTransaction extends Model
{
    protected $table = 'leave_balance_transactions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'leave_balance_id',
        'leave_request_id',
        'transaction_type',
        'delta_minutes',
        'balance_after_minutes',
        'notes',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'delta_minutes' => 'integer',
            'balance_after_minutes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('leave_balance_transactions is immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('leave_balance_transactions is immutable.');
        });
    }

    public function leaveBalance(): BelongsTo
    {
        return $this->belongsTo(LeaveBalance::class, 'leave_balance_id');
    }
}
