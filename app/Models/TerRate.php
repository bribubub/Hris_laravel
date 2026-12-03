<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TerRate extends Model
{
    protected $table = 'ter_rates';

    public $timestamps = false;

    protected $fillable = [
        'ter_category',
        'gross_min',
        'gross_max',
        'tax_rate',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'gross_min' => 'float',
            'gross_max' => 'float',
            'tax_rate' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
