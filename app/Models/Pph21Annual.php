<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pph21Annual extends Model
{
    protected $table = 'pph21_annual';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'employment_period_id',
        'tax_year',
        'ptkp_value_id',
        'months_worked',
        'annual_gross_income',
        'biaya_jabatan',
        'annual_jht_jp_employee',
        'net_annual_income',
        'ptkp_amount_snapshot',
        'pkp_rounded',
        'annual_pph21_due',
        'pph21_withheld_jan_nov',
        'pph21_final_period_adjustment',
        'bukti_potong_number',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'tax_year' => 'integer',
            'months_worked' => 'integer',
            'annual_gross_income' => 'float',
            'biaya_jabatan' => 'float',
            'annual_jht_jp_employee' => 'float',
            'net_annual_income' => 'float',
            'ptkp_amount_snapshot' => 'float',
            'pkp_rounded' => 'float',
            'annual_pph21_due' => 'float',
            'pph21_withheld_jan_nov' => 'float',
            'pph21_final_period_adjustment' => 'float',
            'generated_at' => 'datetime',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function ptkpValue(): BelongsTo
    {
        return $this->belongsTo(PtkpValue::class, 'ptkp_value_id');
    }
}
