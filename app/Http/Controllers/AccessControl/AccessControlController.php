<?php

namespace App\Http\Controllers\AccessControl;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Security\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccessControlController extends Controller
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $request->user();

        $users = User::query()
            ->with(['employee:id,full_name', 'userRoles.role:id,code,name', 'userRoles.company:id,code,name', 'userRoles.branch:id,code,name'])
            ->orderBy('email')
            ->get()
            ->map(fn (User $u) => [
                'public_id' => $u->public_id,
                'email' => $u->email,
                'employee_name' => $u->employee?->full_name,
                'status' => $u->status,
                'must_change_password' => $u->must_change_password,
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'is_self' => $u->id === $actor->id,
                'assignments' => $u->userRoles->map(fn (UserRole $ur) => [
                    'id' => $ur->id,
                    'role_id' => $ur->role_id,
                    'role_code' => $ur->role?->code,
                    'role_name' => $ur->role?->name,
                    'company_id' => $ur->company_id,
                    'company_name' => $ur->company?->name,
                    'branch_id' => $ur->branch_id,
                    'branch_name' => $ur->branch?->name,
                ])->values()->all(),
            ]);

        $roles = Role::query()
            ->with('permissions:id,code')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'code' => $role->code,
                'name' => $role->name,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'is_active' => $role->is_active,
                'permission_ids' => $role->permissions->pluck('id')->values()->all(),
            ]);

        $permissions = Permission::query()
            ->orderBy('module')
            ->orderBy('code')
            ->get();

        $companies = Company::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'company_id', 'code', 'name']);

        return Inertia::render('AccessControl/Index', [
            'canManage' => $actor->hasPermission('rbac.manage'),
            'users' => $users,
            'roles' => $roles,
            'permissions' => $permissions,
            'companies' => $companies,
            'branches' => $branches,
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'active_email')],
            'password' => ['required', 'string', Password::min(10)->mixedCase()->numbers()->symbols()],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'must_change_password' => ['boolean'],
        ]);

        $companyId = $validated['company_id'] ? (int) $validated['company_id'] : null;
        $branchId = $validated['branch_id'] ? (int) $validated['branch_id'] : null;

        $this->validateBranchBelongsToCompany($companyId, $branchId);

        $actor = $request->user();

        $user = DB::transaction(function () use ($validated, $companyId, $branchId, $actor): User {
            $newUser = User::query()->create([
                'public_id' => (string) Str::uuid(),
                'employee_id' => null,
                'email' => Str::lower(trim($validated['email'])),
                'password_hash' => Hash::make($validated['password']),
                'status' => User::STATUS_ACTIVE,
                'must_change_password' => (bool) ($validated['must_change_password'] ?? true),
            ]);

            UserRole::query()->create([
                'user_id' => $newUser->id,
                'role_id' => (int) $validated['role_id'],
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'assigned_by' => $actor->id,
            ]);

            return $newUser;
        });

        $this->securityLogger->logAudit(
            actorUserId: $actor->id,
            action: 'create',
            entityTable: 'users',
            entityId: $user->id,
            newValues: [
                'email' => $user->email,
                'status' => $user->status,
                'role_id' => (int) $validated['role_id'],
                'company_id' => $companyId,
                'branch_id' => $branchId,
            ],
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Akun {$user->email} berhasil dibuat.");
    }

    public function updateUserStatus(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        if ($user->id === $actor->id) {
            return back()->with('error', 'Anda tidak dapat mengubah status akun Anda sendiri.');
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_INACTIVE, User::STATUS_LOCKED])],
        ]);

        $old = ['status' => $user->status];
        $user->status = $validated['status'];
        $user->save();

        $this->securityLogger->logAudit(
            actorUserId: $actor->id,
            action: 'update_status',
            entityTable: 'users',
            entityId: $user->id,
            oldValues: $old,
            newValues: ['status' => $user->status],
            request: $request,
        );

        return back()->with('success', "Status akun {$user->email} diubah menjadi {$user->status}.");
    }

    public function assignRole(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $companyId = $validated['company_id'] ? (int) $validated['company_id'] : null;
        $branchId = $validated['branch_id'] ? (int) $validated['branch_id'] : null;

        $this->validateBranchBelongsToCompany($companyId, $branchId);

        $exists = UserRole::query()
            ->where('user_id', $user->id)
            ->where('role_id', (int) $validated['role_id'])
            ->where('scope_company_id', $companyId ?? 0)
            ->where('scope_branch_id', $branchId ?? 0)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'role_id' => 'Penugasan peran dengan scope yang sama sudah ada pada akun ini.',
            ]);
        }

        $assignment = UserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => (int) $validated['role_id'],
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'assigned_by' => $request->user()->id,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'assign_role',
            entityTable: 'user_roles',
            entityId: $assignment->id,
            newValues: [
                'user_id' => $user->id,
                'role_id' => $assignment->role_id,
                'company_id' => $companyId,
                'branch_id' => $branchId,
            ],
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Peran berhasil ditambahkan ke {$user->email}.");
    }

    public function revokeRole(Request $request, UserRole $userRole): RedirectResponse
    {
        $actor = $request->user();
        $userRole->load('role');

        if ($userRole->user_id === $actor->id && $userRole->role?->code === 'SUPER_ADMIN') {
            return back()->with('error', 'Anda tidak dapat mencabut peran SUPER_ADMIN milik Anda sendiri.');
        }

        $snapshot = [
            'user_id' => $userRole->user_id,
            'role_id' => $userRole->role_id,
            'company_id' => $userRole->company_id,
            'branch_id' => $userRole->branch_id,
        ];
        $assignmentId = $userRole->id;
        $companyId = $userRole->company_id;

        $userRole->delete();

        $this->securityLogger->logAudit(
            actorUserId: $actor->id,
            action: 'revoke_role',
            entityTable: 'user_roles',
            entityId: $assignmentId,
            oldValues: $snapshot,
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', 'Penugasan peran berhasil dicabut.');
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:roles,code'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $role = Role::query()->create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ? trim($validated['description']) : null,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'roles',
            entityId: $role->id,
            newValues: $role->toArray(),
            request: $request,
        );

        return back()->with('success', "Role {$role->name} berhasil dibuat.");
    }

    public function syncRolePermissions(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'permission_ids' => ['array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $permissionIds = array_values(array_unique(array_map('intval', $validated['permission_ids'] ?? [])));

        if ($role->code === 'SUPER_ADMIN') {
            $rbacManageId = Permission::query()->where('code', 'rbac.manage')->value('id');
            if ($rbacManageId && ! in_array((int) $rbacManageId, $permissionIds, true)) {
                return back()->with('error', 'SUPER_ADMIN wajib tetap memiliki izin rbac.manage.');
            }
        }

        $oldIds = $role->permissions()->pluck('permissions.id')->all();
        $role->permissions()->sync($permissionIds);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'sync_permissions',
            entityTable: 'role_permissions',
            entityId: $role->id,
            oldValues: ['permission_ids' => $oldIds],
            newValues: ['permission_ids' => $permissionIds],
            request: $request,
        );

        return back()->with('success', "Izin untuk role {$role->name} berhasil disimpan.");
    }

    private function validateBranchBelongsToCompany(?int &$companyId, ?int $branchId): void
    {
        if ($branchId === null) {
            return;
        }

        $branch = Branch::query()->find($branchId);
        if ($branch === null) {
            throw ValidationException::withMessages(['branch_id' => 'Cabang tidak ditemukan.']);
        }

        if ($companyId === null) {
            $companyId = (int) $branch->company_id;

            return;
        }

        if ((int) $branch->company_id !== $companyId) {
            throw ValidationException::withMessages([
                'branch_id' => 'Cabang yang dipilih tidak termasuk dalam perusahaan tersebut.',
            ]);
        }
    }
}
