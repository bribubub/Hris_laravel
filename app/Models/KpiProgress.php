<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiProgress extends Model
{
    protected $table = 'kpi_progress';

    public const UPDATED_AT = null;

    protected $fillable = [
        'kpi_id',
        'recorded_at',
        'progress_value',
        'notes',
        'evidence_file_id',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'date',
            'progress_value' => 'float',
        ];
    }

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(Kpi::class, 'kpi_id');
    }

    public function evidenceFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
