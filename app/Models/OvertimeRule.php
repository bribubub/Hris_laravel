<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeRule extends Model
{
    protected $table = 'overtime_rules';

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'work_system_id',
        'day_type_id',
        'hour_from',
        'hour_to',
        'multiplier',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'hour_from' => 'integer',
            'hour_to' => 'integer',
            'multiplier' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function workSystem(): BelongsTo
    {
        return $this->belongsTo(WorkSystem::class, 'work_system_id');
    }

    public function dayType(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'day_type_id');
    }
}
