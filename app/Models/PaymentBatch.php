<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PaymentBatch extends Model
{
    protected $table = 'payment_batches';

    public const UPDATED_AT = null;

    protected $fillable = [
        'public_id',
        'company_id',
        'payroll_run_id',
        'batch_number',
        'batch_type',
        'source_bank_id',
        'total_amount',
        'total_items',
        'status',
        'export_file_id',
        'created_by',
        'processed_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $batch): void {
            if (empty($batch->public_id)) {
                $batch->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'total_amount' => 'float',
            'total_items' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function exportFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'export_file_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentBatchItem::class, 'payment_batch_id');
    }
}
