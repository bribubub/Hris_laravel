<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\BpjsRate;
use App\Models\Company;
use App\Models\EmployeeSalary;
use App\Models\EmployeeSalaryComponent;
use App\Models\EmploymentPeriod;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\PaymentBatch;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Pph21Annual;
use App\Models\SalaryComponent;
use App\Models\Setting;
use App\Models\TerRate;
use App\Services\Payroll\PayrollEngineService;
use App\Services\Payroll\Pph21CalculatorService;
use App\Services\Security\SecurityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollEngineService $payrollEngine,
        private readonly Pph21CalculatorService $pph21Calculator,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        // UU PDP / Section 6 compliance: log access whenever payroll/salary dashboard is viewed
        $this->securityLogger->logAccess(
            userId: $user->id,
            resourceType: 'payroll_salaries',
            resourceId: 0,
            action: 'view_salary',
            request: $request,
        );

        $selectedRunPublicId = (string) $request->query('run', '');
        $activeTab = (string) $request->query('tab', 'runs');
        if (! in_array($activeTab, ['runs', 'bpjs', 'packages', 'loans', 'tax_1721', 'batches'], true)) {
            $activeTab = 'runs';
        }

        $runs = PayrollRun::query()
            ->with(['period.company:id,code,name'])
            ->withCount('payslips')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $activeRun = $selectedRunPublicId !== ''
            ? $runs->firstWhere('public_id', $selectedRunPublicId)
            : $runs->first();

        $payslips = $activeRun
            ? Payslip::query()
                ->with(['employmentPeriod.employee:id,full_name', 'items', 'pph21Monthly'])
                ->where('payroll_run_id', $activeRun->id)
                ->orderBy('id')
                ->get()
                ->map(fn (Payslip $slip) => [
                    'public_id' => $slip->public_id,
                    'employee_name' => $slip->employmentPeriod?->employee?->full_name,
                    'employee_number' => $slip->employmentPeriod?->employee_number,
                    'tax_method' => $slip->tax_method_snapshot,
                    'ptkp_code' => $slip->ptkp_code_snapshot,
                    'gross_earnings' => $slip->gross_earnings,
                    'total_non_cash_benefits' => $slip->total_non_cash_benefits,
                    'total_employer_contributions' => $slip->total_employer_contributions,
                    'total_deductions' => $slip->total_deductions,
                    'pph21_amount' => $slip->pph21_amount,
                    'net_take_home_pay' => $slip->net_take_home_pay,
                    'is_locked' => $slip->is_locked,
                    'ter_rate' => $slip->pph21Monthly?->ter_rate_snapshot,
                    'ter_category' => $slip->pph21Monthly?->ter_category,
                    'items' => $slip->items->map(fn ($it) => [
                        'id' => $it->id,
                        'item_code' => $it->item_code,
                        'item_name' => $it->item_name,
                        'item_type' => $it->item_type,
                        'amount' => $it->amount,
                        'is_taxable' => $it->is_taxable,
                        'is_non_cash' => $it->is_non_cash,
                        'is_employer_paid' => $it->is_employer_paid,
                    ]),
                ])
            : collect();

        $activeSalaries = EmployeeSalary::query()
            ->with(['employmentPeriod.employee:id,full_name', 'components.salaryComponent:id,code,name,is_fixed_wage,is_non_cash'])
            ->whereNull('effective_to')
            ->orderByDesc('effective_from')
            ->get()
            ->map(fn (EmployeeSalary $es) => [
                'id' => $es->id,
                'employment_period_id' => $es->employment_period_id,
                'employee_name' => $es->employmentPeriod?->employee?->full_name,
                'employee_number' => $es->employmentPeriod?->employee_number,
                'effective_from' => $es->effective_from->toDateString(),
                'change_reason' => $es->change_reason,
                'total_fixed' => round((float) $es->components->filter(fn ($c) => $c->salaryComponent?->is_fixed_wage)->sum('amount'), 2),
                'total_package' => round((float) $es->components->sum('amount'), 2),
                'components' => $es->components->map(fn ($c) => [
                    'code' => $c->salaryComponent?->code,
                    'name' => $c->salaryComponent?->name,
                    'amount' => $c->amount,
                    'is_non_cash' => (bool) $c->salaryComponent?->is_non_cash,
                ]),
            ]);

        $loans = Loan::query()
            ->with(['employmentPeriod.employee:id,full_name', 'installments'])
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (Loan $l) => [
                'id' => $l->id,
                'loan_number' => $l->loan_number,
                'employee_name' => $l->employmentPeriod?->employee?->full_name,
                'employee_number' => $l->employmentPeriod?->employee_number,
                'principal_amount' => $l->principal_amount,
                'total_payable' => $l->total_payable,
                'remaining_balance' => $l->remaining_balance,
                'tenor_months' => $l->tenor_months,
                'start_deduction_month' => $l->start_deduction_month->toDateString(),
                'status' => $l->status,
                'paid_installments' => $l->installments->where('status', 'deducted')->count(),
            ]);

        $pph21Annuals = Pph21Annual::query()
            ->with(['employmentPeriod.employee:id,full_name', 'ptkpValue'])
            ->orderByDesc('tax_year')
            ->limit(40)
            ->get()
            ->map(fn (Pph21Annual $a) => [
                'id' => $a->id,
                'tax_year' => $a->tax_year,
                'employee_name' => $a->employmentPeriod?->employee?->full_name,
                'employee_number' => $a->employmentPeriod?->employee_number,
                'bukti_potong_number' => $a->bukti_potong_number,
                'months_worked' => $a->months_worked,
                'annual_gross_income' => $a->annual_gross_income,
                'biaya_jabatan' => $a->biaya_jabatan,
                'annual_jht_jp_employee' => $a->annual_jht_jp_employee,
                'ptkp_amount_snapshot' => $a->ptkp_amount_snapshot,
                'pkp_rounded' => $a->pkp_rounded,
                'annual_pph21_due' => $a->annual_pph21_due,
                'pph21_withheld_jan_nov' => $a->pph21_withheld_jan_nov,
                'pph21_final_period_adjustment' => $a->pph21_final_period_adjustment,
            ]);

        $paymentBatches = PaymentBatch::query()
            ->with(['payrollRun:id,run_code', 'exportFile:id,public_id,original_name'])
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (PaymentBatch $pb) => [
                'public_id' => $pb->public_id,
                'batch_number' => $pb->batch_number,
                'run_code' => $pb->payrollRun?->run_code,
                'total_amount' => $pb->total_amount,
                'total_items' => $pb->total_items,
                'status' => $pb->status,
                'download_url' => $pb->exportFile ? "/files/{$pb->exportFile->public_id}/download" : null,
            ]);

        $bpjsPrograms = DB::table('bpjs_programs')
            ->where('is_active', 1)
            ->orderBy('agency')
            ->orderBy('code')
            ->get(['code', 'name', 'agency', 'has_risk_tier']);

        $bpjsRates = BpjsRate::query()
            ->orderBy('bpjs_program_code')
            ->orderBy('risk_level')
            ->orderByDesc('effective_from')
            ->get()
            ->map(fn (BpjsRate $r) => [
                'id' => $r->id,
                'bpjs_program_code' => $r->bpjs_program_code,
                'risk_level' => $r->risk_level,
                'employer_rate' => $r->employer_rate,
                'employee_rate' => $r->employee_rate,
                'wage_cap_amount' => $r->wage_cap_amount,
                'wage_floor_amount' => $r->wage_floor_amount,
                'effective_from' => $r->effective_from?->toDateString(),
                'effective_to' => $r->effective_to?->toDateString(),
                'regulation_ref' => $r->regulation_ref,
            ]);

        $bpjsReport = $this->buildBpjsReport($payslips->all());

        return Inertia::render('Payroll/Index', [
            'activeTab' => $activeTab,
            'permissions' => [
                'canManage' => $user->hasPermission('payroll.manage'),
                'canFinalize' => $user->hasPermission('payroll.finalize'),
                'canManageLoans' => $user->hasPermission('loan.manage'),
            ],
            'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'banks' => Bank::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'activeEmployees' => DB::table('v_current_assignments')
                ->orderBy('full_name')
                ->get(['employment_period_id', 'company_id', 'employee_number', 'full_name']),
            'salaryComponents' => SalaryComponent::query()->where('is_active', true)->orderBy('id')->get(),
            'activeSalaries' => $activeSalaries,
            'payrollPeriods' => PayrollPeriod::query()->with('company:id,code,name')->orderByDesc('period_year')->orderByDesc('period_month')->get(),
            'payrollRuns' => $runs->map(fn (PayrollRun $r) => [
                'id' => $r->id,
                'public_id' => $r->public_id,
                'run_code' => $r->run_code,
                'run_type' => $r->run_type,
                'pay_date' => $r->pay_date->toDateString(),
                'status' => $r->status,
                'payslips_count' => $r->payslips_count,
                'period_label' => $r->period ? sprintf('%d-%02d (%s)', $r->period->period_year, $r->period->period_month, $r->period->company?->code) : '',
            ]),
            'selectedRunPublicId' => $activeRun?->public_id ?? '',
            'payslips' => $payslips,
            'loans' => $loans,
            'pph21Annuals' => $pph21Annuals,
            'paymentBatches' => $paymentBatches,
            'bpjsPrograms' => $bpjsPrograms,
            'bpjsRates' => $bpjsRates,
            'bpjsReport' => $bpjsReport,
            'complianceStats' => [
                'terRatesCount' => TerRate::query()->count(),
                'bpjsRatesCount' => BpjsRate::query()->count(),
                'alphaDeductionEnabled' => ! in_array(
                    strtolower(trim((string) (Setting::query()->where('setting_key', 'payroll.alpha_deduction_enabled')->value('setting_value') ?? 'true'))),
                    ['0', 'false', 'no', 'off'],
                    true
                ),
                'alphaWorkingDaysDivisor' => max(1, (int) (Setting::query()->where('setting_key', 'payroll.default_working_days_month')->value('setting_value') ?: 21)),
            ],
        ]);
    }

    public function storeSalaryPackage(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'effective_from' => ['required', 'date'],
            'change_reason' => ['nullable', 'string', 'max:255'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.salary_component_id' => ['required', 'integer', 'exists:salary_components,id'],
            'components.*.amount' => ['required', 'numeric', 'min:0'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail((int) $validated['employment_period_id']);
        $newStart = Carbon::parse($validated['effective_from']);

        $activeSalary = EmployeeSalary::query()
            ->where('employment_period_id', $period->id)
            ->whereNull('effective_to')
            ->first();

        if ($activeSalary !== null && $newStart->lte($activeSalary->effective_from)) {
            throw ValidationException::withMessages([
                'effective_from' => 'Tanggal efektif paket gaji baru harus setelah paket aktif saat ini ('.$activeSalary->effective_from->toDateString().').',
            ]);
        }

        $header = DB::transaction(function () use ($period, $activeSalary, $validated, $newStart, $request): EmployeeSalary {
            if ($activeSalary !== null) {
                $activeSalary->effective_to = $newStart->copy()->subDay()->toDateString();
                $activeSalary->save();
            }

            $salary = EmployeeSalary::query()->create([
                'employment_period_id' => $period->id,
                'effective_from' => $newStart->toDateString(),
                'effective_to' => null,
                'change_reason' => ! empty($validated['change_reason']) ? trim($validated['change_reason']) : 'Penetapan paket gaji',
                'approved_by' => $request->user()->id,
            ]);

            foreach ($validated['components'] as $line) {
                $amt = round((float) $line['amount'], 2);
                if ($amt <= 0) {
                    continue;
                }
                EmployeeSalaryComponent::query()->create([
                    'employee_salary_id' => $salary->id,
                    'salary_component_id' => (int) $line['salary_component_id'],
                    'amount' => $amt,
                ]);
            }

            return $salary;
        });

        $this->securityLogger->logAudit($request->user()->id, 'set_salary_package', 'employee_salaries', $header->id, companyId: $period->company_id, request: $request);

        return back()->with('success', "Paket gaji efektif {$header->effective_from->toDateString()} berhasil disimpan.");
    }

    public function storePeriod(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');
        $year = (int) $request->input('period_year');

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'period_year' => ['required', 'integer', 'between:2020,2100'],
            'period_month' => [
                'required',
                'integer',
                'between:1,12',
                Rule::unique('payroll_periods', 'period_month')
                    ->where('company_id', $companyId)
                    ->where('period_year', $year),
            ],
            'attendance_start_date' => ['required', 'date'],
            'attendance_end_date' => ['required', 'date', 'after_or_equal:attendance_start_date'],
        ]);

        $start = Carbon::create($year, (int) $validated['period_month'], 1);
        $end = $start->copy()->endOfMonth();

        $period = PayrollPeriod::query()->create([
            'company_id' => $companyId,
            'period_year' => $year,
            'period_month' => (int) $validated['period_month'],
            'period_start_date' => $start->toDateString(),
            'period_end_date' => $end->toDateString(),
            'attendance_start_date' => $validated['attendance_start_date'],
            'attendance_end_date' => $validated['attendance_end_date'],
            'status' => 'open',
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'payroll_periods', $period->id, newValues: $period->toArray(), companyId: $companyId, request: $request);

        return back()->with('success', sprintf('Periode payroll %d-%02d berhasil dibuat.', $year, $validated['period_month']));
    }

    public function storeRun(Request $request): RedirectResponse
    {
        $periodId = (int) $request->input('payroll_period_id');

        $validated = $request->validate([
            'payroll_period_id' => ['required', 'integer', 'exists:payroll_periods,id'],
            'run_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('payroll_runs', 'run_code')->where('payroll_period_id', $periodId),
            ],
            'run_type' => ['required', Rule::in(['regular', 'thr', 'bonus', 'off_cycle', 'final_settlement'])],
            'pay_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $run = PayrollRun::query()->create([
            'payroll_period_id' => $periodId,
            'run_code' => strtoupper(trim($validated['run_code'])),
            'run_type' => $validated['run_type'],
            'pay_date' => $validated['pay_date'],
            'status' => PayrollRun::STATUS_DRAFT,
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'payroll_runs', $run->id, newValues: $run->toArray(), request: $request);

        return redirect()->route('payroll.index', ['run' => $run->public_id])->with('success', "Batch payroll {$run->run_code} berhasil dibuat.");
    }

    public function storeAdjustment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payroll_period_id' => ['required', 'integer', 'exists:payroll_periods,id'],
            'payroll_run_id' => ['nullable', 'integer', 'exists:payroll_runs,id'],
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'salary_component_id' => ['required', 'integer', 'exists:salary_components,id'],
            'adjustment_type' => ['required', Rule::in(['bonus', 'thr', 'correction', 'penalty', 'allowance_one_time'])],
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $adj = PayrollAdjustment::query()->create([
            'payroll_period_id' => (int) $validated['payroll_period_id'],
            'payroll_run_id' => $validated['payroll_run_id'] ?? null,
            'employment_period_id' => (int) $validated['employment_period_id'],
            'salary_component_id' => (int) $validated['salary_component_id'],
            'adjustment_type' => $validated['adjustment_type'],
            'amount' => round((float) $validated['amount'], 2),
            'reason' => trim($validated['reason']),
            'created_by' => $request->user()->id,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'payroll_adjustments', $adj->id, newValues: $adj->toArray(), request: $request);

        return back()->with('success', 'Penyesuaian payroll berhasil ditambahkan.');
    }

    public function calculateRun(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $run = $this->payrollEngine->calculateRun($payrollRun, $request->user());

        $this->securityLogger->logAudit($request->user()->id, 'calculate_payroll', 'payroll_runs', $run->id, request: $request);

        return redirect()
            ->route('payroll.index', ['run' => $run->public_id])
            ->with('success', "Kalkulasi payroll {$run->run_code} selesai (BPJS 5-Tier + PPh 21 TER PP 58/2023).");
    }

    public function finalizeRun(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $run = $this->payrollEngine->finalizeRun($payrollRun, $request->user());

        $this->securityLogger->logAudit($request->user()->id, 'finalize_payroll', 'payroll_runs', $run->id, request: $request);

        return redirect()
            ->route('payroll.index', ['run' => $run->public_id])
            ->with('success', "Payroll {$run->run_code} telah difinalisasi & dikunci permanen.");
    }

    public function generatePaymentBatch(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $validated = $request->validate([
            'source_bank_id' => ['nullable', 'integer', 'exists:banks,id'],
        ]);

        $batch = $this->payrollEngine->generatePaymentBatch(
            $payrollRun,
            $request->user(),
            $validated['source_bank_id'] ? (int) $validated['source_bank_id'] : null
        );

        $this->securityLogger->logAudit($request->user()->id, 'generate_payment_batch', 'payment_batches', $batch->id, newValues: ['total_amount' => $batch->total_amount, 'total_items' => $batch->total_items], companyId: $batch->company_id, request: $request);

        return back()->with('success', "Payment Batch {$batch->batch_number} berhasil diekspor ({$batch->total_items} karyawan).");
    }

    public function storeLoan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'principal_amount' => ['required', 'numeric', 'min:100000'],
            'interest_rate' => ['nullable', 'numeric', 'min:0', 'max:0.5'],
            'tenor_months' => ['required', 'integer', 'min:1', 'max:60'],
            'start_deduction_month' => ['required', 'date'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail((int) $validated['employment_period_id']);
        $principal = round((float) $validated['principal_amount'], 2);
        $rate = round((float) ($validated['interest_rate'] ?? 0), 4);
        $tenor = (int) $validated['tenor_months'];
        $totalInterest = round($principal * $rate, 2);
        $totalPayable = round($principal + $totalInterest, 2);
        $startMonth = Carbon::parse($validated['start_deduction_month'])->startOfMonth();

        $loan = DB::transaction(function () use ($period, $principal, $rate, $totalInterest, $totalPayable, $tenor, $startMonth, $request): Loan {
            $loanNumber = sprintf('LN-%s-%s', now()->format('Ym'), strtoupper(substr(uniqid(), -5)));

            $loan = Loan::query()->create([
                'employment_period_id' => $period->id,
                'loan_number' => $loanNumber,
                'principal_amount' => $principal,
                'interest_rate' => $rate,
                'total_payable' => $totalPayable,
                'remaining_balance' => $totalPayable,
                'tenor_months' => $tenor,
                'start_deduction_month' => $startMonth->toDateString(),
                'status' => 'active',
                'approved_by' => $request->user()->id,
            ]);

            $basePrincipal = floor(($principal / $tenor) * 100) / 100;
            $baseInterest = floor(($totalInterest / $tenor) * 100) / 100;
            $accPrincipal = 0.0;
            $accInterest = 0.0;

            for ($i = 1; $i <= $tenor; $i++) {
                $pPart = $i === $tenor ? round($principal - $accPrincipal, 2) : $basePrincipal;
                $iPart = $i === $tenor ? round($totalInterest - $accInterest, 2) : $baseInterest;
                $accPrincipal += $pPart;
                $accInterest += $iPart;

                LoanInstallment::query()->create([
                    'loan_id' => $loan->id,
                    'installment_no' => $i,
                    'due_month' => $startMonth->copy()->addMonths($i - 1)->toDateString(),
                    'principal_portion' => $pPart,
                    'interest_portion' => $iPart,
                    'total_amount' => round($pPart + $iPart, 2),
                    'status' => 'scheduled',
                ]);
            }

            return $loan;
        });

        $this->securityLogger->logAudit($request->user()->id, 'create_loan', 'loans', $loan->id, newValues: ['total_payable' => $totalPayable, 'tenor_months' => $tenor], companyId: $period->company_id, request: $request);

        return back()->with('success', "Pinjaman {$loan->loan_number} ({$tenor} cicilan) berhasil dibuat.");
    }

    public function generateAnnualTax(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'tax_year' => ['required', 'integer', 'between:2020,2100'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail((int) $validated['employment_period_id']);
        $annual = $this->pph21Calculator->generateAnnual1721A1($period, (int) $validated['tax_year']);

        $this->securityLogger->logAudit($request->user()->id, 'generate_1721a1', 'pph21_annual', $annual->id, newValues: ['bukti_potong_number' => $annual->bukti_potong_number, 'annual_pph21_due' => $annual->annual_pph21_due], companyId: $period->company_id, request: $request);

        return back()->with('success', "Bukti Potong {$annual->bukti_potong_number} berhasil dihitung ulang.");
    }

    public function storeBpjsRate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bpjs_program_code' => ['required', Rule::in(['JKN', 'JHT', 'JP', 'JKK', 'JKM'])],
            'risk_level' => ['nullable', 'integer', 'between:1,5'],
            'employer_rate_pct' => ['required', 'numeric', 'min:0', 'max:25'],
            'employee_rate_pct' => ['required', 'numeric', 'min:0', 'max:25'],
            'wage_cap_amount' => ['nullable', 'numeric', 'min:0'],
            'wage_floor_amount' => ['nullable', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date'],
            'regulation_ref' => ['nullable', 'string', 'max:120'],
        ]);

        $programCode = $validated['bpjs_program_code'];
        $riskLevel = $programCode === 'JKK' ? (int) ($validated['risk_level'] ?? 0) : null;

        if ($programCode === 'JKK' && ($riskLevel < 1 || $riskLevel > 5)) {
            throw ValidationException::withMessages([
                'risk_level' => 'Program JKK wajib memilih Tingkat Risiko (Tier 1 sampai 5).',
            ]);
        }

        $effectiveFrom = Carbon::parse($validated['effective_from']);

        $rate = DB::transaction(function () use ($validated, $programCode, $riskLevel, $effectiveFrom): BpjsRate {
            // Close any previous open rate for the same program (+ risk tier) before the new effective date
            BpjsRate::query()
                ->where('bpjs_program_code', $programCode)
                ->when($riskLevel === null, fn ($q) => $q->whereNull('risk_level'), fn ($q) => $q->where('risk_level', $riskLevel))
                ->whereNull('effective_to')
                ->whereDate('effective_from', '<', $effectiveFrom->toDateString())
                ->update(['effective_to' => $effectiveFrom->copy()->subDay()->toDateString()]);

            return BpjsRate::query()->create([
                'bpjs_program_code' => $programCode,
                'risk_level' => $riskLevel,
                'employer_rate' => round((float) $validated['employer_rate_pct'] / 100, 5),
                'employee_rate' => round((float) $validated['employee_rate_pct'] / 100, 5),
                'wage_cap_amount' => isset($validated['wage_cap_amount']) && $validated['wage_cap_amount'] !== '' ? (float) $validated['wage_cap_amount'] : null,
                'wage_floor_amount' => isset($validated['wage_floor_amount']) && $validated['wage_floor_amount'] !== '' ? (float) $validated['wage_floor_amount'] : null,
                'effective_from' => $effectiveFrom->toDateString(),
                'effective_to' => null,
                'regulation_ref' => ! empty($validated['regulation_ref']) ? trim($validated['regulation_ref']) : null,
            ]);
        });

        $this->securityLogger->logAudit(
            $request->user()->id,
            'create_bpjs_rate',
            'bpjs_rates',
            $rate->id,
            newValues: $rate->toArray(),
            request: $request
        );

        $tierSuffix = $riskLevel ? " Tier {$riskLevel}" : '';

        return back()->with('success', "Tarif BPJS {$programCode}{$tierSuffix} berlaku mulai {$effectiveFrom->toDateString()} berhasil disimpan.");
    }

    public function exportBpjsCsv(Request $request, PayrollRun $payrollRun): StreamedResponse
    {
        $agency = (string) $request->query('agency', 'all');
        if (! in_array($agency, ['all', 'kesehatan', 'ketenagakerjaan'], true)) {
            $agency = 'all';
        }

        $payrollRun->loadMissing('period.company');
        $slips = Payslip::query()
            ->with(['employmentPeriod.employee:id,full_name', 'items'])
            ->where('payroll_run_id', $payrollRun->id)
            ->orderBy('id')
            ->get()
            ->map(fn (Payslip $slip) => [
                'employee_number' => $slip->employmentPeriod?->employee_number,
                'employee_name' => $slip->employmentPeriod?->employee?->full_name,
                'items' => $slip->items->map(fn ($it) => [
                    'item_code' => $it->item_code,
                    'amount' => (float) $it->amount,
                ])->all(),
            ])
            ->all();

        $report = $this->buildBpjsReport($slips);

        $this->securityLogger->logAccess(
            userId: $request->user()->id,
            resourceType: 'bpjs_report',
            resourceId: $payrollRun->id,
            action: 'export',
            companyId: $payrollRun->period?->company_id,
            request: $request,
        );

        $safeRunCode = preg_replace('/[^A-Za-z0-9\-_]/', '_', $payrollRun->run_code);
        $filename = "BPJS_{$agency}_{$safeRunCode}.csv";

        return response()->streamDownload(function () use ($report, $agency): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            $safeCell = static function (string $val): string {
                return preg_match('/^[=+\-@\t\r]/', $val) ? "'".$val : $val;
            };

            if ($agency === 'kesehatan') {
                fputcsv($out, ['NIK Karyawan', 'Nama Karyawan', 'JKN Perusahaan', 'JKN Karyawan', 'Total BPJS Kesehatan']);
                foreach ($report['rows'] as $r) {
                    fputcsv($out, [
                        $safeCell((string) $r['employee_number']),
                        $safeCell((string) $r['employee_name']),
                        number_format($r['jkn_co'], 2, '.', ''),
                        number_format($r['jkn_emp'], 2, '.', ''),
                        number_format($r['kesehatan_total'], 2, '.', ''),
                    ]);
                }
            } elseif ($agency === 'ketenagakerjaan') {
                fputcsv($out, ['NIK Karyawan', 'Nama Karyawan', 'JHT Perusahaan', 'JHT Karyawan', 'JP Perusahaan', 'JP Karyawan', 'JKK Perusahaan', 'JKM Perusahaan', 'Total BPJS Ketenagakerjaan']);
                foreach ($report['rows'] as $r) {
                    fputcsv($out, [
                        $safeCell((string) $r['employee_number']),
                        $safeCell((string) $r['employee_name']),
                        number_format($r['jht_co'], 2, '.', ''),
                        number_format($r['jht_emp'], 2, '.', ''),
                        number_format($r['jp_co'], 2, '.', ''),
                        number_format($r['jp_emp'], 2, '.', ''),
                        number_format($r['jkk_co'], 2, '.', ''),
                        number_format($r['jkm_co'], 2, '.', ''),
                        number_format($r['ketenagakerjaan_total'], 2, '.', ''),
                    ]);
                }
            } else {
                fputcsv($out, ['NIK Karyawan', 'Nama Karyawan', 'JKN Co', 'JKN Emp', 'JHT Co', 'JHT Emp', 'JP Co', 'JP Emp', 'JKK Co', 'JKM Co', 'Total Perusahaan', 'Total Karyawan', 'Total Setor']);
                foreach ($report['rows'] as $r) {
                    fputcsv($out, [
                        $safeCell((string) $r['employee_number']),
                        $safeCell((string) $r['employee_name']),
                        number_format($r['jkn_co'], 2, '.', ''),
                        number_format($r['jkn_emp'], 2, '.', ''),
                        number_format($r['jht_co'], 2, '.', ''),
                        number_format($r['jht_emp'], 2, '.', ''),
                        number_format($r['jp_co'], 2, '.', ''),
                        number_format($r['jp_emp'], 2, '.', ''),
                        number_format($r['jkk_co'], 2, '.', ''),
                        number_format($r['jkm_co'], 2, '.', ''),
                        number_format($r['total_co'], 2, '.', ''),
                        number_format($r['total_emp'], 2, '.', ''),
                        number_format($r['grand_total'], 2, '.', ''),
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $payslips
     * @return array{summary: array<string, float>, rows: list<array<string, mixed>>}
     */
    private function buildBpjsReport(array $payslips): array
    {
        $summary = [
            'kesehatan_co' => 0.0,
            'kesehatan_emp' => 0.0,
            'kesehatan_total' => 0.0,
            'ketenagakerjaan_co' => 0.0,
            'ketenagakerjaan_emp' => 0.0,
            'ketenagakerjaan_total' => 0.0,
            'grand_total' => 0.0,
        ];
        $rows = [];

        foreach ($payslips as $slip) {
            $byCode = [];
            foreach ($slip['items'] ?? [] as $it) {
                $code = (string) ($it['item_code'] ?? '');
                $byCode[$code] = ($byCode[$code] ?? 0.0) + (float) ($it['amount'] ?? 0.0);
            }

            $jknCo = round($byCode['BPJS_JKN_CO'] ?? 0.0, 2);
            $jknEmp = round($byCode['BPJS_JKN_EMP'] ?? 0.0, 2);
            $jhtCo = round($byCode['BPJS_JHT_CO'] ?? 0.0, 2);
            $jhtEmp = round($byCode['BPJS_JHT_EMP'] ?? 0.0, 2);
            $jpCo = round($byCode['BPJS_JP_CO'] ?? 0.0, 2);
            $jpEmp = round($byCode['BPJS_JP_EMP'] ?? 0.0, 2);
            $jkkCo = round($byCode['BPJS_JKK_CO'] ?? 0.0, 2);
            $jkmCo = round($byCode['BPJS_JKM_CO'] ?? 0.0, 2);

            $kesCo = $jknCo;
            $kesEmp = $jknEmp;
            $kesTotal = round($kesCo + $kesEmp, 2);

            $tkCo = round($jhtCo + $jpCo + $jkkCo + $jkmCo, 2);
            $tkEmp = round($jhtEmp + $jpEmp, 2);
            $tkTotal = round($tkCo + $tkEmp, 2);

            $totalCo = round($kesCo + $tkCo, 2);
            $totalEmp = round($kesEmp + $tkEmp, 2);
            $grand = round($totalCo + $totalEmp, 2);

            $summary['kesehatan_co'] = round($summary['kesehatan_co'] + $kesCo, 2);
            $summary['kesehatan_emp'] = round($summary['kesehatan_emp'] + $kesEmp, 2);
            $summary['kesehatan_total'] = round($summary['kesehatan_total'] + $kesTotal, 2);
            $summary['ketenagakerjaan_co'] = round($summary['ketenagakerjaan_co'] + $tkCo, 2);
            $summary['ketenagakerjaan_emp'] = round($summary['ketenagakerjaan_emp'] + $tkEmp, 2);
            $summary['ketenagakerjaan_total'] = round($summary['ketenagakerjaan_total'] + $tkTotal, 2);
            $summary['grand_total'] = round($summary['grand_total'] + $grand, 2);

            $rows[] = [
                'employee_number' => $slip['employee_number'] ?? '-',
                'employee_name' => $slip['employee_name'] ?? '-',
                'jkn_co' => $jknCo,
                'jkn_emp' => $jknEmp,
                'jht_co' => $jhtCo,
                'jht_emp' => $jhtEmp,
                'jp_co' => $jpCo,
                'jp_emp' => $jpEmp,
                'jkk_co' => $jkkCo,
                'jkm_co' => $jkmCo,
                'kesehatan_total' => $kesTotal,
                'ketenagakerjaan_total' => $tkTotal,
                'total_co' => $totalCo,
                'total_emp' => $totalEmp,
                'grand_total' => $grand,
            ];
        }

        return ['summary' => $summary, 'rows' => $rows];
    }
}
