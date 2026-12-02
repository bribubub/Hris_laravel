<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TerminationType extends Model
{
    protected $table = 'termination_types';

    protected $fillable = [
        'code',
        'label_id',
        'label_en',
        'is_voluntary',
        'severance_rule_code',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_voluntary' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
