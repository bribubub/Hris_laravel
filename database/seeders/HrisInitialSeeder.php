<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Permission;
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
 * - Maps baseline role_permissions
 * - Seeds initial Super Admin with must_change_password = 1 (per spec Section 7)
 * - Seeds sample company (with AES-256-GCM encrypted NPWP) and Head Office branch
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
            'HR_ADMIN' => ['employee.pii.view', 'short_leave.override', 'termination.process'],
            'PAYROLL_ADMIN' => ['salary.view', 'payroll.finalize', 'termination.process'],
            'MANAGER' => [],
            'EMPLOYEE' => [],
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
                'status' => 'active',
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

        $hoExists = Branch::query()
            ->where('company_id', $company->id)
            ->where('code', 'HO-JKT')
            ->exists();

        if (! $hoExists) {
            Branch::query()->create([
                'company_id' => $company->id,
                'code' => 'HO-JKT',
                'name' => 'Head Office Jakarta',
                'time_zone' => 'Asia/Jakarta',
                'jkk_risk_level' => null,
                'city_id' => null,
                'address' => 'Jl. Jend. Sudirman Kav. 52-53, Jakarta Selatan',
                'is_head_office' => true,
                'is_active' => true,
            ]);
        }
    }
}
