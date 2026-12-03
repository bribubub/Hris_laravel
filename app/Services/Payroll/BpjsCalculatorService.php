<?php

namespace App\Services\Payroll;

use App\Models\BpjsRate;

/**
 * Computes Indonesian BPJS Kesehatan (JKN) and BPJS Ketenagakerjaan (JHT, JP, JKK 5-tier, JKM)
 * using effective-dated `bpjs_rates` and branch/company JKK risk tier.
 */
final class BpjsCalculatorService
{
    /**
     * @return list<array{
     *     program_code: string,
     *     wage_base: float,
     *     employer_rate: float,
     *     employee_rate: float,
     *     employer_amount: float,
     *     employee_amount: float,
     *     employer_is_taxable: bool,
     *     employee_is_tax_deductible: bool
     * }>
     */
    public function calculate(
        float $fixedWageBase,
        int $jkkRiskLevel,
        string $effectiveDate,
        ?array $enrolledProgramCodes = null
    ): array {
        if ($fixedWageBase <= 0) {
            return [];
        }

        $programs = ['JKN', 'JHT', 'JP', 'JKK', 'JKM'];
        if ($enrolledProgramCodes !== null) {
            $allowed = array_map('strtoupper', $enrolledProgramCodes);
            $programs = array_values(array_intersect($programs, $allowed));
            if ($programs === []) {
                return [];
            }
        }

        $rates = BpjsRate::query()
            ->whereIn('bpjs_program_code', $programs)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function ($q) use ($effectiveDate): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $effectiveDate);
            })
            ->where(function ($q) use ($jkkRiskLevel): void {
                $q->whereNull('risk_level')->orWhere('risk_level', $jkkRiskLevel);
            })
            ->orderByDesc('effective_from')
            ->get()
            ->unique('bpjs_program_code');

        $results = [];

        foreach ($programs as $code) {
            /** @var BpjsRate|null $rate */
            $rate = $rates->firstWhere('bpjs_program_code', $code);
            if ($rate === null) {
                continue;
            }

            $base = $fixedWageBase;
            if ($rate->wage_cap_amount !== null && $base > (float) $rate->wage_cap_amount) {
                $base = (float) $rate->wage_cap_amount;
            }
            if ($rate->wage_floor_amount !== null && $base < (float) $rate->wage_floor_amount) {
                $base = (float) $rate->wage_floor_amount;
            }

            $employerAmt = round($base * (float) $rate->employer_rate, 2);
            $employeeAmt = round($base * (float) $rate->employee_rate, 2);

            $results[] = [
                'program_code' => $code,
                'wage_base' => $base,
                'employer_rate' => (float) $rate->employer_rate,
                'employee_rate' => (float) $rate->employee_rate,
                'employer_amount' => $employerAmt,
                'employee_amount' => $employeeAmt,
                // Per UU PPh: Employer JKN, JKK, JKM add to monthly taxable gross; JHT & JP do not
                'employer_is_taxable' => in_array($code, ['JKN', 'JKK', 'JKM'], true),
                // Per UU PPh: Employee JHT & JP reduce annual net income for 1721-A1
                'employee_is_tax_deductible' => in_array($code, ['JHT', 'JP'], true),
            ];
        }

        return $results;
    }
}
