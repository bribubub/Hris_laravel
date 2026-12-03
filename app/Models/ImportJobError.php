<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportJobError extends Model
{
    protected $table = 'import_job_errors';

    public $timestamps = false;

    protected $fillable = [
        'import_job_id',
        'source_row_number',
        'column_name',
        'error_message',
        'raw_row_json',
    ];

    protected function casts(): array
    {
        return [
            'source_row_number' => 'integer',
            'raw_row_json' => 'array',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class, 'import_job_id');
    }
}
