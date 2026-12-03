<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pph21Bracket extends Model
{
    protected $table = 'pph21_brackets';

    public $timestamps = false;

    protected $fillable = [
        'bracket_order',
        'pkp_min',
        'pkp_max',
        'tax_rate',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'bracket_order' => 'integer',
            'pkp_min' => 'float',
            'pkp_max' => 'float',
            'tax_rate' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
