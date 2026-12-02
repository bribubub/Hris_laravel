import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Shield, ShieldCheck, UserPlus, Users, X } from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

interface RoleAssignment {
    id: number;
    role_id: number;
    role_code: string | null;
    role_name: string | null;
    company_id: number | null;
    company_name: string | null;
    branch_id: number | null;
    branch_name: string | null;
}

interface UserItem {
    public_id: string;
    email: string;
    employee_name: string | null;
    status: 'active' | 'inactive' | 'locked';
    must_change_password: boolean;
    last_login_at: string | null;
    is_self: boolean;
    assignments: RoleAssignment[];
}

interface RoleItem {
    id: number;
    code: string;
    name: string;
    description: string | null;
    is_system: boolean;
    is_active: boolean;
    permission_ids: number[];
}

interface PermissionItem {
    id: number;
    code: string;
    module: string;
    description: string | null;
}

interface SimpleCompany {
    id: number;
    code: string;
    name: string;
}

interface SimpleBranch {
    id: number;
    company_id: number;
    code: string;
    name: string;
}

interface AccessControlProps {
    canManage: boolean;
    users: UserItem[];
    roles: RoleItem[];
    permissions: PermissionItem[];
    companies: SimpleCompany[];
    branches: SimpleBranch[];
}

export default function AccessControlIndex({
    canManage,
    users,
    roles,
    permissions,
    companies,
    branches,
}: AccessControlProps) {
    const [tab, setTab] = useState<'users' | 'roles'>('users');
    const [selectedRoleId, setSelectedRoleId] = useState<number>(roles[0]?.id ?? 0);
    const [assigningUserPublicId, setAssigningUserPublicId] = useState<string | null>(null);

    const activeRole = useMemo(
        () => roles.find((r) => r.id === selectedRoleId) ?? roles[0] ?? null,
        [roles, selectedRoleId]
    );

    const [checkedPermIds, setCheckedPermIds] = useState<number[]>(
        activeRole?.permission_ids ?? []
    );

    const handleSelectRole = (role: RoleItem) => {
        setSelectedRoleId(role.id);
        setCheckedPermIds(role.permission_ids);
    };

    const groupedPermissions = useMemo(() => {
        const groups: Record<string, PermissionItem[]> = {};
        for (const p of permissions) {
            groups[p.module] ??= [];
            groups[p.module].push(p);
        }
        return groups;
    }, [permissions]);

    const userForm = useForm({
        email: '',
        password: '',
        role_id: roles[1]?.id ? String(roles[1].id) : String(roles[0]?.id ?? ''),
        company_id: '',
        branch_id: '',
        must_change_password: true,
    });

    const assignForm = useForm({
        role_id: roles[0]?.id ? String(roles[0].id) : '',
        company_id: '',
        branch_id: '',
    });

    const roleForm = useForm({
        code: '',
        name: '',
        description: '',
    });

    const userFormBranches = useMemo(() => {
        if (!userForm.data.company_id) return [];
        return branches.filter((b) => String(b.company_id) === userForm.data.company_id);
    }, [branches, userForm.data.company_id]);

    const assignFormBranches = useMemo(() => {
        if (!assignForm.data.company_id) return [];
        return branches.filter((b) => String(b.company_id) === assignForm.data.company_id);
    }, [branches, assignForm.data.company_id]);

    const submitUser = (e: FormEvent) => {
        e.preventDefault();
        userForm.post('/access-control/users', {
            preserveScroll: true,
            onSuccess: () => userForm.reset('email', 'password', 'company_id', 'branch_id'),
        });
    };

    const submitAssignRole = (e: FormEvent, userPublicId: string) => {
        e.preventDefault();
        assignForm.post(`/access-control/users/${userPublicId}/roles`, {
            preserveScroll: true,
            onSuccess: () => {
                assignForm.reset('company_id', 'branch_id');
                setAssigningUserPublicId(null);
            },
        });
    };

    const submitRole = (e: FormEvent) => {
        e.preventDefault();
        roleForm.post('/access-control/roles', {
            preserveScroll: true,
            onSuccess: () => roleForm.reset(),
        });
    };

    const saveRolePermissions = () => {
        if (!activeRole) return;
        router.put(
            `/access-control/roles/${activeRole.id}/permissions`,
            { permission_ids: checkedPermIds },
            { preserveScroll: true }
        );
    };

    const togglePermission = (id: number) => {
        setCheckedPermIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    };

    return (
        <AppLayout title="Akses & RBAC (Modul 2)">
            <Head title="Akses & RBAC" />

            <div className="mb-6 flex gap-2">
                <button
                    type="button"
                    onClick={() => setTab('users')}
                    className={`inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-xs font-medium transition ${
                        tab === 'users'
                            ? 'border-slate-900 bg-slate-900 text-white'
                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                    }`}
                >
                    <Users className="h-3.5 w-3.5" />
                    Akun User & Scope ({users.length})
                </button>
                <button
                    type="button"
                    onClick={() => setTab('roles')}
                    className={`inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-xs font-medium transition ${
                        tab === 'roles'
                            ? 'border-slate-900 bg-slate-900 text-white'
                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                    }`}
                >
                    <Shield className="h-3.5 w-3.5" />
                    Role & Matriks Permission ({roles.length})
                </button>
            </div>

            {tab === 'users' && (
                <div className="space-y-6">
                    {canManage && (
                        <form
                            onSubmit={submitUser}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                <UserPlus className="h-4 w-4" /> Buat Akun User Baru (Argon2id +
                                Wajib Ganti Password)
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-6">
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-600">
                                        Email
                                    </label>
                                    <input
                                        type="email"
                                        required
                                        placeholder="hr.jakarta@perusahaan.co.id"
                                        value={userForm.data.email}
                                        onChange={(e) => userForm.setData('email', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    {userForm.errors.email && (
                                        <p className="mt-1 text-[11px] text-rose-600">
                                            {userForm.errors.email}
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Password Awal
                                    </label>
                                    <input
                                        type="password"
                                        required
                                        placeholder="Min 10 char + simbol"
                                        value={userForm.data.password}
                                        onChange={(e) =>
                                            userForm.setData('password', e.target.value)
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    {userForm.errors.password && (
                                        <p className="mt-1 text-[11px] text-rose-600">
                                            {userForm.errors.password}
                                        </p>
                                    )}
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Peran Awal
                                    </label>
                                    <select
                                        value={userForm.data.role_id}
                                        onChange={(e) =>
                                            userForm.setData('role_id', e.target.value)
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {roles.map((r) => (
                                            <option key={r.id} value={r.id}>
                                                {r.code}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Scope Perusahaan
                                    </label>
                                    <select
                                        value={userForm.data.company_id}
                                        onChange={(e) => {
                                            userForm.setData('company_id', e.target.value);
                                            userForm.setData('branch_id', '');
                                        }}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        <option value="">Global (Semua)</option>
                                        {companies.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.code} — {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Scope Cabang
                                    </label>
                                    <select
                                        value={userForm.data.branch_id}
                                        disabled={!userForm.data.company_id}
                                        onChange={(e) =>
                                            userForm.setData('branch_id', e.target.value)
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs disabled:bg-slate-100"
                                    >
                                        <option value="">Semua Cabang</option>
                                        {userFormBranches.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.code} — {b.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </div>
                            <div className="mt-3 flex items-center justify-between">
                                <label className="flex items-center gap-2 text-xs text-slate-600">
                                    <input
                                        type="checkbox"
                                        checked={userForm.data.must_change_password}
                                        onChange={(e) =>
                                            userForm.setData(
                                                'must_change_password',
                                                e.target.checked
                                            )
                                        }
                                    />
                                    Wajib ganti password saat login pertama
                                </label>
                                <button
                                    type="submit"
                                    disabled={userForm.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                                >
                                    Buat Akun
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-4 text-sm font-semibold text-slate-900">
                            Daftar Akun Pengguna
                        </h2>
                        <div className="space-y-3">
                            {users.map((u) => (
                                <div
                                    key={u.public_id}
                                    className="rounded-xl border border-slate-200 p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <p className="text-sm font-semibold text-slate-900">
                                                    {u.email}
                                                </p>
                                                {u.is_self && (
                                                    <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600">
                                                        Akun Anda
                                                    </span>
                                                )}
                                                {u.must_change_password && (
                                                    <span className="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">
                                                        Wajib Ganti Password
                                                    </span>
                                                )}
                                            </div>
                                            <p className="mt-0.5 font-mono text-[11px] text-slate-400">
                                                UUID: {u.public_id}
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-2">
                                            {canManage && !u.is_self ? (
                                                <select
                                                    value={u.status}
                                                    onChange={(e) =>
                                                        router.patch(
                                                            `/access-control/users/${u.public_id}/status`,
                                                            { status: e.target.value },
                                                            { preserveScroll: true }
                                                        )
                                                    }
                                                    className="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium"
                                                >
                                                    <option value="active">active</option>
                                                    <option value="inactive">inactive</option>
                                                    <option value="locked">locked</option>
                                                </select>
                                            ) : (
                                                <span className="rounded-md bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700">
                                                    {u.status}
                                                </span>
                                            )}

                                            {canManage && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setAssigningUserPublicId(
                                                            assigningUserPublicId === u.public_id
                                                                ? null
                                                                : u.public_id
                                                        )
                                                    }
                                                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                >
                                                    <Plus className="h-3 w-3" /> Scope Peran
                                                </button>
                                            )}
                                        </div>
                                    </div>

                                    {/* Assigned Scoped Roles */}
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {u.assignments.map((a) => (
                                            <span
                                                key={a.id}
                                                className="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1 text-xs text-slate-800"
                                            >
                                                <ShieldCheck className="h-3.5 w-3.5 text-emerald-600" />
                                                <span className="font-semibold">{a.role_code}</span>
                                                <span className="text-slate-500">
                                                    ({a.company_name ?? 'Global'}
                                                    {a.branch_name ? ` / ${a.branch_name}` : ''})
                                                </span>
                                                {canManage && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.delete(
                                                                `/access-control/user-roles/${a.id}`,
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="ml-0.5 text-slate-400 hover:text-rose-600"
                                                        title="Cabut peran"
                                                    >
                                                        <X className="h-3 w-3" />
                                                    </button>
                                                )}
                                            </span>
                                        ))}
                                    </div>

                                    {assigningUserPublicId === u.public_id && canManage && (
                                        <form
                                            onSubmit={(e) => submitAssignRole(e, u.public_id)}
                                            className="mt-3 grid gap-2 rounded-xl bg-slate-50 p-3 sm:grid-cols-4"
                                        >
                                            <select
                                                value={assignForm.data.role_id}
                                                onChange={(e) =>
                                                    assignForm.setData('role_id', e.target.value)
                                                }
                                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                            >
                                                {roles.map((r) => (
                                                    <option key={r.id} value={r.id}>
                                                        {r.code} — {r.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <select
                                                value={assignForm.data.company_id}
                                                onChange={(e) => {
                                                    assignForm.setData(
                                                        'company_id',
                                                        e.target.value
                                                    );
                                                    assignForm.setData('branch_id', '');
                                                }}
                                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                            >
                                                <option value="">Global (Semua Perusahaan)</option>
                                                {companies.map((c) => (
                                                    <option key={c.id} value={c.id}>
                                                        {c.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <select
                                                value={assignForm.data.branch_id}
                                                disabled={!assignForm.data.company_id}
                                                onChange={(e) =>
                                                    assignForm.setData('branch_id', e.target.value)
                                                }
                                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs disabled:bg-slate-100"
                                            >
                                                <option value="">Semua Cabang</option>
                                                {assignFormBranches.map((b) => (
                                                    <option key={b.id} value={b.id}>
                                                        {b.name}
                                                    </option>
                                                ))}
                                            </select>
                                            <button
                                                type="submit"
                                                disabled={assignForm.processing}
                                                className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                                            >
                                                Simpan Scope
                                            </button>
                                        </form>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {tab === 'roles' && (
                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-4">
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Daftar Role
                            </h2>
                            <div className="space-y-1.5">
                                {roles.map((r) => (
                                    <button
                                        key={r.id}
                                        type="button"
                                        onClick={() => handleSelectRole(r)}
                                        className={`w-full rounded-xl border p-3 text-left transition ${
                                            activeRole?.id === r.id
                                                ? 'border-slate-900 bg-slate-900 text-white'
                                                : 'border-slate-200 bg-white text-slate-800 hover:bg-slate-50'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="font-mono text-xs font-semibold">
                                                {r.code}
                                            </span>
                                            <span className="text-[10px] opacity-75">
                                                {r.permission_ids.length} izin
                                            </span>
                                        </div>
                                        <p className="mt-0.5 text-xs opacity-90">{r.name}</p>
                                    </button>
                                ))}
                            </div>
                        </div>

                        {canManage && (
                            <form
                                onSubmit={submitRole}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                    Buat Role Kustom
                                </h2>
                                <div className="space-y-2.5">
                                    <input
                                        type="text"
                                        required
                                        placeholder="Kode (mis. BRANCH_HR)"
                                        value={roleForm.data.code}
                                        onChange={(e) => roleForm.setData('code', e.target.value)}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="text"
                                        required
                                        placeholder="Nama Role"
                                        value={roleForm.data.name}
                                        onChange={(e) => roleForm.setData('name', e.target.value)}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="text"
                                        placeholder="Deskripsi singkat"
                                        value={roleForm.data.description}
                                        onChange={(e) =>
                                            roleForm.setData('description', e.target.value)
                                        }
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    {roleForm.errors.code && (
                                        <p className="text-xs text-rose-600">
                                            {roleForm.errors.code}
                                        </p>
                                    )}
                                    <button
                                        type="submit"
                                        disabled={roleForm.processing}
                                        className="w-full rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                    >
                                        Tambah Role
                                    </button>
                                </div>
                            </form>
                        )}
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:col-span-2">
                        {activeRole && (
                            <>
                                <div className="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                                    <div>
                                        <h2 className="text-sm font-semibold text-slate-900">
                                            Permission untuk {activeRole.name} ({activeRole.code})
                                        </h2>
                                        <p className="text-xs text-slate-500">
                                            {activeRole.description ?? 'Atur izin granular RBAC'}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={saveRolePermissions}
                                            className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                        >
                                            Simpan Izin
                                        </button>
                                    )}
                                </div>

                                <div className="space-y-4">
                                    {Object.entries(groupedPermissions).map(([moduleName, perms]) => (
                                        <div key={moduleName}>
                                            <h3 className="mb-2 text-xs font-semibold tracking-wider text-slate-400 uppercase">
                                                Modul: {moduleName}
                                            </h3>
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {perms.map((p) => (
                                                    <label
                                                        key={p.id}
                                                        className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-slate-200 p-3 hover:bg-slate-50"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            disabled={!canManage}
                                                            checked={checkedPermIds.includes(p.id)}
                                                            onChange={() => togglePermission(p.id)}
                                                            className="mt-0.5"
                                                        />
                                                        <div>
                                                            <p className="font-mono text-xs font-semibold text-slate-800">
                                                                {p.code}
                                                            </p>
                                                            <p className="text-[11px] text-slate-500">
                                                                {p.description}
                                                            </p>
                                                        </div>
                                                    </label>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </>
                        )}
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
