<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\Bank;
use App\Models\BpjsRate;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeBpjs;
use App\Models\EmployeeTaxProfile;
use App\Models\EmploymentPeriod;
use App\Models\Loan;
use App\Models\LookupValue;
use App\Models\PaymentBatch;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Position;
use App\Models\Pph21Annual;
use App\Models\Pph21Monthly;
use App\Models\PtkpValue;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\TerRate;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Payroll\Pph21CalculatorService;
use App\Services\Security\PiiCipher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleNinePayrollTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'm9-payroll-admin@hris.local',
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        $this->actingAs($user);

        return $user;
    }

    public function test_pph21_ter_pp58_2023_gross_gross_up_and_uu_hpp_progressive_brackets(): void
    {
        $this->assertSame(125, TerRate::query()->count());

        $taxSvc = app(Pph21CalculatorService::class);
        $tk0 = PtkpValue::query()->where('code', 'TK/0')->firstOrFail();
        $k3 = PtkpValue::query()->where('code', 'K/3')->firstOrFail();

        // Category A at Rp 10,000,000 => 2.00% = Rp 200,000
        $grossRes = $taxSvc->calculateMonthlyTer(10000000, $tk0, 'gross', '2026-12-01');
        $this->assertSame(0.02, $grossRes['ter_rate']);
        $this->assertSame(200000.0, $grossRes['pph21_amount']);
        $this->assertSame(0.0, $grossRes['tax_allowance_gross_up']);

        // Category C at Rp 6,600,000 => 0.00%
        $zeroRes = $taxSvc->calculateMonthlyTer(6600000, $k3, 'gross', '2026-12-01');
        $this->assertSame(0.0, $zeroRes['pph21_amount']);

        // Gross-Up convergence: allowance == pph21_amount
        $grossUpRes = $taxSvc->calculateMonthlyTer(10000000, $tk0, 'gross_up', '2026-12-01');
        $this->assertGreaterThan(200000.0, $grossUpRes['pph21_amount']);
        $this->assertSame($grossUpRes['pph21_amount'], $grossUpRes['tax_allowance_gross_up']);

        // UU HPP progressive brackets: PKP 100,000,000 => 60M * 5% (3M) + 40M * 15% (6M) = 9,000,000
        $prog = $taxSvc->calculateAnnualProgressive(100000500, '2026-12-31');
        $this->assertSame(100000000.0, $prog['pkp_rounded']);
        $this->assertSame(9000000.0, $prog['annual_pph21']);
    }

    public function test_end_to_end_payroll_run_bpjs_natura_loan_finalize_bank_batch_and_1721a1(): void
    {
        Storage::fake('local');
        $admin = $this->actingAsAdmin();
        $cipher = app(PiiCipher::class);

        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->firstOrFail();
        $pos = Position::query()->where('company_id', $company->id)->where('department_id', $dept->id)->firstOrFail();
        $activeStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');
        $tk0StatusId = LookupValue::query()->where('category', 'ptkp_status')->where('code', 'TK/0')->value('id');

        $nikPacked = $cipher->pack('3174010101900909');
        $emp = Employee::query()->create([
            'full_name' => 'Andi Payroll Tester',
            'nik_encrypted' => $nikPacked['encrypted'],
            'nik_hash' => $nikPacked['hash'],
            'nik_last4' => $nikPacked['last4'],
        ]);

        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $emp->id,
            'employee_number' => 'PAY-EMP-001',
            'hire_date' => '2026-01-01',
            'employment_status_id' => $activeStatusId,
        ]);

        EmployeeAssignment::query()->create([
            'employment_period_id' => $period->id,
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        EmployeeTaxProfile::query()->create([
            'employee_id' => $emp->id,
            'ptkp_status_id' => $tk0StatusId,
            'tax_method' => 'gross',
            'effective_from' => '2026-01-01',
        ]);

        $bank = Bank::query()->firstOrFail();
        $acctPacked = $cipher->pack('8880123456');
        EmployeeBankAccount::query()->create([
            'employee_id' => $emp->id,
            'bank_id' => $bank->id,
            'account_holder_name' => 'Andi Payroll Tester',
            'account_number_encrypted' => $acctPacked['encrypted'],
            'account_number_hash' => $acctPacked['hash'],
            'account_number_last4' => $acctPacked['last4'],
            'is_primary' => true,
        ]);

        // 1. Dashboard loads & writes access_logs
        $this->get('/payroll')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/Index')
                ->where('complianceStats.terRatesCount', 125)
            );
        $this->assertTrue(AccessLog::query()->where('user_id', $admin->id)->where('action', 'view_salary')->exists());

        // 2. Set Salary Package (BASIC 10,000,000 + NATURA_CAR 1,000,000 non-cash)
        $basicId = SalaryComponent::query()->where('company_id', $company->id)->where('code', 'BASIC')->value('id');
        $naturaId = SalaryComponent::query()->where('company_id', $company->id)->where('code', 'NATURA_CAR')->value('id');

        $this->post('/payroll/salary-packages', [
            'employment_period_id' => $period->id,
            'effective_from' => '2026-01-01',
            'change_reason' => 'Paket awal',
            'components' => [
                ['salary_component_id' => $basicId, 'amount' => 10000000],
                ['salary_component_id' => $naturaId, 'amount' => 1000000],
            ],
        ])->assertRedirect();

        // 3. Create 6-month Loan (6,000,000 => 1,000,000/month starting 2026-12-01)
        $this->post('/payroll/loans', [
            'employment_period_id' => $period->id,
            'principal_amount' => 6000000,
            'interest_rate' => 0,
            'tenor_months' => 6,
            'start_deduction_month' => '2026-12-01',
        ])->assertRedirect();

        $loan = Loan::query()->where('employment_period_id', $period->id)->firstOrFail();
        $this->assertSame(6000000.0, $loan->remaining_balance);

        // 4. Open Payroll Period 2026-12 & Create Regular Run
        $this->post('/payroll/periods', [
            'company_id' => $company->id,
            'period_year' => 2026,
            'period_month' => 12,
            'attendance_start_date' => '2026-11-26',
            'attendance_end_date' => '2026-12-25',
        ])->assertRedirect();

        $payPeriod = PayrollPeriod::query()->where('company_id', $company->id)->where('period_year', 2026)->where('period_month', 12)->firstOrFail();

        $this->post('/payroll/runs', [
            'payroll_period_id' => $payPeriod->id,
            'run_code' => 'REG-202612-TEST',
            'run_type' => 'regular',
            'pay_date' => '2026-12-25',
        ])->assertRedirect();

        $run = PayrollRun::query()->where('run_code', 'REG-202612-TEST')->firstOrFail();

        // 5. Calculate Payroll Run
        $this->post("/payroll/runs/{$run->public_id}/calculate")->assertRedirect();

        $slip = Payslip::query()->where('payroll_run_id', $run->id)->where('employment_period_id', $period->id)->firstOrFail();
        $this->assertSame(10000000.0, $slip->gross_earnings);
        $this->assertSame(1000000.0, $slip->total_non_cash_benefits);
        $this->assertGreaterThan(0.0, $slip->pph21_amount);
        $this->assertGreaterThan(0.0, $slip->total_employer_contributions);

        // Taxable gross includes BASIC (10M) + NATURA (1M) + Employer JKN (400k) + JKK Tier 1 (24k) + JKM (30k) = 11,454,000
        $pphMonthly = Pph21Monthly::query()->where('payslip_id', $slip->id)->firstOrFail();
        $this->assertSame(11454000.0, $pphMonthly->gross_taxable_income);
        $this->assertSame('A', $pphMonthly->ter_category);

        // 6. Finalize Run -> locks payslips & deducts loan installment (remaining 6M -> 5M)
        $this->post("/payroll/runs/{$run->public_id}/finalize")->assertRedirect();

        $this->assertSame(PayrollRun::STATUS_FINALIZED, $run->fresh()->status);
        $this->assertTrue($slip->fresh()->is_locked);
        $this->assertSame(5000000.0, $loan->fresh()->remaining_balance);

        // Finalized run cannot be recalculated
        $this->post("/payroll/runs/{$run->public_id}/calculate")->assertSessionHasErrors('run');

        // 7. Generate Bank Transfer Payment Batch CSV in private storage
        $this->post("/payroll/runs/{$run->public_id}/payment-batch", [
            'source_bank_id' => $bank->id,
        ])->assertRedirect();

        $batch = PaymentBatch::query()->with('exportFile')->where('payroll_run_id', $run->id)->firstOrFail();
        $this->assertSame(1, $batch->total_items);
        $this->assertSame($slip->net_take_home_pay, $batch->total_amount);
        Storage::disk('local')->assertExists($batch->exportFile->storage_key);
        $csv = Storage::disk('local')->get($batch->exportFile->storage_key);
        $this->assertStringContainsString('8880123456', $csv);

        // 8. Generate 1721-A1 Annual Recalculation
        $this->post('/payroll/annual-tax', [
            'employment_period_id' => $period->id,
            'tax_year' => 2026,
        ])->assertRedirect();

        $annual = Pph21Annual::query()->where('employment_period_id', $period->id)->where('tax_year', 2026)->firstOrFail();
        $this->assertSame('1721-A1-2026-PAY-EMP-001', $annual->bukti_potong_number);
        $this->assertSame(11454000.0, $annual->annual_gross_income);
    }

    public function test_bpjs_tab_rate_management_enrollment_filter_and_csv_export(): void
    {
        $admin = $this->actingAsAdmin();
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'HO-JKT')->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->firstOrFail();
        $pos = Position::query()->where('company_id', $company->id)->where('department_id', $dept->id)->firstOrFail();
        $activeStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');
        $tk0 = PtkpValue::query()->where('code', 'TK/0')->firstOrFail();

        // 1. Add a new effective-dated JP wage cap (auto-closes previous open JP rate)
        $this->post('/payroll/bpjs-rates', [
            'bpjs_program_code' => 'JP',
            'employer_rate_pct' => 2.0,
            'employee_rate_pct' => 1.0,
            'wage_cap_amount' => 11000000,
            'effective_from' => '2026-03-01',
            'regulation_ref' => 'SE BPJS TK Cap JP 2026',
        ])->assertRedirect()->assertSessionHas('success');

        $newJp = BpjsRate::query()->where('bpjs_program_code', 'JP')->whereDate('effective_from', '2026-03-01')->firstOrFail();
        $this->assertSame(11000000.0, $newJp->wage_cap_amount);
        $this->assertTrue(
            BpjsRate::query()->where('bpjs_program_code', 'JP')->whereDate('effective_to', '2026-02-28')->exists()
        );

        // 2. Employee with explicit employee_bpjs (JKN active, JP inactive -> only JKN computed!)
        $cipher = app(PiiCipher::class);
        $nik = $cipher->pack('3171029909090099');
        $emp = Employee::query()->create([
            'full_name' => 'Siti BPJS Selective',
            'nik_encrypted' => $nik['encrypted'],
            'nik_hash' => $nik['hash'],
            'nik_last4' => $nik['last4'],
            'birth_date' => '1994-09-09',
            'gender' => 'F',
        ]);
        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $emp->id,
            'employee_number' => 'BPJS-EMP-001',
            'hire_date' => '2025-01-01',
            'employment_status_id' => $activeStatusId,
            'is_rehire' => false,
        ]);
        EmployeeAssignment::query()->create([
            'employment_period_id' => $period->id,
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'effective_from' => '2025-01-01',
            'assignment_reason' => 'Initial',
        ]);
        EmployeeTaxProfile::query()->create([
            'employee_id' => $emp->id,
            'ptkp_status_id' => $tk0->id,
            'tax_method' => 'gross',
            'effective_from' => '2025-01-01',
        ]);

        $jknCard = $cipher->pack('0001234567890');
        EmployeeBpjs::query()->create([
            'employee_id' => $emp->id,
            'bpjs_program_code' => 'JKN',
            'card_number_encrypted' => $jknCard['encrypted'],
            'card_number_hash' => $jknCard['hash'],
            'card_number_last4' => $jknCard['last4'],
            'enrolled_at' => '2025-01-01',
            'is_active' => true,
        ]);
        $jpCard = $cipher->pack('9901234567890');
        EmployeeBpjs::query()->create([
            'employee_id' => $emp->id,
            'bpjs_program_code' => 'JP',
            'card_number_encrypted' => $jpCard['encrypted'],
            'card_number_hash' => $jpCard['hash'],
            'card_number_last4' => $jpCard['last4'],
            'enrolled_at' => '2025-01-01',
            'is_active' => false,
        ]);

        $basic = SalaryComponent::query()->where('company_id', $company->id)->where('code', 'BASIC')->firstOrFail();
        $this->post('/payroll/salary-packages', [
            'employment_period_id' => $period->id,
            'effective_from' => '2026-01-01',
            'components' => [['salary_component_id' => $basic->id, 'amount' => 10000000]],
        ])->assertRedirect();

        $this->post('/payroll/periods', [
            'company_id' => $company->id,
            'period_year' => 2026,
            'period_month' => 4,
            'attendance_start_date' => '2026-03-21',
            'attendance_end_date' => '2026-04-20',
        ])->assertRedirect();
        $payPeriod = PayrollPeriod::query()->where('company_id', $company->id)->where('period_year', 2026)->where('period_month', 4)->firstOrFail();

        $this->post('/payroll/runs', [
            'payroll_period_id' => $payPeriod->id,
            'run_code' => 'REG-2026-04-BPJS',
            'run_type' => 'regular',
            'pay_date' => '2026-04-25',
        ])->assertRedirect();
        $run = PayrollRun::query()->where('run_code', 'REG-2026-04-BPJS')->firstOrFail();

        $this->post("/payroll/runs/{$run->public_id}/calculate")->assertRedirect();

        $slip = Payslip::query()->with('items')->where('payroll_run_id', $run->id)->where('employment_period_id', $period->id)->firstOrFail();
        $codes = $slip->items->pluck('item_code')->all();
        $this->assertContains('BPJS_JKN_CO', $codes);
        $this->assertContains('BPJS_JKN_EMP', $codes);
        $this->assertNotContains('BPJS_JP_CO', $codes);
        $this->assertNotContains('BPJS_JP_EMP', $codes);

        // 3. Visit /payroll?tab=bpjs and export CSV (logged in access_logs)
        $this->get("/payroll?tab=bpjs&run={$run->public_id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/Index')
                ->where('activeTab', 'bpjs')
                ->has('bpjsRates')
                ->has('bpjsReport.rows')
            );

        $csvRes = $this->get("/payroll/runs/{$run->public_id}/bpjs-export?agency=kesehatan");
        $csvRes->assertOk();
        $this->assertStringContainsString('BPJS-EMP-001', $csvRes->streamedContent());
        $this->assertTrue(
            AccessLog::query()
                ->where('user_id', $admin->id)
                ->where('resource_type', 'bpjs_report')
                ->where('resource_id', $run->id)
                ->exists()
        );
    }
}
