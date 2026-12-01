<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only sensitive data access log (UU PDP compliance).
 */
class AccessLog extends Model
{
    protected $table = 'access_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'user_id',
        'resource_type',
        'resource_id',
        'action',
        'ip_address',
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
            throw new LogicException('access_logs is append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException('access_logs is append-only and cannot be deleted.');
        });
    }
}
