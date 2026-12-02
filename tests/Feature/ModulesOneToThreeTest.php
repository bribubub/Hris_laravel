<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\JobLevel;
use App\Models\OfficeLocation;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\HrisInitialSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModulesOneToThreeTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsSuperAdmin(): User
    {
        $admin = User::query()
            ->where('email', HrisInitialSeeder::DEFAULT_ADMIN_EMAIL)
            ->firstOrFail();
        $admin->must_change_password = false;
        $admin->save();

        $this->actingAs($admin);

        return $admin;
    }

    public function test_module_1_master_data_index_and_crud_with_audit(): void
    {
        $admin = $this->actingAsSuperAdmin();

        $this->get('/master-data')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MasterData/Index')
                ->where('canManage', true)
                ->has('provinces', 38)
                ->has('banks', 20)
                ->has('lookupValues', 62)
            );

        $this->post('/master-data/banks', [
            'code' => '999',
            'name' => 'Bank Uji Nusantara',
            'bi_fast_code' => 'TESTIDJA',
            'swift_code' => 'TESTIDJA',
        ])->assertRedirect();

        $bank = Bank::query()->where('code', '999')->firstOrFail();
        $this->assertTrue($bank->is_active);

        $this->patch("/master-data/banks/{$bank->id}/toggle")->assertRedirect();
        $bank->refresh();
        $this->assertFalse($bank->is_active);

        $this->assertTrue(
            AuditLog::query()
                ->where('actor_user_id', $admin->id)
                ->where('entity_table', 'banks')
                ->where('entity_id', $bank->id)
                ->where('action', 'toggle_active')
                ->exists()
        );
    }

    public function test_employee_without_permission_receives_403_on_modules(): void
    {
        $employeeRoleId = Role::query()->where('code', 'EMPLOYEE')->value('id');

        $employeeUser = User::query()->create([
            'email' => 'basic.employee@hris.local',
            'password_hash' => Hash::make('StrongPass#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);

        UserRole::query()->create([
            'user_id' => $employeeUser->id,
            'role_id' => $employeeRoleId,
        ]);

        $this->actingAs($employeeUser);

        $this->get('/master-data')->assertForbidden();
        $this->get('/access-control')->assertForbidden();
        $this->get('/organization')->assertForbidden();
    }

    public function test_module_2_rbac_user_creation_scoping_and_role_permissions(): void
    {
        $admin = $this->actingAsSuperAdmin();
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->firstOrFail();
        $hrRole = Role::query()->where('code', 'HR_ADMIN')->firstOrFail();

        $this->get('/access-control')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/Index')
                ->where('canManage', true)
                ->has('roles')
                ->has('permissions')
            );

        // Create scoped HR Admin user
        $this->post('/access-control/users', [
            'email' => 'hr.jkt@hris.local',
            'password' => 'HrJakarta#2026!',
            'role_id' => $hrRole->id,
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'must_change_password' => true,
        ])->assertRedirect();

        $hrUser = User::query()->where('email', 'hr.jkt@hris.local')->firstOrFail();
        $this->assertStringStartsWith('$argon2id$', $hrUser->password_hash);
        $this->assertTrue($hrUser->hasRole('HR_ADMIN', $company->id, $branch->id));
        $this->assertFalse($hrUser->hasRole('HR_ADMIN', $company->id + 999));

        // Lock user via public_id route binding
        $this->patch("/access-control/users/{$hrUser->public_id}/status", [
            'status' => User::STATUS_LOCKED,
        ])->assertRedirect();

        $this->assertSame(User::STATUS_LOCKED, $hrUser->fresh()->status);

        // Cannot self-lock
        $this->patch("/access-control/users/{$admin->public_id}/status", [
            'status' => User::STATUS_LOCKED,
        ])->assertSessionHas('error');
        $this->assertSame(User::STATUS_ACTIVE, $admin->fresh()->status);

        // Create custom role and sync permissions
        $this->post('/access-control/roles', [
            'code' => 'BRANCH_AUDITOR',
            'name' => 'Branch Auditor',
            'description' => 'Read-only auditor',
        ])->assertRedirect();

        $customRole = Role::query()->where('code', 'BRANCH_AUDITOR')->firstOrFail();
        $auditPermId = Permission::query()->where('code', 'audit.view')->value('id');

        $this->put("/access-control/roles/{$customRole->id}/permissions", [
            'permission_ids' => [$auditPermId],
        ])->assertRedirect();

        $this->assertTrue($customRole->permissions()->where('permissions.id', $auditPermId)->exists());
    }

    public function test_module_3_organization_crud_pii_npwp_reveal_and_cross_company_guard(): void
    {
        $admin = $this->actingAsSuperAdmin();

        $this->get('/organization')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Organization/Index')
                ->where('canManage', true)
                ->where('canViewPii', true)
                ->has('companies')
                ->has('branches')
                ->has('officeLocations')
                ->has('departments')
                ->has('jobLevels')
                ->has('positions')
            );

        // Create company with encrypted NPWP
        $this->post('/organization/companies', [
            'code' => 'PTUJI',
            'name' => 'Uji Tech',
            'legal_name' => 'PT Uji Teknologi Indonesia',
            'npwp' => '09.876.543.2-109.000',
            'default_jkk_risk_level' => 2,
            'default_tax_method' => 'gross_up',
        ])->assertRedirect();

        $company = Company::query()->where('code', 'PTUJI')->firstOrFail();
        $this->assertSame('9000', $company->npwp_last4);
        $this->assertNotNull($company->npwp_encrypted);

        // Reveal NPWP endpoint decrypts and writes access_logs
        $this->getJson("/organization/companies/{$company->public_id}/npwp")
            ->assertOk()
            ->assertJson(['npwp' => '09.876.543.2-109.000']);

        $this->assertTrue(
            AccessLog::query()
                ->where('user_id', $admin->id)
                ->where('resource_type', 'company_npwp')
                ->where('resource_id', $company->id)
                ->where('action', 'reveal_pii')
                ->exists()
        );

        // Create Branch -> OfficeLocation -> Department -> JobLevel -> Position
        $this->post('/organization/branches', [
            'company_id' => $company->id,
            'code' => 'SBY-01',
            'name' => 'Cabang Surabaya',
            'time_zone' => 'Asia/Jakarta',
            'jkk_risk_level' => 3,
            'is_head_office' => true,
        ])->assertRedirect();

        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'SBY-01')->firstOrFail();

        $this->post('/organization/office-locations', [
            'branch_id' => $branch->id,
            'name' => 'Kantor Tunjungan',
            'latitude' => -7.2623456,
            'longitude' => 112.7381234,
            'radius_meters' => 120,
        ])->assertRedirect();

        $this->assertTrue(OfficeLocation::query()->where('branch_id', $branch->id)->exists());

        $this->post('/organization/departments', [
            'company_id' => $company->id,
            'code' => 'OPS',
            'name' => 'Operations',
        ])->assertRedirect();
        $dept = Department::query()->where('company_id', $company->id)->where('code', 'OPS')->firstOrFail();

        $this->post('/organization/job-levels', [
            'company_id' => $company->id,
            'code' => 'L1',
            'name' => 'Associate',
            'rank_order' => 1,
        ])->assertRedirect();
        $level = JobLevel::query()->where('company_id', $company->id)->where('code', 'L1')->firstOrFail();

        $this->post('/organization/positions', [
            'company_id' => $company->id,
            'department_id' => $dept->id,
            'job_level_id' => $level->id,
            'code' => 'OPS-ASSOC',
            'name' => 'Operations Associate',
        ])->assertRedirect();

        $this->assertTrue(Position::query()->where('company_id', $company->id)->where('code', 'OPS-ASSOC')->exists());

        // Cross-company guard: cannot create position using another company's department
        $otherCompany = Company::query()->where('code', 'NHS')->firstOrFail();
        $otherDept = Department::query()->where('company_id', $otherCompany->id)->firstOrFail();

        $this->post('/organization/positions', [
            'company_id' => $company->id,
            'department_id' => $otherDept->id,
            'job_level_id' => $level->id,
            'code' => 'INVALID-POS',
            'name' => 'Invalid Cross Company',
        ])->assertSessionHasErrors('department_id');
    }
}
