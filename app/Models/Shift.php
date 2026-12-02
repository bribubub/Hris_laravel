<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shift extends Model
{
    protected $table = 'shifts';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'start_time',
        'end_time',
        'break_start_time',
        'break_end_time',
        'working_minutes',
        'grace_minutes',
        'is_overnight',
        'is_flexible',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'working_minutes' => 'integer',
            'grace_minutes' => 'integer',
            'is_overnight' => 'boolean',
            'is_flexible' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
