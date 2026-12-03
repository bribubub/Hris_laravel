<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\Announcement;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\Company;
use App\Models\CompanyAsset;
use App\Models\Employee;
use App\Models\EmployeeCertification;
use App\Models\EmployeeChecklist;
use App\Models\EmployeeSalary;
use App\Models\EmployeeSalaryComponent;
use App\Models\EmploymentPeriod;
use App\Models\FinalSettlement;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\LookupValue;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\Termination;
use App\Models\TerminationType;
use App\Models\Training;
use App\Models\TrainingBond;
use App\Models\TrainingEnrollment;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Security\PiiCipher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleTenOperationsTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'm10-ops-admin@hris.local',
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        $this->actingAs($user);

        return $user;
    }

    /**
     * @return array{employee: Employee, period: EmploymentPeriod, employeeUser: User}
     */
    private function createTestEmployee(Company $company, string $hireDate = '2023-01-01'): array
    {
        $cipher = app(PiiCipher::class);
        $nik = $cipher->pack('3171029901010010');
        $statusId = LookupValue::query()->where('category', 'employment_status')->value('id');

        $employee = Employee::query()->create([
            'full_name' => 'Budi Santoso M10',
            'nik_encrypted' => $nik['encrypted'],
            'nik_hash' => $nik['hash'],
            'nik_last4' => $nik['last4'],
            'birth_date' => '1992-05-10',
            'gender' => 'M',
        ]);

        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'employee_number' => 'EMP-M10-' . random_int(1000, 9999),
            'hire_date' => $hireDate,
            'employment_status_id' => $statusId,
            'is_rehire' => false,
        ]);

        $empUser = User::query()->create([
            'employee_id' => $employee->id,
            'email' => 'budi.m10.' . random_int(100, 999) . '@hris.local',
            'password_hash' => Hash::make('EmpPass#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $empRoleId = Role::query()->where('code', 'EMPLOYEE')->value('id');
        UserRole::query()->create(['user_id' => $empUser->id, 'role_id' => $empRoleId]);

        return ['employee' => $employee, 'period' => $period, 'employeeUser' => $empUser];
    }

    public function test_assets_bast_serial_number_validation_single_borrower_and_return(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();

        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $laptopCat = AssetCategory::query()->where('code', 'LAPTOP')->firstOrFail();
        ['period' => $period] = $this->createTestEmployee($company);

        // 1. Page renders via Inertia
        $this->get('/operations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Operations/Index'));

        // 2. Laptop requires serial_number
        $this->post('/operations/assets', [
            'company_id' => $company->id,
            'asset_category_id' => $laptopCat->id,
            'asset_tag' => 'M10-LTP-NOSN',
            'name' => 'Dell XPS 15',
            'serial_number' => '',
        ])->assertSessionHasErrors('serial_number');

        // 3. Create valid asset
        $this->post('/operations/assets', [
            'company_id' => $company->id,
            'asset_category_id' => $laptopCat->id,
            'asset_tag' => 'M10-LTP-999',
            'name' => 'Dell XPS 15 9530',
            'serial_number' => 'SN-XPS-999',
            'purchase_price' => 28000000,
        ])->assertRedirect();

        $asset = CompanyAsset::query()->where('asset_tag', 'M10-LTP-999')->firstOrFail();
        $this->assertSame('available', $asset->asset_status);

        // 4. Assign with private BAST PDF
        $bastFile = UploadedFile::fake()->createWithContent('bast-serah.pdf', '%PDF-1.4 fake bast');
        $this->post("/operations/assets/{$asset->id}/assign", [
            'employment_period_id' => $period->id,
            'assigned_at' => '2026-03-01',
            'condition_on_assign' => 'Baru & Lengkap',
            'handover_file' => $bastFile,
        ])->assertRedirect()->assertSessionHas('success');

        $asset->refresh();
        $this->assertSame('assigned', $asset->asset_status);
        $assignment = AssetAssignment::query()->where('company_asset_id', $asset->id)->firstOrFail();
        $this->assertNotNull($assignment->handover_file_id);
        Storage::disk('local')->assertExists($assignment->handoverFile->storage_key);

        // 5. Second assignment blocked while still out
        $this->post("/operations/assets/{$asset->id}/assign", [
            'employment_period_id' => $period->id,
            'assigned_at' => '2026-03-02',
            'condition_on_assign' => 'Baik',
        ])->assertRedirect()->assertSessionHas('error');

        // 6. Return asset -> becomes available again
        $this->post("/operations/asset-assignments/{$assignment->id}/return", [
            'returned_at' => '2026-03-20',
            'condition_on_return' => 'Baik tanpa cacat',
            'next_asset_status' => 'available',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('available', $asset->fresh()->asset_status);
        $this->assertSame('2026-03-20', $assignment->fresh()->returned_at->format('Y-m-d'));
    }

    public function test_training_auto_certification_offboarding_clearance_pp35_settlement_and_user_deactivation(): void
    {
        Storage::fake('local');
        $admin = $this->actingAsAdmin();

        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        ['employee' => $employee, 'period' => $period, 'employeeUser' => $empUser] = $this->createTestEmployee($company, '2023-01-01');

        // Setup fixed monthly wage Rp 10,000,000
        $gajiPokok = SalaryComponent::query()->where('company_id', $company->id)->where('code', 'BASIC')->first()
            ?? SalaryComponent::query()->where('company_id', $company->id)->where('is_fixed_wage', true)->firstOrFail();

        $empSal = EmployeeSalary::query()->create([
            'employment_period_id' => $period->id,
            'effective_from' => '2023-01-01',
            'approved_by' => $admin->id,
        ]);
        EmployeeSalaryComponent::query()->create([
            'employee_salary_id' => $empSal->id,
            'salary_component_id' => $gajiPokok->id,
            'amount' => 10000000.00,
        ]);

        // Setup unused annual leave (5 days = 2400 minutes)
        $annualLeave = LeaveType::query()->where('company_id', $company->id)->where('code', 'ANNUAL')->firstOrFail();
        LeaveBalance::query()->create([
            'employment_period_id' => $period->id,
            'leave_type_id' => $annualLeave->id,
            'period_year' => 2026,
            'valid_from' => '2026-01-01',
            'expires_at' => '2026-12-31',
            'entitled_minutes' => 5760,
            'carried_over_minutes' => 0,
            'reserved_minutes' => 0,
            'used_minutes' => 3360,
            'balance_minutes' => 2400,
        ]);

        // Setup active loan (remaining Rp 2,000,000)
        $loan = Loan::query()->create([
            'employment_period_id' => $period->id,
            'loan_number' => 'LN-M10-' . random_int(1000, 9999),
            'principal_amount' => 4000000,
            'interest_rate' => 0,
            'total_payable' => 4000000,
            'remaining_balance' => 2000000,
            'tenor_months' => 4,
            'start_deduction_month' => '2026-05-01',
            'status' => 'active',
            'approved_by' => $admin->id,
        ]);
        LoanInstallment::query()->create([
            'loan_id' => $loan->id,
            'installment_no' => 1,
            'due_month' => '2026-08-01',
            'principal_portion' => 2000000,
            'interest_portion' => 0,
            'total_amount' => 2000000,
            'status' => 'scheduled',
        ]);

        // Setup Training + Pro-Rata Training Bond (100 days: 2026-05-15 to 2026-08-23, Rp 10,000,000)
        $this->post('/operations/trainings', [
            'company_id' => $company->id,
            'code' => 'TRN-M10-TEST',
            'title' => 'Enterprise Architecture Certification',
            'provider' => 'TOGAF Partner',
            'training_type' => 'external',
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-05',
            'cost_per_participant' => 10000000,
            'has_bond' => true,
        ])->assertRedirect();

        $training = Training::query()->where('code', 'TRN-M10-TEST')->firstOrFail();

        $this->post("/operations/trainings/{$training->id}/enroll", [
            'employment_period_id' => $period->id,
            'create_bond' => true,
            'bond_start_date' => '2026-05-01',
            'bond_end_date' => '2026-08-09', // 100 days
            'total_penalty_amount' => 10000000,
            'is_prorated' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $enrollment = TrainingEnrollment::query()->where('training_id', $training->id)->firstOrFail();
        $bond = TrainingBond::query()->where('training_enrollment_id', $enrollment->id)->firstOrFail();
        $this->assertSame('active', $bond->status);

        // Complete training with auto-certification hook
        $this->post("/operations/training-enrollments/{$enrollment->id}/result", [
            'status' => 'completed',
            'score' => 95,
            'completed_at' => '2026-05-05',
            'issue_certification' => true,
            'cert_credential_number' => 'TOGAF-2026-888',
        ])->assertRedirect()->assertSessionHas('success');

        $enrollment->refresh();
        $this->assertSame('completed', $enrollment->status);
        $this->assertNotNull($enrollment->certification_id);
        $this->assertTrue(
            EmployeeCertification::query()
                ->where('id', $enrollment->certification_id)
                ->where('employee_id', $employee->id)
                ->where('credential_number', 'TOGAF-2026-888')
                ->exists()
        );

        // Assign an unreturned laptop to verify clearance blocker
        $laptopCat = AssetCategory::query()->where('code', 'LAPTOP')->firstOrFail();
        $asset = CompanyAsset::query()->create([
            'company_id' => $company->id,
            'asset_category_id' => $laptopCat->id,
            'asset_tag' => 'M10-OFF-LTP',
            'name' => 'MacBook Pro Offboard',
            'serial_number' => 'SN-OFF-001',
            'asset_status' => 'assigned',
        ]);
        $assetAssignment = AssetAssignment::query()->create([
            'company_asset_id' => $asset->id,
            'employment_period_id' => $period->id,
            'assigned_at' => '2025-01-10',
            'condition_on_assign' => 'Baik',
            'assigned_by' => $admin->id,
        ]);

        // Initiate LAYOFF (PP35_EFFICIENCY) on 2026-07-01 (~3.5 years tenure => UP 4x, UPMK 2x)
        $layoffType = TerminationType::query()->where('code', 'LAYOFF')->firstOrFail();
        $this->post('/operations/terminations', [
            'employment_period_id' => $period->id,
            'termination_type_id' => $layoffType->id,
            'effective_termination_date' => '2026-07-01',
            'reason' => 'Efisiensi unit bisnis',
            'is_eligible_for_rehire' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $termination = Termination::query()->where('employment_period_id', $period->id)->firstOrFail();
        $checklists = EmployeeChecklist::query()->where('termination_id', $termination->id)->get();
        $this->assertGreaterThan(0, $checklists->count());

        // Attempting clearance = completed MUST fail while blocking checklists & asset remain unreturned
        $this->patch("/operations/terminations/{$termination->id}/clearance", [
            'clearance_status' => 'completed',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('in_progress', $termination->fresh()->clearance_status);

        // Complete all blocking checklists AND return asset
        foreach ($checklists as $chk) {
            $this->patch("/operations/employee-checklists/{$chk->id}", ['status' => 'completed'])->assertRedirect();
        }
        $this->post("/operations/asset-assignments/{$assetAssignment->id}/return", [
            'returned_at' => '2026-06-30',
            'condition_on_return' => 'Baik',
            'next_asset_status' => 'available',
        ])->assertRedirect();

        // Now clearance = completed succeeds!
        $this->patch("/operations/terminations/{$termination->id}/clearance", [
            'clearance_status' => 'completed',
            'exit_interview_notes' => 'Exit interview selesai dengan baik.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('completed', $termination->fresh()->clearance_status);

        // Calculate PP 35/2021 Final Settlement
        $this->post("/operations/terminations/{$termination->id}/settlement", [])
            ->assertRedirect()
            ->assertSessionHas('success');

        $settlement = FinalSettlement::query()->with('items')->where('termination_id', $termination->id)->firstOrFail();
        // UP = 4 * 10jt = 40jt; UPMK = 2 * 10jt = 20jt; total severance+UPMK = 60jt => PP 68/2009 final tax = (60jt - 50jt) * 5% = 500,000
        $this->assertSame(500000.0, (float) $settlement->pph21_final_severance);
        $this->assertTrue($settlement->items->contains('item_category', 'severance'));
        $this->assertTrue($settlement->items->contains('item_category', 'upmk'));
        $this->assertTrue($settlement->items->contains('item_category', 'unused_leave'));
        $this->assertTrue($settlement->items->contains('item_category', 'loan_payoff'));
        $this->assertTrue($settlement->items->contains('item_category', 'training_bond_penalty'));

        // Approve & mark paid -> settles loan, settles breached bond, stamps termination_date, deactivates employee user!
        $this->post("/operations/final-settlements/{$settlement->id}/approve", ['mark_paid' => true])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('paid', $settlement->fresh()->status);
        $this->assertSame('paid_off', $loan->fresh()->status);
        $this->assertSame(0.0, (float) $loan->fresh()->remaining_balance);
        $this->assertSame('settled_early', LoanInstallment::query()->where('loan_id', $loan->id)->value('status'));
        $this->assertSame('breached_settled', $bond->fresh()->status);
        $this->assertSame('2026-07-01', $period->fresh()->termination_date->format('Y-m-d'));
        $this->assertSame(User::STATUS_INACTIVE, $empUser->fresh()->status);
    }

    public function test_portal_mandatory_policy_publish_employee_acknowledge_and_private_download(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();

        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        ['employee' => $employee, 'employeeUser' => $empUser] = $this->createTestEmployee($company);

        $pdf = UploadedFile::fake()->createWithContent('policy-2026.pdf', '%PDF-1.4 policy content');

        $this->post('/portal/announcements', [
            'company_id' => $company->id,
            'announcement_type' => 'policy',
            'title' => 'Kebijakan Keamanan Informasi v3',
            'content' => 'Wajib dipatuhi seluruh karyawan.',
            'policy_version' => 'v3.0',
            'requires_ack' => true,
            'publish_now' => true,
            'attachment' => $pdf,
        ])->assertRedirect()->assertSessionHas('success');

        $announcement = Announcement::query()->where('title', 'Kebijakan Keamanan Informasi v3')->firstOrFail();
        $this->assertNotNull($announcement->file_id);

        // Switch to regular EMPLOYEE user
        $this->actingAs($empUser);

        $this->get('/portal')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Portal/Index'));

        // Download private policy attachment & confirm access_logs recorded
        $this->get("/portal/announcements/{$announcement->id}/download")->assertOk();
        $this->assertTrue(
            AccessLog::query()
                ->where('user_id', $empUser->id)
                ->where('resource_type', 'announcement_attachment')
                ->where('resource_id', $announcement->file_id)
                ->exists()
        );

        // Acknowledge policy
        $this->post("/portal/announcements/{$announcement->id}/acknowledge", ['acknowledge' => true])
            ->assertRedirect()
            ->assertSessionHas('success');

        $readRow = DB::table('announcement_reads')
            ->where('announcement_id', $announcement->id)
            ->where('employee_id', $employee->id)
            ->first();

        $this->assertNotNull($readRow);
        $this->assertNotNull($readRow->read_at);
        $this->assertNotNull($readRow->acknowledged_at);
    }
}
