<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Private object/local storage metadata (HRIS v2.0 `files` table).
 */
class StoredFile extends Model
{
    use SoftDeletes;

    protected $table = 'files';

    public const UPDATED_AT = null;

    protected $fillable = [
        'public_id',
        'company_id',
        'uploaded_by',
        'category',
        'original_name',
        'storage_key',
        'mime_type',
        'size_bytes',
        'checksum_sha256',
        'retention_until',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $file): void {
            if (empty($file->public_id)) {
                $file->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'retention_until' => 'date',
            'created_at' => 'datetime',
            'deleted_at' => 'datetime',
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

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
