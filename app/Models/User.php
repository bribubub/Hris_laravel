<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $table = 'users';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_LOCKED = 'locked';

    /**
     * Never include STORED GENERATED columns (active_email, active_employee_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'public_id',
        'employee_id',
        'email',
        'password_hash',
        'status',
        'must_change_password',
        'last_login_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            if (empty($user->public_id)) {
                $user->public_id = (string) Str::uuid();
            }
            if (empty($user->status)) {
                $user->status = 'active';
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * HRIS v2.0 users table intentionally has no remember_token column.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->deleted_at === null;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')
            ->withPivot(['id', 'company_id', 'branch_id', 'assigned_by', 'created_at']);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('SUPER_ADMIN');
    }

    /**
     * Check whether the user holds a role, optionally scoped to a company/branch.
     * A NULL company_id/branch_id on user_roles acts as a wildcard for that scope.
     */
    public function hasRole(string $roleCode, ?int $companyId = null, ?int $branchId = null): bool
    {
        $assignments = $this->relationLoaded('userRoles')
            ? $this->userRoles
            : $this->userRoles()->with('role')->get();

        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if (! $role || ! $role->is_active || $role->code !== $roleCode) {
                continue;
            }

            if ($companyId !== null && $assignment->company_id !== null && (int) $assignment->company_id !== $companyId) {
                continue;
            }

            if ($branchId !== null && $assignment->branch_id !== null && (int) $assignment->branch_id !== $branchId) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Check whether the user holds a granular RBAC permission within an optional company/branch scope.
     */
    public function hasPermission(string $permissionCode, ?int $companyId = null, ?int $branchId = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $assignments = $this->relationLoaded('userRoles')
            ? $this->userRoles
            : $this->userRoles()->with('role.permissions')->get();

        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if (! $role || ! $role->is_active) {
                continue;
            }

            if ($companyId !== null && $assignment->company_id !== null && (int) $assignment->company_id !== $companyId) {
                continue;
            }

            if ($branchId !== null && $assignment->branch_id !== null && (int) $assignment->branch_id !== $branchId) {
                continue;
            }

            if ($role->permissions->contains('code', $permissionCode)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function roleCodes(): array
    {
        return $this->userRoles()
            ->with('role')
            ->get()
            ->pluck('role')
            ->filter(fn (?Role $role) => $role !== null && $role->is_active)
            ->pluck('code')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function permissionCodes(): array
    {
        if ($this->isSuperAdmin()) {
            return Permission::query()->orderBy('code')->pluck('code')->all();
        }

        return $this->userRoles()
            ->with('role.permissions')
            ->get()
            ->pluck('role')
            ->filter(fn (?Role $role) => $role !== null && $role->is_active)
            ->flatMap(fn (Role $role) => $role->permissions->pluck('code'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
