<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiDefinition extends Model
{
    protected $table = 'kpi_definitions';

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'description',
        'unit_id',
        'polarity',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'unit_id');
    }
}
