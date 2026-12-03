<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PtkpValue extends Model
{
    protected $table = 'ptkp_values';

    public $timestamps = false;

    protected $fillable = [
        'ptkp_status_id',
        'code',
        'ter_category',
        'annual_amount',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'annual_amount' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }
}
