<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ImportJob extends Model
{
    protected $table = 'import_jobs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'public_id',
        'company_id',
        'import_type',
        'file_id',
        'status',
        'total_rows',
        'processed_rows',
        'failed_rows',
        'created_by',
        'started_at',
        'finished_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $job): void {
            if (empty($job->public_id)) {
                $job->public_id = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'failed_rows' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportJobError::class, 'import_job_id')->orderBy('source_row_number');
    }
}
