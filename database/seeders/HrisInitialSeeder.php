<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\City;
use App\Models\Company;
use App\Models\Department;
use App\Models\JobLevel;
use App\Models\OfficeLocation;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Security\PiiCipher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Idempotent initial bootstrap seeder for HRIS v2.0 (hris_tester).
 * - Maps baseline role_permissions (including Modul 1-3 permissions)
 * - Seeds initial Super Admin with must_change_password = 1 (per spec Section 7)
 * - Seeds sample company (with AES-256-GCM encrypted NPWP), branch, office GPS,
 *   departments, job levels, and positions
 */
class HrisInitialSeeder extends Seeder
{
    public const DEFAULT_ADMIN_EMAIL = 'superadmin@hris.local';
    public const DEFAULT_ADMIN_PASSWORD = 'ChangeMe#2026!';

    public function run(PiiCipher $piiCipher): void
    {
        DB::transaction(function () use ($piiCipher): void {
            $this->seedRolePermissions();
            $admin = $this->seedSuperAdmin();
            $this->seedSampleOrganization($piiCipher, $admin);
        });
    }

    private function seedRolePermissions(): void
    {
        $roles = Role::query()->pluck('id', 'code');
        $permissions = Permission::query()->pluck('id', 'code');

        $matrix = [
            'SUPER_ADMIN' => $permissions->keys()->all(),
            'HR_ADMIN' => [
                'master.view',
                'org.view',
                'org.manage',
                'rbac.view',
                'employee.view',
                'employee.manage',
                'employee.pii.view',
                'attendance.view',
                'attendance.manage',
                'attendance.clock',
                'request.submit',
                'request.approve',
                'leave.manage',
                'overtime.manage',
                'reimbursement.manage',
                'short_leave.override',
                'termination.process',
                'asset.view',
                'asset.manage',
                'training.view',
                'training.manage',
                'portal.view',
                'announcement.manage',
                'kpi.view',
                'kpi.manage',
                'appraisal.review',
                'document.manage',
                'import.manage',
                'audit.view',
            ],
            'PAYROLL_ADMIN' => ['master.view', 'org.view', 'employee.view', 'attendance.view', 'attendance.clock', 'request.submit', 'overtime.manage', 'reimbursement.manage', 'salary.view', 'payroll.manage', 'payroll.finalize', 'loan.manage', 'termination.process', 'asset.view', 'training.view', 'portal.view', 'kpi.view', 'document.manage', 'import.manage'],
            'MANAGER' => ['org.view', 'employee.view', 'attendance.view', 'attendance.clock', 'request.submit', 'request.approve', 'asset.view', 'training.view', 'portal.view', 'kpi.view', 'appraisal.review'],
            'EMPLOYEE' => ['attendance.clock', 'request.submit', 'portal.view', 'kpi.view'],
        ];

        foreach ($matrix as $roleCode => $permCodes) {
            $roleId = $roles[$roleCode] ?? null;
            if (! $roleId) {
                continue;
            }

            foreach ($permCodes as $permCode) {
                $permId = $permissions[$permCode] ?? null;
                if (! $permId) {
                    continue;
                }

                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permId,
                ]);
            }
        }
    }

    private function seedSuperAdmin(): User
    {
        $admin = User::query()
            ->where('email', self::DEFAULT_ADMIN_EMAIL)
            ->first();

        if ($admin === null) {
            $admin = User::query()->create([
                'public_id' => (string) Str::uuid(),
                'employee_id' => null,
                'email' => self::DEFAULT_ADMIN_EMAIL,
                'password_hash' => Hash::make(self::DEFAULT_ADMIN_PASSWORD),
                'status' => User::STATUS_ACTIVE,
                'must_change_password' => true,
            ]);
        }

        $superAdminRoleId = Role::query()
            ->where('code', 'SUPER_ADMIN')
            ->value('id');

        if ($superAdminRoleId !== null) {
            $exists = UserRole::query()
                ->where('user_id', $admin->id)
                ->where('role_id', $superAdminRoleId)
                ->whereNull('company_id')
                ->whereNull('branch_id')
                ->exists();

            if (! $exists) {
                UserRole::query()->create([
                    'user_id' => $admin->id,
                    'role_id' => $superAdminRoleId,
                    'company_id' => null,
                    'branch_id' => null,
                    'assigned_by' => $admin->id,
                ]);
            }
        }

        return $admin;
    }

    private function seedSampleOrganization(PiiCipher $piiCipher, User $admin): void
    {
        $company = Company::query()
            ->where('code', 'NHS')
            ->first();

        if ($company === null) {
            $npwp = $piiCipher->pack('01.234.567.8-901.000');

            $company = Company::query()->create([
                'public_id' => (string) Str::uuid(),
                'code' => 'NHS',
                'name' => 'Nusantara HRIS',
                'legal_name' => 'PT Nusantara HRIS Sejahtera',
                'npwp_encrypted' => $npwp['encrypted'],
                'npwp_hash' => $npwp['hash'],
                'npwp_last4' => $npwp['last4'],
                'default_jkk_risk_level' => 1,
                'default_tax_method' => 'gross',
                'address' => 'Jl. Jend. Sudirman Kav. 52-53, Jakarta Selatan',
                'phone' => '021-5000-1234',
                'email' => 'hr@nusantarahris.local',
                'is_active' => true,
            ]);
        }

        $jakartaSelatanId = City::query()->where('code', '3171')->value('id');

        $branch = Branch::query()
            ->where('company_id', $company->id)
            ->where('code', 'HO-JKT')
            ->first();

        if ($branch === null) {
            $branch = Branch::query()->create([
                'company_id' => $company->id,
                'code' => 'HO-JKT',
                'name' => 'Head Office Jakarta',
                'time_zone' => 'Asia/Jakarta',
                'jkk_risk_level' => null,
                'city_id' => $jakartaSelatanId,
                'address' => 'Jl. Jend. Sudirman Kav. 52-53, Jakarta Selatan',
                'is_head_office' => true,
                'is_active' => true,
            ]);
        } elseif ($branch->city_id === null && $jakartaSelatanId !== null) {
            $branch->update(['city_id' => $jakartaSelatanId]);
        }

        // Sample GPS Office Location for Head Office
        if (! OfficeLocation::query()->where('branch_id', $branch->id)->where('name', 'Gedung SCBD Tower A')->exists()) {
            OfficeLocation::query()->create([
                'branch_id' => $branch->id,
                'name' => 'Gedung SCBD Tower A',
                'address' => 'Jl. Jend. Sudirman Kav. 52-53, Senayan, Jakarta Selatan',
                'latitude' => -6.2250138,
                'longitude' => 106.8095679,
                'radius_meters' => 150,
                'is_active' => true,
            ]);
        }

        // Sample Job Levels
        $levelsData = [
            ['STAFF', 'Staff', 1],
            ['SPV', 'Supervisor', 2],
            ['MGR', 'Manager', 3],
            ['VP', 'Vice President', 4],
        ];
        $levelMap = [];
        foreach ($levelsData as [$code, $name, $rank]) {
            $level = JobLevel::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $code],
                ['name' => $name, 'rank_order' => $rank, 'is_active' => true]
            );
            $levelMap[$code] = $level->id;
        }

        // Sample Departments
        $deptHr = Department::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'HRGA'],
            ['parent_id' => null, 'name' => 'Human Resources & GA', 'is_active' => true]
        );
        $deptTech = Department::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'TECH'],
            ['parent_id' => null, 'name' => 'Technology & Engineering', 'is_active' => true]
        );
        $deptFin = Department::query()->firstOrCreate(
            ['company_id' => $company->id, 'code' => 'FIN'],
            ['parent_id' => null, 'name' => 'Finance & Accounting', 'is_active' => true]
        );

        // Sample Positions
        $positions = [
            ['HR-MGR', 'HR Manager', $deptHr->id, $levelMap['MGR']],
            ['HR-STF', 'HR Generalist', $deptHr->id, $levelMap['STAFF']],
            ['ENG-MGR', 'Engineering Manager', $deptTech->id, $levelMap['MGR']],
            ['SWE-STF', 'Software Engineer', $deptTech->id, $levelMap['STAFF']],
            ['PAY-SPV', 'Payroll & Tax Supervisor', $deptFin->id, $levelMap['SPV']],
        ];
        foreach ($positions as [$code, $name, $deptId, $lvlId]) {
            Position::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $code],
                [
                    'department_id' => $deptId,
                    'job_level_id' => $lvlId,
                    'name' => $name,
                    'is_active' => true,
                ]
            );
        }

        // Seed default Work Systems (5-day 40h & 6-day 40h per UU Cipta Kerja)
        DB::table('work_systems')->insertOrIgnore([
            [
                'company_id' => $company->id,
                'code' => 'WS-5D',
                'name' => '5 Hari Kerja (Senin–Jumat, 40 Jam)',
                'weekly_working_minutes' => 2400,
                'is_mon' => 1, 'is_tue' => 1, 'is_wed' => 1, 'is_thu' => 1, 'is_fri' => 1,
                'is_sat' => 0, 'is_sun' => 0, 'is_active' => 1,
            ],
            [
                'company_id' => $company->id,
                'code' => 'WS-6D',
                'name' => '6 Hari Kerja (Senin–Sabtu, 40 Jam)',
                'weekly_working_minutes' => 2400,
                'is_mon' => 1, 'is_tue' => 1, 'is_wed' => 1, 'is_thu' => 1, 'is_fri' => 1,
                'is_sat' => 1, 'is_sun' => 0, 'is_active' => 1,
            ],
        ]);

        // Seed default Shifts (Reguler, Shift Pagi, Shift Malam Overnight)
        DB::table('shifts')->insertOrIgnore([
            [
                'company_id' => $company->id,
                'code' => 'REG-0817',
                'name' => 'Reguler Kantor (08:00–17:00)',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'break_start_time' => '12:00:00',
                'break_end_time' => '13:00:00',
                'working_minutes' => 480,
                'grace_minutes' => 15,
                'is_overnight' => 0,
                'is_flexible' => 0,
                'is_active' => 1,
            ],
            [
                'company_id' => $company->id,
                'code' => 'FLEX-0918',
                'name' => 'Fleksibel (09:00–18:00)',
                'start_time' => '09:00:00',
                'end_time' => '18:00:00',
                'break_start_time' => '12:00:00',
                'break_end_time' => '13:00:00',
                'working_minutes' => 480,
                'grace_minutes' => 30,
                'is_overnight' => 0,
                'is_flexible' => 1,
                'is_active' => 1,
            ],
            [
                'company_id' => $company->id,
                'code' => 'NIGHT-2206',
                'name' => 'Shift Malam Overnight (22:00–06:00)',
                'start_time' => '22:00:00',
                'end_time' => '06:00:00',
                'break_start_time' => '02:00:00',
                'break_end_time' => '03:00:00',
                'working_minutes' => 420,
                'grace_minutes' => 10,
                'is_overnight' => 1,
                'is_flexible' => 0,
                'is_active' => 1,
            ],
        ]);

        // Seed sample 2026 National Holidays
        $holidays2026 = [
            ['2026-01-01', 'Tahun Baru 2026 Masehi', 1, 0],
            ['2026-05-01', 'Hari Buruh Internasional', 1, 0],
            ['2026-06-01', 'Hari Lahir Pancasila', 1, 0],
            ['2026-08-17', 'Hari Kemerdekaan Republik Indonesia', 1, 0],
            ['2026-12-25', 'Hari Raya Natal', 1, 0],
            ['2026-12-26', 'Cuti Bersama Natal', 1, 1],
        ];
        foreach ($holidays2026 as [$date, $name, $isNat, $isMass]) {
            DB::table('holidays')->insertOrIgnore([
                'company_id' => $company->id,
                'branch_id' => null,
                'holiday_date' => $date,
                'name' => $name,
                'is_national' => $isNat,
                'is_mass_leave' => $isMass,
            ]);
        }
    }
}
