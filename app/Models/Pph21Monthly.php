<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pph21Monthly extends Model
{
    protected $table = 'pph21_monthly';

    public const UPDATED_AT = null;

    protected $fillable = [
        'payslip_id',
        'employment_period_id',
        'tax_year',
        'tax_month',
        'ptkp_value_id',
        'tax_method',
        'ter_category',
        'gross_taxable_income',
        'tax_allowance_gross_up',
        'ter_rate_snapshot',
        'pph21_calculated',
        'is_final_tax_period',
    ];

    protected function casts(): array
    {
        return [
            'tax_year' => 'integer',
            'tax_month' => 'integer',
            'gross_taxable_income' => 'float',
            'tax_allowance_gross_up' => 'float',
            'ter_rate_snapshot' => 'float',
            'pph21_calculated' => 'float',
            'is_final_tax_period' => 'boolean',
        ];
    }

    public function ptkpValue(): BelongsTo
    {
        return $this->belongsTo(PtkpValue::class, 'ptkp_value_id');
    }
}
