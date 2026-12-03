<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BpjsRate extends Model
{
    protected $table = 'bpjs_rates';

    public $timestamps = false;

    protected $fillable = [
        'bpjs_program_code',
        'risk_level',
        'employer_rate',
        'employee_rate',
        'wage_cap_amount',
        'wage_floor_amount',
        'effective_from',
        'effective_to',
        'regulation_ref',
    ];

    protected function casts(): array
    {
        return [
            'risk_level' => 'integer',
            'employer_rate' => 'float',
            'employee_rate' => 'float',
            'wage_cap_amount' => 'float',
            'wage_floor_amount' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
