<?php

namespace App\Services\Payroll;

use App\Models\Attendance;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeBpjs;
use App\Models\EmployeeSalary;
use App\Models\EmployeeTaxProfile;
use App\Models\EmploymentPeriod;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\OvertimeRecord;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipItem;
use App\Models\Pph21Monthly;
use App\Models\PtkpValue;
use App\Models\ReimbursementRequest;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Security\PiiCipher;
use App\Services\Security\SecurityLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Multi-Batch Payroll Calculation, Finalization & Bank Transfer Batch Service (Modul 9).
 */
final class PayrollEngineService
{
    public function __construct(
        private readonly BpjsCalculatorService $bpjsCalculator,
        private readonly Pph21CalculatorService $pph21Calculator,
        private readonly AttendanceService $attendanceService,
        private readonly PiiCipher $piiCipher,
        private readonly SecurityLogger $securityLogger,
    ) {}

    /**
     * Calculate (or recalculate) all payslips for a draft/calculated payroll_run.
     */
    public function calculateRun(PayrollRun $run, User $actor): PayrollRun
    {
        if (in_array($run->status, [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID, PayrollRun::STATUS_VOID], true)) {
            throw ValidationException::withMessages([
                'run' => 'Payroll run yang sudah difinalisasi atau dibayar bersifat immutable dan tidak dapat dihitung ulang.',
            ]);
        }

        return DB::transaction(function () use ($run, $actor): PayrollRun {
            $run->load('period.company');
            $period = $run->period;
            $company = $period->company;
            $asOfDate = $period->period_end_date->toDateString();
            $dueMonth = Carbon::create($period->period_year, $period->period_month, 1)->toDateString();

            // Clear previous draft/calculated slips safely before recomputing
            $oldSlipIds = Payslip::query()->where('payroll_run_id', $run->id)->pluck('id')->all();
            if (! empty($oldSlipIds)) {
                Pph21Monthly::query()->whereIn('payslip_id', $oldSlipIds)->delete();
                PayslipItem::query()->whereIn('payslip_id', $oldSlipIds)->delete();
                Payslip::query()->whereIn('id', $oldSlipIds)->delete();
            }

            $activePeriods = EmploymentPeriod::query()
                ->with(['employee', 'activeAssignment.branch'])
                ->where('company_id', $company->id)
                ->whereDate('hire_date', '<=', $asOfDate)
                ->where(function ($q) use ($period): void {
                    $q->whereNull('termination_date')
                        ->orWhereDate('termination_date', '>=', $period->period_start_date->toDateString());
                })
                ->get();

            $defaultPtkp = PtkpValue::query()->where('code', 'TK/0')->firstOrFail();

            $alphaEnabledSetting = Setting::query()
                ->where('setting_key', 'payroll.alpha_deduction_enabled')
                ->where(fn ($q) => $q->where('company_id', $company->id)->orWhereNull('company_id'))
                ->orderByRaw('company_id IS NULL ASC')
                ->value('setting_value');
            $alphaDeductionEnabled = $alphaEnabledSetting === null
                ? true
                : ! in_array(strtolower(trim((string) $alphaEnabledSetting)), ['0', 'false', 'no', 'off'], true);

            $workingDaysSetting = Setting::query()
                ->where('setting_key', 'payroll.default_working_days_month')
                ->where(fn ($q) => $q->where('company_id', $company->id)->orWhereNull('company_id'))
                ->orderByRaw('company_id IS NULL ASC')
                ->value('setting_value');
            $workingDaysDivisor = max(1, (int) ($workingDaysSetting ?: 21));

            foreach ($activePeriods as $empPeriod) {
                $salaryHeader = EmployeeSalary::query()
                    ->with('components.salaryComponent')
                    ->where('employment_period_id', $empPeriod->id)
                    ->whereDate('effective_from', '<=', $asOfDate)
                    ->where(function ($q) use ($asOfDate): void {
                        $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOfDate);
                    })
                    ->orderByDesc('effective_from')
                    ->first();

                // Pull manual adjustments attached to this run or unassigned in this period
                $adjustments = PayrollAdjustment::query()
                    ->with('salaryComponent')
                    ->where('payroll_period_id', $period->id)
                    ->where('employment_period_id', $empPeriod->id)
                    ->where(function ($q) use ($run): void {
                        $q->where('payroll_run_id', $run->id)->orWhereNull('payroll_run_id');
                    })
                    ->get();

                if ($salaryHeader === null && $adjustments->isEmpty()) {
                    continue;
                }

                // Resolve employee tax profile & PTKP
                $taxProfile = EmployeeTaxProfile::query()
                    ->where('employee_id', $empPeriod->employee_id)
                    ->whereDate('effective_from', '<=', $asOfDate)
                    ->where(function ($q) use ($asOfDate): void {
                        $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOfDate);
                    })
                    ->orderByDesc('effective_from')
                    ->first();

                $taxMethod = $taxProfile?->tax_method ?? $company->default_tax_method ?? 'gross';
                $ptkpValue = $taxProfile
                    ? (PtkpValue::query()->where('ptkp_status_id', $taxProfile->ptkp_status_id)->first() ?? $defaultPtkp)
                    : $defaultPtkp;

                $itemsToInsert = [];
                $fixedWageBase = 0.0;
                $cashEarnings = 0.0;
                $nonCashBenefits = 0.0;
                $employerContributions = 0.0;
                $cashDeductions = 0.0;
                $taxableGrossBase = 0.0;

                // 1. Recurring salary package components (for regular runs)
                if ($run->run_type === 'regular' && $salaryHeader !== null) {
                    foreach ($salaryHeader->components as $compLine) {
                        $sc = $compLine->salaryComponent;
                        if (! $sc || ! $sc->is_active) {
                            continue;
                        }

                        $amt = round((float) $compLine->amount, 2);
                        if ($amt <= 0) {
                            continue;
                        }

                        if ($sc->is_fixed_wage) {
                            $fixedWageBase += $amt;
                        }

                        if ($sc->component_type === 'earning') {
                            if ($sc->is_non_cash) {
                                $nonCashBenefits += $amt;
                            } else {
                                $cashEarnings += $amt;
                            }
                            if ($sc->is_taxable) {
                                $taxableGrossBase += $amt;
                            }
                        } elseif ($sc->component_type === 'deduction') {
                            $cashDeductions += $amt;
                        }

                        $itemsToInsert[] = [
                            'salary_component_id' => $sc->id,
                            'item_code' => $sc->code,
                            'item_name' => $sc->name,
                            'item_type' => $sc->component_type,
                            'quantity' => 1.00,
                            'rate_snapshot' => $amt,
                            'amount' => $amt,
                            'is_taxable' => $sc->is_taxable,
                            'is_non_cash' => $sc->is_non_cash,
                            'is_employer_paid' => $sc->is_employer_paid,
                            'source_table' => 'employee_salary_components',
                            'source_id' => $compLine->id,
                        ];
                    }

                    // 2. Unpaid approved Overtime Records within attendance cutoff
                    $overtimes = OvertimeRecord::query()
                        ->where('employment_period_id', $empPeriod->id)
                        ->where('is_paid', false)
                        ->whereBetween('work_date', [
                            $period->attendance_start_date->toDateString(),
                            $period->attendance_end_date->toDateString(),
                        ])
                        ->get();

                    foreach ($overtimes as $ot) {
                        $amt = round((float) $ot->calculated_amount, 2);
                        if ($amt <= 0) {
                            continue;
                        }
                        $cashEarnings += $amt;
                        $taxableGrossBase += $amt;
                        $itemsToInsert[] = [
                            'salary_component_id' => null,
                            'item_code' => 'OVERTIME_PAY',
                            'item_name' => "Lembur {$ot->work_date->toDateString()} ({$ot->payable_minutes} mnt)",
                            'item_type' => 'earning',
                            'quantity' => round($ot->payable_minutes / 60, 2),
                            'rate_snapshot' => $ot->hourly_wage_snapshot,
                            'amount' => $amt,
                            'is_taxable' => true,
                            'is_non_cash' => false,
                            'is_employer_paid' => false,
                            'source_table' => 'overtime_records',
                            'source_id' => $ot->id,
                        ];
                    }

                    // 3. Approved Reimbursement Claims queued for payroll
                    $reimbursements = ReimbursementRequest::query()
                        ->with(['reimbursementType', 'parentRequest'])
                        ->where('payout_status', 'queued_payroll')
                        ->whereHas('parentRequest', fn ($q) => $q->where('employment_period_id', $empPeriod->id))
                        ->get();

                    foreach ($reimbursements as $reimb) {
                        $amt = round((float) ($reimb->total_approved_amount ?? $reimb->total_claimed_amount), 2);
                        if ($amt <= 0) {
                            continue;
                        }
                        $isTaxable = (bool) $reimb->reimbursementType?->is_taxable;
                        $cashEarnings += $amt;
                        if ($isTaxable) {
                            $taxableGrossBase += $amt;
                        }
                        $itemsToInsert[] = [
                            'salary_component_id' => null,
                            'item_code' => 'REIMB_PAY',
                            'item_name' => 'Reimbursement: '.($reimb->reimbursementType?->label_id ?? 'Klaim'),
                            'item_type' => 'earning',
                            'quantity' => 1.00,
                            'rate_snapshot' => $amt,
                            'amount' => $amt,
                            'is_taxable' => $isTaxable,
                            'is_non_cash' => false,
                            'is_employer_paid' => false,
                            'source_table' => 'reimbursement_requests',
                            'source_id' => $reimb->request_id,
                        ];
                    }

                    // 4. BPJS Kesehatan & Ketenagakerjaan (5-Tier JKK, enrollment-aware when employee_bpjs records exist)
                    $jkkTier = (int) ($empPeriod->activeAssignment?->branch?->jkk_risk_level ?? $company->default_jkk_risk_level ?? 1);
                    $empBpjsRows = EmployeeBpjs::query()
                        ->where('employee_id', $empPeriod->employee_id)
                        ->get(['bpjs_program_code', 'is_active']);
                    $enrolledPrograms = $empBpjsRows->isNotEmpty()
                        ? $empBpjsRows->where('is_active', true)->pluck('bpjs_program_code')->values()->all()
                        : null;
                    $bpjsLines = $this->bpjsCalculator->calculate($fixedWageBase, $jkkTier, $asOfDate, $enrolledPrograms);

                    foreach ($bpjsLines as $bpjs) {
                        if ($bpjs['employer_amount'] > 0) {
                            $employerContributions += $bpjs['employer_amount'];
                            if ($bpjs['employer_is_taxable']) {
                                $taxableGrossBase += $bpjs['employer_amount'];
                            }
                            $itemsToInsert[] = [
                                'salary_component_id' => null,
                                'item_code' => "BPJS_{$bpjs['program_code']}_CO",
                                'item_name' => "BPJS {$bpjs['program_code']} (Perusahaan)",
                                'item_type' => 'employer_contribution',
                                'quantity' => 1.00,
                                'rate_snapshot' => $bpjs['employer_rate'],
                                'amount' => $bpjs['employer_amount'],
                                'is_taxable' => $bpjs['employer_is_taxable'],
                                'is_non_cash' => false,
                                'is_employer_paid' => true,
                                'source_table' => 'bpjs_rates',
                                'source_id' => null,
                            ];
                        }

                        if ($bpjs['employee_amount'] > 0) {
                            $cashDeductions += $bpjs['employee_amount'];
                            $itemsToInsert[] = [
                                'salary_component_id' => null,
                                'item_code' => "BPJS_{$bpjs['program_code']}_EMP",
                                'item_name' => "Potongan BPJS {$bpjs['program_code']} (Karyawan)",
                                'item_type' => 'deduction',
                                'quantity' => 1.00,
                                'rate_snapshot' => $bpjs['employee_rate'],
                                'amount' => $bpjs['employee_amount'],
                                'is_taxable' => false,
                                'is_non_cash' => false,
                                'is_employer_paid' => false,
                                'source_table' => 'bpjs_rates',
                                'source_id' => null,
                            ];
                        }
                    }

                    // 5. Scheduled Loan Installments due this payroll month
                    $installments = LoanInstallment::query()
                        ->with('loan')
                        ->where('status', 'scheduled')
                        ->whereDate('due_month', $dueMonth)
                        ->whereHas('loan', fn ($lq) => $lq->where('employment_period_id', $empPeriod->id)->where('status', 'active'))
                        ->get();

                    foreach ($installments as $inst) {
                        $amt = round((float) $inst->total_amount, 2);
                        $cashDeductions += $amt;
                        $itemsToInsert[] = [
                            'salary_component_id' => null,
                            'item_code' => 'DED_LOAN',
                            'item_name' => "Cicilan Pinjaman {$inst->loan->loan_number} (#{$inst->installment_no}/{$inst->loan->tenor_months})",
                            'item_type' => 'deduction',
                            'quantity' => 1.00,
                            'rate_snapshot' => $amt,
                            'amount' => $amt,
                            'is_taxable' => false,
                            'is_non_cash' => false,
                            'is_employer_paid' => false,
                            'source_table' => 'loan_installments',
                            'source_id' => $inst->id,
                        ];
                    }

                    // 5b. Automatic Alpha / Unexcused Absence Deduction (Prorata 1/21 working days)
                    $attendanceSummary = $this->attendanceService->calculateAttendanceSummaryForPeriod(
                        period: $empPeriod,
                        startDate: $period->attendance_start_date->toDateString(),
                        endDate: $period->attendance_end_date->toDateString(),
                    );

                    if ($alphaDeductionEnabled && $attendanceSummary['alpha_days'] > 0 && $fixedWageBase > 0) {
                        $dailyAlphaRate = round($fixedWageBase / $workingDaysDivisor, 2);
                        $alphaDeduction = min(
                            round($fixedWageBase, 2),
                            round($dailyAlphaRate * $attendanceSummary['alpha_days'], 2)
                        );
                        if ($alphaDeduction > 0) {
                            $cashDeductions += $alphaDeduction;
                            $itemsToInsert[] = [
                                'salary_component_id' => null,
                                'item_code' => 'DED_ALPHA',
                                'item_name' => "Potongan Alpha / Mangkir ({$attendanceSummary['alpha_days']} hari × 1/{$workingDaysDivisor})",
                                'item_type' => 'deduction',
                                'quantity' => (float) $attendanceSummary['alpha_days'],
                                'rate_snapshot' => $dailyAlphaRate,
                                'amount' => $alphaDeduction,
                                'is_taxable' => false,
                                'is_non_cash' => false,
                                'is_employer_paid' => false,
                                'source_table' => 'attendances',
                                'source_id' => null,
                            ];
                        }
                    }
                } else {
                    $attendanceSummary = $this->attendanceService->calculateAttendanceSummaryForPeriod(
                        period: $empPeriod,
                        startDate: $period->attendance_start_date->toDateString(),
                        endDate: $period->attendance_end_date->toDateString(),
                    );
                }

                // 6. Manual Payroll Adjustments (THR, Bonus, Correction, Penalty)
                foreach ($adjustments as $adj) {
                    $sc = $adj->salaryComponent;
                    $amt = round((float) $adj->amount, 2);
                    if ($amt <= 0) {
                        continue;
                    }

                    if ($sc->component_type === 'earning') {
                        $cashEarnings += $amt;
                        if ($sc->is_taxable) {
                            $taxableGrossBase += $amt;
                        }
                    } else {
                        $cashDeductions += $amt;
                    }

                    $itemsToInsert[] = [
                        'salary_component_id' => $sc->id,
                        'item_code' => $sc->code,
                        'item_name' => "{$sc->name} ({$adj->adjustment_type})",
                        'item_type' => $sc->component_type,
                        'quantity' => 1.00,
                        'rate_snapshot' => $amt,
                        'amount' => $amt,
                        'is_taxable' => $sc->is_taxable,
                        'is_non_cash' => false,
                        'is_employer_paid' => false,
                        'source_table' => 'payroll_adjustments',
                        'source_id' => $adj->id,
                    ];
                }

                if (empty($itemsToInsert)) {
                    continue;
                }

                // 7. Calculate PPh 21 Monthly TER (PP 58/2023)
                $taxResult = $this->pph21Calculator->calculateMonthlyTer(
                    baseTaxableGross: $taxableGrossBase,
                    ptkp: $ptkpValue,
                    taxMethod: $taxMethod,
                    effectiveDate: $asOfDate,
                );

                if ($taxResult['tax_allowance_gross_up'] > 0) {
                    $cashEarnings += $taxResult['tax_allowance_gross_up'];
                    $itemsToInsert[] = [
                        'salary_component_id' => null,
                        'item_code' => 'TAX_ALLOW',
                        'item_name' => 'Tunjangan Pajak PPh 21 (Gross-Up)',
                        'item_type' => 'earning',
                        'quantity' => 1.00,
                        'rate_snapshot' => $taxResult['ter_rate'],
                        'amount' => $taxResult['tax_allowance_gross_up'],
                        'is_taxable' => true,
                        'is_non_cash' => false,
                        'is_employer_paid' => false,
                        'source_table' => 'pph21_monthly',
                        'source_id' => null,
                    ];
                }

                // For `gross` and `gross_up`, PPh 21 is deducted from payslip; for `net`, employer bears it
                $pph21Deducted = $taxMethod === 'net' ? 0.0 : $taxResult['pph21_amount'];
                if ($taxResult['pph21_amount'] > 0) {
                    $itemsToInsert[] = [
                        'salary_component_id' => null,
                        'item_code' => 'DED_PPH21',
                        'item_name' => $taxMethod === 'net'
                            ? 'PPh 21 Ditanggung Perusahaan (Net)'
                            : "Potongan PPh 21 TER ({$ptkpValue->ter_category})",
                        'item_type' => $taxMethod === 'net' ? 'employer_contribution' : 'deduction',
                        'quantity' => 1.00,
                        'rate_snapshot' => $taxResult['ter_rate'],
                        'amount' => $taxResult['pph21_amount'],
                        'is_taxable' => false,
                        'is_non_cash' => false,
                        'is_employer_paid' => $taxMethod === 'net',
                        'source_table' => 'pph21_monthly',
                        'source_id' => null,
                    ];
                }

                $totalDeductions = round($cashDeductions + $pph21Deducted, 2);
                $netTakeHomePay = max(0.0, round($cashEarnings - $totalDeductions, 2));

                $payslip = Payslip::query()->create([
                    'payroll_run_id' => $run->id,
                    'employment_period_id' => $empPeriod->id,
                    'working_days_count' => $attendanceSummary['scheduled_working_days'] > 0
                        ? $attendanceSummary['scheduled_working_days']
                        : $workingDaysDivisor,
                    'attended_days_count' => $attendanceSummary['attended_days'],
                    'tax_method_snapshot' => $taxMethod,
                    'ptkp_code_snapshot' => $ptkpValue->code,
                    'gross_earnings' => round($cashEarnings, 2),
                    'total_non_cash_benefits' => round($nonCashBenefits, 2),
                    'total_employer_contributions' => round($employerContributions + ($taxMethod === 'net' ? $taxResult['pph21_amount'] : 0.0), 2),
                    'total_deductions' => $totalDeductions,
                    'pph21_amount' => $taxResult['pph21_amount'],
                    'net_take_home_pay' => $netTakeHomePay,
                    'is_locked' => false,
                ]);

                foreach ($itemsToInsert as $line) {
                    PayslipItem::query()->create([
                        'payslip_id' => $payslip->id,
                        ...$line,
                    ]);
                }

                Pph21Monthly::query()->create([
                    'payslip_id' => $payslip->id,
                    'employment_period_id' => $empPeriod->id,
                    'tax_year' => $period->period_year,
                    'tax_month' => $period->period_month,
                    'ptkp_value_id' => $ptkpValue->id,
                    'tax_method' => $taxMethod,
                    'ter_category' => $ptkpValue->ter_category,
                    'gross_taxable_income' => $taxResult['final_taxable_gross'],
                    'tax_allowance_gross_up' => $taxResult['tax_allowance_gross_up'],
                    'ter_rate_snapshot' => $taxResult['ter_rate'],
                    'pph21_calculated' => $taxResult['pph21_amount'],
                    'is_final_tax_period' => $period->period_month === 12,
                ]);
            }

            $run->status = PayrollRun::STATUS_CALCULATED;
            $run->calculated_by = $actor->id;
            $run->calculated_at = now();
            $run->save();

            return $run;
        });
    }

    /**
     * Finalize and lock a calculated payroll run atomically:
     * - Locks all payslips (`is_locked = 1`)
     * - Marks consumed overtime records paid, reimbursements paid, loan installments deducted & updates remaining balance
     */
    public function finalizeRun(PayrollRun $run, User $actor): PayrollRun
    {
        return DB::transaction(function () use ($run, $actor): PayrollRun {
            /** @var PayrollRun $locked */
            $locked = PayrollRun::query()->where('id', $run->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PayrollRun::STATUS_CALCULATED) {
                throw ValidationException::withMessages([
                    'run' => 'Hanya payroll run berstatus calculated yang dapat difinalisasi.',
                ]);
            }

            $payslips = Payslip::query()->with('items')->where('payroll_run_id', $locked->id)->get();
            if ($payslips->isEmpty()) {
                throw ValidationException::withMessages([
                    'run' => 'Tidak ada slip gaji di dalam batch ini untuk difinalisasi.',
                ]);
            }

            foreach ($payslips as $slip) {
                $slip->is_locked = true;
                $slip->save();

                foreach ($slip->items as $item) {
                    if ($item->source_table === 'overtime_records' && $item->source_id) {
                        OvertimeRecord::query()->where('id', $item->source_id)->update(['is_paid' => true]);
                    } elseif ($item->source_table === 'reimbursement_requests' && $item->source_id) {
                        ReimbursementRequest::query()->where('request_id', $item->source_id)->update(['payout_status' => 'paid']);
                    } elseif ($item->source_table === 'loan_installments' && $item->source_id) {
                        $inst = LoanInstallment::query()->where('id', $item->source_id)->lockForUpdate()->first();
                        if ($inst && $inst->status === 'scheduled') {
                            $inst->status = 'deducted';
                            $inst->payslip_id = $slip->id;
                            $inst->paid_at = now();
                            $inst->save();

                            $loan = Loan::query()->where('id', $inst->loan_id)->lockForUpdate()->first();
                            if ($loan) {
                                $loan->remaining_balance = max(0.0, round((float) $loan->remaining_balance - (float) $inst->total_amount, 2));
                                if ($loan->remaining_balance <= 0.0) {
                                    $loan->status = 'paid_off';
                                }
                                $loan->save();
                            }
                        }
                    }
                }
            }

            $locked->status = PayrollRun::STATUS_FINALIZED;
            $locked->finalized_by = $actor->id;
            $locked->finalized_at = now();
            $locked->save();

            return $locked;
        });
    }

    /**
     * Generate a bank transfer Payment Batch + encrypted private CSV export from a finalized Payroll Run.
     */
    public function generatePaymentBatch(PayrollRun $run, User $actor, ?int $sourceBankId = null): PaymentBatch
    {
        if (! in_array($run->status, [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID], true)) {
            throw ValidationException::withMessages([
                'run' => 'Payment batch hanya dapat dibuat dari payroll run yang sudah difinalisasi.',
            ]);
        }

        return DB::transaction(function () use ($run, $actor, $sourceBankId): PaymentBatch {
            $run->load('period');
            $companyId = (int) $run->period->company_id;

            $payslips = Payslip::query()
                ->with(['employmentPeriod.employee'])
                ->where('payroll_run_id', $run->id)
                ->where('net_take_home_pay', '>', 0)
                ->get();

            $batchNo = 'PAY-'.$run->run_code.'-'.now()->format('His');
            $batch = PaymentBatch::query()->create([
                'company_id' => $companyId,
                'payroll_run_id' => $run->id,
                'batch_number' => $batchNo,
                'batch_type' => 'payroll',
                'source_bank_id' => $sourceBankId,
                'total_amount' => 0,
                'total_items' => 0,
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);

            $csvLines = ['employee_number,employee_name,bank_code,bi_fast_code,account_holder,account_number,amount,reference'];
            $totalAmount = 0.0;
            $totalItems = 0;

            foreach ($payslips as $slip) {
                $empPeriod = $slip->employmentPeriod;
                $bankAcc = EmployeeBankAccount::query()
                    ->with('bank')
                    ->where('employee_id', $empPeriod->employee_id)
                    ->orderByDesc('is_primary')
                    ->first();

                if ($bankAcc === null) {
                    continue;
                }

                $decryptedAcct = $this->piiCipher->decrypt($bankAcc->account_number_encrypted);

                PaymentBatchItem::query()->create([
                    'payment_batch_id' => $batch->id,
                    'employment_period_id' => $empPeriod->id,
                    'employee_bank_account_id' => $bankAcc->id,
                    'payslip_id' => $slip->id,
                    'amount' => $slip->net_take_home_pay,
                    'transfer_status' => 'pending',
                ]);

                $csvLines[] = sprintf(
                    '"%s","%s","%s","%s","%s","%s",%.2f,"%s"',
                    $empPeriod->employee_number,
                    str_replace('"', '""', $empPeriod->employee->full_name),
                    $bankAcc->bank?->code ?? '',
                    $bankAcc->bank?->bi_fast_code ?? '',
                    str_replace('"', '""', $bankAcc->account_holder_name),
                    $decryptedAcct,
                    $slip->net_take_home_pay,
                    $run->run_code
                );

                $totalAmount += (float) $slip->net_take_home_pay;
                $totalItems++;
            }

            if ($totalItems === 0) {
                throw ValidationException::withMessages([
                    'run' => 'Tidak ada karyawan dengan rekening bank aktif pada batch ini.',
                ]);
            }

            // Store bank transfer CSV on private disk (never public/)
            $csvContent = implode("\n", $csvLines)."\n";
            $filePublicId = (string) Str::uuid();
            $storageKey = sprintf('hris/payment_batch/%s/%s/%s.csv', now()->format('Y'), now()->format('m'), $filePublicId);
            Storage::disk('local')->put($storageKey, $csvContent);

            $storedFile = StoredFile::query()->create([
                'public_id' => $filePublicId,
                'company_id' => $companyId,
                'uploaded_by' => $actor->id,
                'category' => 'payment_batch',
                'original_name' => "{$batchNo}.csv",
                'storage_key' => $storageKey,
                'mime_type' => 'text/csv',
                'size_bytes' => strlen($csvContent),
                'checksum_sha256' => hash('sha256', $csvContent),
                'retention_until' => now()->addYears(10)->toDateString(),
            ]);

            $batch->total_amount = round($totalAmount, 2);
            $batch->total_items = $totalItems;
            $batch->export_file_id = $storedFile->id;
            $batch->status = 'exported';
            $batch->processed_at = now();
            $batch->save();

            $this->securityLogger->logAccess(
                userId: $actor->id,
                resourceType: 'payment_batch_csv',
                resourceId: $batch->id,
                action: 'export_bank_batch',
                companyId: $companyId,
            );

            return $batch;
        });
    }
}
