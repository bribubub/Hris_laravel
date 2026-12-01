<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only operational audit trail.
 */
class AuditLog extends Model
{
    protected $table = 'audit_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'actor_user_id',
        'action',
        'entity_table',
        'entity_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('audit_logs is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('audit_logs is append-only and cannot be deleted.');
        });
    }
}
