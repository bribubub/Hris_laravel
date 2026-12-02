<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\DisciplinaryAction;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeBpjs;
use App\Models\EmployeeDocument;
use App\Models\EmployeeTaxProfile;
use App\Models\EmploymentPeriod;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleFourEmployeeTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'm4-tester-admin@hris.local',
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
     * @return array{company: Company, branch: Branch, dept: Department, pos1: Position, pos2: Position, activeStatusId: int, ptkpId: int, contractTypeId: int}
     */
    private function resolveOrgFixtures(): array
    {
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->firstOrFail();
        $positions = Position::query()->where('company_id', $company->id)->where('department_id', $dept->id)->get();
        $pos1 = $positions->firstOrFail();
        $pos2 = $positions->count() > 1 ? $positions->last() : $pos1;

        $activeStatusId = (int) LookupValue::query()
            ->where('category', 'employment_status')
            ->where('code', 'ACTIVE')
            ->value('id');
        $ptkpId = (int) LookupValue::query()
            ->where('category', 'ptkp_status')
            ->where('code', 'TK/0')
            ->value('id');
        $contractTypeId = (int) LookupValue::query()
            ->where('category', 'contract_type')
            ->where('code', 'PKWTT')
            ->value('id');

        return compact('company', 'branch', 'dept', 'pos1', 'pos2', 'activeStatusId', 'ptkpId', 'contractTypeId');
    }

    public function test_hire_employee_duplicate_nik_guard_assignment_mutation_and_rehire_flow(): void
    {
        $this->actingAsAdmin();
        $fx = $this->resolveOrgFixtures();

        // 1. Directory renders
        $this->get('/employees')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Employees/Index'));

        // 2. Atomic Onboarding Hire
        $response = $this->post('/employees', [
            'full_name' => 'Budi Santoso',
            'nickname' => 'Budi',
            'nik' => '3174011505950001',
            'company_id' => $fx['company']->id,
            'employee_number' => 'EMP-TEST-001',
            'hire_date' => '2026-01-10',
            'employment_status_id' => $fx['activeStatusId'],
            'branch_id' => $fx['branch']->id,
            'department_id' => $fx['dept']->id,
            'position_id' => $fx['pos1']->id,
            'ptkp_status_id' => $fx['ptkpId'],
            'tax_method' => 'gross',
            'npwp' => '12.345.678.9-012.000',
            'contract_type_id' => $fx['contractTypeId'],
            'contract_number' => 'PKWTT/2026/001',
        ]);

        $employee = Employee::query()->where('full_name', 'Budi Santoso')->firstOrFail();
        $response->assertRedirect("/employees/{$employee->public_id}");
        $this->assertSame('0001', $employee->nik_last4);

        // Verify v_current_assignments SQL view shows the active assignment
        $viewRow = DB::table('v_current_assignments')->where('employee_id', $employee->id)->first();
        $this->assertNotNull($viewRow);
        $this->assertSame('EMP-TEST-001', $viewRow->employee_number);

        // 3. Duplicate NIK is rejected with Rehire guidance
        $this->post('/employees', [
            'full_name' => 'Budi Santoso Duplicate',
            'nik' => '3174011505950001',
            'company_id' => $fx['company']->id,
            'employee_number' => 'EMP-TEST-002',
            'hire_date' => '2026-02-01',
            'employment_status_id' => $fx['activeStatusId'],
            'branch_id' => $fx['branch']->id,
            'department_id' => $fx['dept']->id,
            'position_id' => $fx['pos1']->id,
        ])->assertSessionHasErrors('nik');

        // 4. Effective-dated Mutasi/Promosi closes old assignment and creates new active one
        $period1 = EmploymentPeriod::query()->where('employee_id', $employee->id)->firstOrFail();

        $this->post("/employees/periods/{$period1->public_id}/assignments", [
            'branch_id' => $fx['branch']->id,
            'department_id' => $fx['dept']->id,
            'position_id' => $fx['pos2']->id,
            'effective_from' => '2026-03-01',
            'assignment_reason' => 'Promosi jabatan',
        ])->assertRedirect();

        $assignments = $period1->assignments()->orderBy('effective_from')->get();
        $this->assertCount(2, $assignments);
        $this->assertSame('2026-02-28', $assignments[0]->effective_to->toDateString());
        $this->assertNull($assignments[1]->effective_to);

        // 5. Rehire blocked while active period exists in same company
        $this->post("/employees/{$employee->public_id}/rehire", [
            'company_id' => $fx['company']->id,
            'employee_number' => 'EMP-TEST-REHIRE',
            'hire_date' => '2026-06-01',
            'employment_status_id' => $fx['activeStatusId'],
            'branch_id' => $fx['branch']->id,
            'department_id' => $fx['dept']->id,
            'position_id' => $fx['pos1']->id,
        ])->assertSessionHasErrors('company_id');

        // 6. End Period 1, then Rehire cleanly under same employee_id
        $this->patch("/employees/periods/{$period1->public_id}/end", [
            'termination_date' => '2026-05-31',
        ])->assertRedirect();

        $this->assertSame('2026-05-31', $period1->fresh()->termination_date->toDateString());

        $this->post("/employees/{$employee->public_id}/rehire", [
            'company_id' => $fx['company']->id,
            'employee_number' => 'EMP-TEST-REHIRE',
            'hire_date' => '2026-09-01',
            'employment_status_id' => $fx['activeStatusId'],
            'branch_id' => $fx['branch']->id,
            'department_id' => $fx['dept']->id,
            'position_id' => $fx['pos2']->id,
        ])->assertRedirect();

        $period2 = EmploymentPeriod::query()
            ->where('employee_id', $employee->id)
            ->where('employee_number', 'EMP-TEST-REHIRE')
            ->firstOrFail();

        $this->assertTrue($period2->is_rehire);
        $this->assertSame($period1->id, $period2->rehire_from_period_id);
        $this->assertNull($period2->termination_date);
    }

    public function test_pii_encryption_reveal_audit_private_file_upload_and_sp_tracking(): void
    {
        Storage::fake('local');

        $admin = $this->actingAsAdmin();
        $fx = $this->resolveOrgFixtures();

        $this->post('/employees', [
            'full_name' => 'Siti Rahma',
            'nik' => '3273012204940007',
            'company_id' => $fx['company']->id,
            'employee_number' => 'EMP-PII-001',
            'hire_date' => '2026-01-05',
            'employment_status_id' => $fx['activeStatusId'],
            'branch_id' => $fx['branch']->id,
            'department_id' => $fx['dept']->id,
            'position_id' => $fx['pos1']->id,
        ])->assertRedirect();

        $employee = Employee::query()->where('full_name', 'Siti Rahma')->firstOrFail();
        $period = EmploymentPeriod::query()->where('employee_id', $employee->id)->firstOrFail();

        // Add Tax Profile, BPJS, and two Bank Accounts (testing single primary constraint)
        $this->post("/employees/{$employee->public_id}/tax-profiles", [
            'npwp' => '55.444.333.2-111.000',
            'ptkp_status_id' => $fx['ptkpId'],
            'tax_method' => 'gross_up',
            'effective_from' => '2026-01-05',
        ])->assertRedirect();

        $this->post("/employees/{$employee->public_id}/bpjs", [
            'bpjs_program_code' => 'JKN',
            'card_number' => '0001234567890',
            'enrolled_at' => '2026-01-05',
        ])->assertRedirect();

        $bank = Bank::query()->firstOrFail();
        $this->post("/employees/{$employee->public_id}/bank-accounts", [
            'bank_id' => $bank->id,
            'account_holder_name' => 'Siti Rahma',
            'account_number' => '1234567890',
            'is_primary' => true,
        ])->assertRedirect();

        $this->post("/employees/{$employee->public_id}/bank-accounts", [
            'bank_id' => $bank->id,
            'account_holder_name' => 'Siti Rahma',
            'account_number' => '9876543210',
            'is_primary' => true,
        ])->assertRedirect();

        $this->assertSame(1, EmployeeBankAccount::query()->where('employee_id', $employee->id)->where('is_primary', true)->count());

        // Reveal PII endpoints decrypt exact values and write access_logs
        $taxProfile = EmployeeTaxProfile::query()->where('employee_id', $employee->id)->firstOrFail();
        $bpjs = EmployeeBpjs::query()->where('employee_id', $employee->id)->firstOrFail();
        $primaryBank = EmployeeBankAccount::query()->where('employee_id', $employee->id)->where('is_primary', true)->firstOrFail();

        $this->getJson("/employees/{$employee->public_id}/pii/nik")
            ->assertOk()
            ->assertJson(['value' => '3273012204940007']);
        $this->getJson("/employees/{$employee->public_id}/pii/npwp/{$taxProfile->id}")
            ->assertOk()
            ->assertJson(['value' => '55.444.333.2-111.000']);
        $this->getJson("/employees/{$employee->public_id}/pii/bpjs/{$bpjs->id}")
            ->assertOk()
            ->assertJson(['value' => '0001234567890']);
        $this->getJson("/employees/{$employee->public_id}/pii/bank/{$primaryBank->id}")
            ->assertOk()
            ->assertJson(['value' => '9876543210']);

        $this->assertSame(
            4,
            AccessLog::query()->where('user_id', $admin->id)->where('action', 'reveal_pii')->count()
        );

        // Private Document Upload & Authenticated Download
        $docType = DocumentType::query()->firstOrFail();
        $fakePdf = UploadedFile::fake()->create('ktp-siti.pdf', 50, 'application/pdf');

        $this->post("/employees/{$employee->public_id}/documents", [
            'document_type_id' => $docType->id,
            'document_number' => 'DOC-KTP-01',
            'file' => $fakePdf,
        ])->assertRedirect();

        $doc = EmployeeDocument::query()->where('employee_id', $employee->id)->with('file')->firstOrFail();
        $this->assertNotNull($doc->file->checksum_sha256);
        Storage::disk('local')->assertExists($doc->file->storage_key);

        $this->get("/files/{$doc->file->public_id}/download")->assertOk();

        // Disciplinary Action (SP1) auto-sets valid_until = effective_from + 6 months
        $sp1Id = LookupValue::query()->where('category', 'disciplinary_type')->where('code', 'SP1')->value('id');
        $this->post("/employees/periods/{$period->public_id}/disciplinary", [
            'disciplinary_type_id' => $sp1Id,
            'reference_number' => 'SP1/2026/001',
            'effective_from' => '2026-02-01',
            'reason' => 'Terlambat berulang tanpa keterangan.',
        ])->assertRedirect();

        $sp = DisciplinaryAction::query()->where('employment_period_id', $period->id)->firstOrFail();
        $this->assertSame('2026-08-01', $sp->valid_until->toDateString());

        // Detail 360 page renders cleanly with all loaded sections
        $this->get("/employees/{$employee->public_id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employees/Show')
                ->where('employee.full_name', 'Siti Rahma')
                ->where('employee.nik_masked', '••••0007')
                ->has('employee.documents', 1)
                ->has('employee.bank_accounts', 2)
                ->has('employee.employment_periods.0.disciplinary_actions', 1)
            );
    }
}
