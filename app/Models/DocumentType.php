<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentType extends Model
{
    protected $table = 'document_types';

    protected $fillable = [
        'code',
        'label_id',
        'label_en',
        'is_mandatory',
        'has_expiry',
        'retention_months',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_mandatory' => 'boolean',
            'has_expiry' => 'boolean',
            'retention_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
