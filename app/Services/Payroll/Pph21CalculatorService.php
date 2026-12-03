<?php

namespace App\Services\Payroll;

use App\Models\EmploymentPeriod;
use App\Models\PayslipItem;
use App\Models\Pph21Annual;
use App\Models\Pph21Bracket;
use App\Models\Pph21Monthly;
use App\Models\PtkpValue;
use App\Models\TerRate;

/**
 * Indonesian PPh 21 Calculator compliant with PP 58/2023 (TER A/B/C) and UU HPP (Pasal 17):
 * - Supports gross, gross_up (iterative convergence), and net tax methods
 * - Generates Masa Pajak Terakhir (1721-A1) annual recalculation
 */
final class Pph21CalculatorService
{
    public function lookupTerRate(string $terCategory, float $grossTaxableIncome, string $effectiveDate): float
    {
        if ($grossTaxableIncome <= 0) {
            return 0.0;
        }

        $roundedGross = floor($grossTaxableIncome);

        $rate = TerRate::query()
            ->where('ter_category', $terCategory)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function ($q) use ($effectiveDate): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $effectiveDate);
            })
            ->where('gross_min', '<=', $roundedGross)
            ->where(function ($q) use ($roundedGross): void {
                $q->whereNull('gross_max')->orWhere('gross_max', '>=', $roundedGross);
            })
            ->orderByDesc('effective_from')
            ->value('tax_rate');

        return $rate !== null ? (float) $rate : 0.0;
    }

    /**
     * Calculate monthly PPh 21 using PP 58/2023 TER tables.
     *
     * @return array{
     *     ter_rate: float,
     *     tax_allowance_gross_up: float,
     *     pph21_amount: float,
     *     final_taxable_gross: float
     * }
     */
    public function calculateMonthlyTer(
        float $baseTaxableGross,
        PtkpValue $ptkp,
        string $taxMethod,
        string $effectiveDate,
    ): array {
        if ($baseTaxableGross <= 0) {
            return [
                'ter_rate' => 0.0,
                'tax_allowance_gross_up' => 0.0,
                'pph21_amount' => 0.0,
                'final_taxable_gross' => 0.0,
            ];
        }

        if ($taxMethod === 'gross_up') {
            $allowance = 0.0;
            $terRate = 0.0;

            // Fixed-point iteration with bracket jump convergence
            for ($i = 0; $i < 25; $i++) {
                $gross = $baseTaxableGross + $allowance;
                $terRate = $this->lookupTerRate($ptkp->ter_category, $gross, $effectiveDate);

                if ($terRate <= 0.0) {
                    $allowance = 0.0;
                    break;
                }

                // Closed-form exact gross-up within current bracket: allowance = base * r / (1 - r)
                $nextAllowance = floor(($baseTaxableGross * $terRate) / (1.0 - $terRate));
                $verifyRate = $this->lookupTerRate($ptkp->ter_category, $baseTaxableGross + $nextAllowance, $effectiveDate);

                if (abs($verifyRate - $terRate) < 0.00001) {
                    $allowance = $nextAllowance;
                    $terRate = $verifyRate;
                    break;
                }

                // Bracket jumped upward -> step into next bracket and converge
                $allowance = floor(($baseTaxableGross * $verifyRate) / (1.0 - $verifyRate));
                $terRate = $verifyRate;
            }

            $finalGross = round($baseTaxableGross + $allowance, 2);
            $pph21 = floor($finalGross * $terRate);

            return [
                'ter_rate' => $terRate,
                'tax_allowance_gross_up' => $pph21,
                'pph21_amount' => $pph21,
                'final_taxable_gross' => round($baseTaxableGross + $pph21, 2),
            ];
        }

        // Standard `gross` or `net` (for `net`, company absorbs the tax without grossing up)
        $terRate = $this->lookupTerRate($ptkp->ter_category, $baseTaxableGross, $effectiveDate);
        $pph21 = floor($baseTaxableGross * $terRate);

        return [
            'ter_rate' => $terRate,
            'tax_allowance_gross_up' => 0.0,
            'pph21_amount' => $pph21,
            'final_taxable_gross' => round($baseTaxableGross, 2),
        ];
    }

    /**
     * Progressive Pasal 17 UU HPP annual tax calculation (PKP rounded down to nearest Rp 1,000).
     */
    public function calculateAnnualProgressive(float $netMinusPtkp, string $effectiveDate): array
    {
        $pkpRounded = $netMinusPtkp > 0 ? floor($netMinusPtkp / 1000) * 1000 : 0.0;

        if ($pkpRounded <= 0) {
            return ['pkp_rounded' => 0.0, 'annual_pph21' => 0.0];
        }

        $brackets = Pph21Bracket::query()
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function ($q) use ($effectiveDate): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $effectiveDate);
            })
            ->orderBy('bracket_order')
            ->get();

        $remaining = $pkpRounded;
        $taxDue = 0.0;

        foreach ($brackets as $bracket) {
            if ($remaining <= 0) {
                break;
            }

            $lower = $bracket->bracket_order === 1 ? 0.0 : floor((float) $bracket->pkp_min);
            $upper = $bracket->pkp_max !== null ? (float) $bracket->pkp_max : null;
            $sliceWidth = $upper !== null ? max(0.0, $upper - $lower) : $remaining;

            $taxableInSlice = min($remaining, $sliceWidth);
            $taxDue += $taxableInSlice * (float) $bracket->tax_rate;
            $remaining -= $taxableInSlice;
        }

        return [
            'pkp_rounded' => $pkpRounded,
            'annual_pph21' => floor($taxDue),
        ];
    }

    /**
     * Generate or update Bukti Potong 1721-A1 annual recalculation for an employment period & tax year.
     */
    public function generateAnnual1721A1(EmploymentPeriod $period, int $taxYear): Pph21Annual
    {
        $monthlyRows = Pph21Monthly::query()
            ->where('employment_period_id', $period->id)
            ->where('tax_year', $taxYear)
            ->orderBy('tax_month')
            ->get();

        $monthsWorked = max(1, min(12, $monthlyRows->pluck('tax_month')->unique()->count()));
        $annualGross = round((float) $monthlyRows->sum('gross_taxable_income'), 2);
        $withheldJanNov = round((float) $monthlyRows->where('tax_month', '<', 12)->sum('pph21_calculated'), 2);

        $payslipIds = $monthlyRows->pluck('payslip_id')->all();
        $annualJhtJpEmployee = empty($payslipIds)
            ? 0.0
            : round((float) PayslipItem::query()
                ->whereIn('payslip_id', $payslipIds)
                ->where('item_type', 'deduction')
                ->whereIn('item_code', ['BPJS_JHT_EMP', 'BPJS_JP_EMP'])
                ->sum('amount'), 2);

        // Biaya Jabatan: 5% of annual gross, capped at Rp 500,000/month (max Rp 6,000,000/year)
        $biayaJabatan = round(min($annualGross * 0.05, 500000.0 * $monthsWorked, 6000000.0), 2);
        $netAnnual = max(0.0, round($annualGross - $biayaJabatan - $annualJhtJpEmployee, 2));

        $ptkpId = $monthlyRows->last()?->ptkp_value_id
            ?? PtkpValue::query()->where('code', 'TK/0')->value('id');
        $ptkp = PtkpValue::query()->findOrFail($ptkpId);

        $prog = $this->calculateAnnualProgressive($netAnnual - (float) $ptkp->annual_amount, "{$taxYear}-12-31");
        $finalAdjustment = round($prog['annual_pph21'] - $withheldJanNov, 2);

        return Pph21Annual::query()->updateOrCreate(
            [
                'employment_period_id' => $period->id,
                'tax_year' => $taxYear,
            ],
            [
                'company_id' => $period->company_id,
                'ptkp_value_id' => $ptkp->id,
                'months_worked' => $monthsWorked,
                'annual_gross_income' => $annualGross,
                'biaya_jabatan' => $biayaJabatan,
                'annual_jht_jp_employee' => $annualJhtJpEmployee,
                'net_annual_income' => $netAnnual,
                'ptkp_amount_snapshot' => $ptkp->annual_amount,
                'pkp_rounded' => $prog['pkp_rounded'],
                'annual_pph21_due' => $prog['annual_pph21'],
                'pph21_withheld_jan_nov' => $withheldJanNov,
                'pph21_final_period_adjustment' => $finalAdjustment,
                'bukti_potong_number' => sprintf('1721-A1-%d-%s', $taxYear, $period->employee_number),
                'generated_at' => now(),
            ]
        );
    }
}
