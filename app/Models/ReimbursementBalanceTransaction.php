<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Immutable reimbursement balance ledger (`reimbursement_balance_transactions`).
 */
class ReimbursementBalanceTransaction extends Model
{
    protected $table = 'reimbursement_balance_transactions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'reimbursement_balance_id',
        'reimbursement_request_id',
        'transaction_type',
        'delta_amount',
        'balance_after_amount',
        'notes',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'delta_amount' => 'float',
            'balance_after_amount' => 'float',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('reimbursement_balance_transactions is immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('reimbursement_balance_transactions is immutable.');
        });
    }
}
