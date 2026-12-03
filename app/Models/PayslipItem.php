<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayslipItem extends Model
{
    protected $table = 'payslip_items';

    public $timestamps = false;

    protected $fillable = [
        'payslip_id',
        'salary_component_id',
        'item_code',
        'item_name',
        'item_type',
        'quantity',
        'rate_snapshot',
        'amount',
        'is_taxable',
        'is_non_cash',
        'is_employer_paid',
        'source_table',
        'source_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'rate_snapshot' => 'float',
            'amount' => 'float',
            'is_taxable' => 'boolean',
            'is_non_cash' => 'boolean',
            'is_employer_paid' => 'boolean',
        ];
    }
}
