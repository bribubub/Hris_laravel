<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only security log (no UPDATE or DELETE allowed).
 */
class LoginLog extends Model
{
    protected $table = 'login_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'email_attempted',
        'event_type',
        'ip_address',
        'user_agent',
        'failure_reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('login_logs is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('login_logs is append-only and cannot be deleted.');
        });
    }
}
