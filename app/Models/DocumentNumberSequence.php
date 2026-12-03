<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentNumberSequence extends Model
{
    protected $table = 'document_number_sequences';

    public const CREATED_AT = null;

    protected $fillable = [
        'company_id',
        'document_template_id',
        'seq_year',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'seq_year' => 'integer',
            'last_number' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'document_template_id');
    }
}
