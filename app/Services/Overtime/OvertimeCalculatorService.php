<?php

namespace App\Services\Overtime;

use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\Holiday;
use App\Models\LookupValue;
use App\Models\OvertimeRule;
use App\Models\WorkSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Progressive Overtime Pay Calculator compliant with PP 35/2021 (1/173 monthly fixed wage).
 */
final class OvertimeCalculatorService
{
    public function resolveDayType(EmploymentPeriod $period, string $workDate): LookupValue
    {
        $branchId = $period->activeAssignment()->value('branch_id');

        $isHoliday = Holiday::query()
            ->where('company_id', $period->company_id)
            ->whereDate('holiday_date', $workDate)
            ->where(function ($q) use ($branchId): void {
                $q->whereNull('branch_id');
                if ($branchId) {
                    $q->orWhere('branch_id', $branchId);
                }
            })
            ->exists();

        if ($isHoliday) {
            return LookupValue::query()->where('category', 'day_type')->where('code', 'HOLIDAY')->firstOrFail();
        }

        $ws = $this->resolveWorkSystem($period, $workDate);
        $isoDay = Carbon::parse($workDate)->dayOfWeekIso;
        $isWorkday = $ws ? $ws->isWorkingDayIso($isoDay) : ($isoDay <= 5);

        $code = $isWorkday ? 'WORKDAY' : 'WEEKEND';

        return LookupValue::query()->where('category', 'day_type')->where('code', $code)->firstOrFail();
    }

    public function resolveWorkSystem(EmploymentPeriod $period, string $workDate): ?WorkSystem
    {
        $empShift = EmployeeShift::query()
            ->with('workSystem')
            ->where('employment_period_id', $period->id)
            ->whereDate('effective_from', '<=', $workDate)
            ->where(function ($q) use ($workDate): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $workDate);
            })
            ->orderByDesc('effective_from')
            ->first();

        if ($empShift?->workSystem) {
            return $empShift->workSystem;
        }

        return WorkSystem::query()
            ->where('company_id', $period->company_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * Resolve fixed monthly wage from active `employee_salaries` + `employee_salary_components` (if seeded)
     * or accept an explicit monthly wage override.
     */
    public function resolveMonthlyFixedWage(EmploymentPeriod $period, string $workDate, ?float $overrideWage = null): float
    {
        if ($overrideWage !== null && $overrideWage >= 0) {
            return $overrideWage;
        }

        $salaryId = DB::table('employee_salaries')
            ->where('employment_period_id', $period->id)
            ->whereNull('deleted_at')
            ->whereDate('effective_from', '<=', $workDate)
            ->where(function ($q) use ($workDate): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $workDate);
            })
            ->orderByDesc('effective_from')
            ->value('id');

        if (! $salaryId) {
            return 0.0;
        }

        return (float) DB::table('employee_salary_components as esc')
            ->join('salary_components as sc', 'sc.id', '=', 'esc.salary_component_id')
            ->where('esc.employee_salary_id', $salaryId)
            ->where('sc.is_fixed_wage', 1)
            ->sum('esc.amount');
    }

    /**
     * Calculate progressive overtime breakdown and rupiah total per PP 35/2021.
     *
     * @return array{day_type_id: int, hourly_wage: float, breakdown: list<array<string, mixed>>, calculated_amount: float}
     */
    public function calculate(
        EmploymentPeriod $period,
        string $workDate,
        int $payableMinutes,
        ?float $monthlyFixedWageOverride = null,
    ): array {
        $dayType = $this->resolveDayType($period, $workDate);
        $workSystem = $this->resolveWorkSystem($period, $workDate);
        $monthlyWage = $this->resolveMonthlyFixedWage($period, $workDate, $monthlyFixedWageOverride);
        $hourlyWage = round($monthlyWage / 173, 2);

        $rules = OvertimeRule::query()
            ->where('company_id', $period->company_id)
            ->when($workSystem, fn ($q) => $q->where('work_system_id', $workSystem->id))
            ->where('day_type_id', $dayType->id)
            ->whereDate('effective_from', '<=', $workDate)
            ->where(function ($q) use ($workDate): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $workDate);
            })
            ->orderBy('hour_from')
            ->get();

        $remainingMinutes = max(0, $payableMinutes);
        $currentHour = 1;
        $breakdown = [];
        $totalAmount = 0.0;

        while ($remainingMinutes > 0) {
            $chunkMinutes = min(60, $remainingMinutes);
            $matchedRule = $rules->first(
                fn (OvertimeRule $r) => $currentHour >= $r->hour_from && $currentHour <= $r->hour_to
            ) ?? $rules->last();

            $multiplier = $matchedRule ? (float) $matchedRule->multiplier : 1.5;
            $hoursFraction = $chunkMinutes / 60;
            $amount = round($hourlyWage * $multiplier * $hoursFraction, 2);

            $breakdown[] = [
                'hour' => $currentHour,
                'minutes' => $chunkMinutes,
                'multiplier' => $multiplier,
                'amount' => $amount,
            ];

            $totalAmount += $amount;
            $remainingMinutes -= $chunkMinutes;
            $currentHour++;
        }

        return [
            'day_type_id' => $dayType->id,
            'hourly_wage' => $hourlyWage,
            'breakdown' => $breakdown,
            'calculated_amount' => round($totalAmount, 2),
        ];
    }
}
