import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, Search, UserPlus, Users, X } from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

interface LookupOption {
    id: number;
    code: string;
    label_id: string;
}

interface EmployeeRow {
    public_id: string;
    full_name: string;
    nickname: string | null;
    gender: string | null;
    nik_masked: string | null;
    periods_count: number;
    has_active_period: boolean;
    latest_period: {
        public_id: string;
        employee_number: string;
        company_name: string | null;
        hire_date: string | null;
        termination_date: string | null;
        status_code: string | null;
        status_label: string | null;
        is_rehire: boolean;
        branch_name: string | null;
        department_name: string | null;
        position_name: string | null;
    } | null;
}

interface EmployeesIndexProps {
    canManage: boolean;
    filters: { search: string; company_id: string };
    employees: EmployeeRow[];
    companies: { id: number; code: string; name: string }[];
    branches: { id: number; company_id: number; code: string; name: string }[];
    departments: { id: number; company_id: number; code: string; name: string }[];
    positions: { id: number; company_id: number; department_id: number; code: string; name: string }[];
    managers: { employment_period_id: number; company_id: number; employee_number: string; full_name: string }[];
    lookups: Record<string, LookupOption[]>;
}

const statusColors: Record<string, string> = {
    ACTIVE: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    PROBATION: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    SUSPENDED: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    TERMINATED: 'bg-rose-50 text-rose-700 ring-rose-600/20',
};

export default function EmployeesIndex({
    canManage,
    filters,
    employees,
    companies,
    branches,
    departments,
    positions,
    managers,
    lookups,
}: EmployeesIndexProps) {
    const [showHireForm, setShowHireForm] = useState(false);
    const [searchText, setSearchText] = useState(filters.search);
    const [companyFilter, setCompanyFilter] = useState(filters.company_id);

    const defaultCompanyId = companies[0]?.id ? String(companies[0].id) : '';
    const defaultStatusId =
        lookups.employment_status?.find((s) => s.code === 'PROBATION')?.id ??
        lookups.employment_status?.[0]?.id ??
        '';

    const hireForm = useForm({
        full_name: '',
        nickname: '',
        nik: '',
        birth_place: '',
        birth_date: '',
        gender_id: '',
        religion_id: '',
        marital_status_id: '',
        blood_type: '',
        company_id: defaultCompanyId,
        employee_number: '',
        hire_date: new Date().toISOString().slice(0, 10),
        probation_end_date: '',
        employment_status_id: String(defaultStatusId),
        branch_id: '',
        department_id: '',
        position_id: '',
        manager_period_id: '',
        ptkp_status_id: '',
        tax_method: 'gross',
        npwp: '',
        contract_type_id: '',
        contract_number: '',
        contract_end_date: '',
    });

    const filteredBranches = useMemo(
        () => branches.filter((b) => String(b.company_id) === hireForm.data.company_id),
        [branches, hireForm.data.company_id]
    );
    const filteredDepts = useMemo(
        () => departments.filter((d) => String(d.company_id) === hireForm.data.company_id),
        [departments, hireForm.data.company_id]
    );
    const filteredPositions = useMemo(
        () =>
            positions.filter(
                (p) =>
                    String(p.company_id) === hireForm.data.company_id &&
                    (!hireForm.data.department_id ||
                        String(p.department_id) === hireForm.data.department_id)
            ),
        [positions, hireForm.data.company_id, hireForm.data.department_id]
    );
    const filteredManagers = useMemo(
        () => managers.filter((m) => String(m.company_id) === hireForm.data.company_id),
        [managers, hireForm.data.company_id]
    );

    const applyFilter = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/employees',
            { search: searchText, company_id: companyFilter },
            { preserveState: true, replace: true }
        );
    };

    const submitHire = (e: FormEvent) => {
        e.preventDefault();
        hireForm.post('/employees', {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout title="Data Karyawan (Modul 4)">
            <Head title="Data Karyawan" />

            {/* Top Action & Filter Bar */}
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <form onSubmit={applyFilter} className="flex flex-wrap items-center gap-2">
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                        <input
                            type="text"
                            placeholder="Cari nama atau NIP..."
                            value={searchText}
                            onChange={(e) => setSearchText(e.target.value)}
                            className="rounded-xl border border-slate-300 bg-white py-2 pr-3 pl-9 text-xs"
                        />
                    </div>
                    <select
                        value={companyFilter}
                        onChange={(e) => setCompanyFilter(e.target.value)}
                        className="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs"
                    >
                        <option value="">Semua Perusahaan</option>
                        {companies.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.code} — {c.name}
                            </option>
                        ))}
                    </select>
                    <button
                        type="submit"
                        className="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Filter
                    </button>
                </form>

                {canManage && (
                    <button
                        type="button"
                        onClick={() => setShowHireForm((prev) => !prev)}
                        className="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white transition hover:bg-slate-800"
                    >
                        {showHireForm ? (
                            <>
                                <X className="h-4 w-4" /> Tutup Form
                            </>
                        ) : (
                            <>
                                <UserPlus className="h-4 w-4" /> Rekrut Karyawan Baru
                            </>
                        )}
                    </button>
                )}
            </div>

            {/* Atomic Onboarding / Hire Form */}
            {showHireForm && canManage && (
                <form
                    onSubmit={submitHire}
                    className="mb-6 space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs"
                >
                    <div>
                        <h2 className="text-sm font-semibold text-slate-900">
                            Onboarding Karyawan Baru (Identitas + Masa Kerja + Penempatan Awal)
                        </h2>
                        <p className="text-xs text-slate-500">
                            NIK & NPWP otomatis dienkripsi AES-256-GCM. Jika mantan karyawan bergabung
                            kembali, buka profilnya dan gunakan tombol Rehire.
                        </p>
                    </div>

                    {/* Section A: Identity */}
                    <div>
                        <h3 className="mb-2.5 text-xs font-semibold tracking-wider text-slate-400 uppercase">
                            1. Identitas Permanen (employees)
                        </h3>
                        <div className="grid gap-3 sm:grid-cols-4">
                            <div className="sm:col-span-2">
                                <label className="text-xs font-medium text-slate-600">
                                    Nama Lengkap *
                                </label>
                                <input
                                    type="text"
                                    required
                                    value={hireForm.data.full_name}
                                    onChange={(e) => hireForm.setData('full_name', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                {hireForm.errors.full_name && (
                                    <p className="mt-1 text-[11px] text-rose-600">
                                        {hireForm.errors.full_name}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Nama Panggilan
                                </label>
                                <input
                                    type="text"
                                    value={hireForm.data.nickname}
                                    onChange={(e) => hireForm.setData('nickname', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    NIK KTP (Terenkripsi) *
                                </label>
                                <input
                                    type="text"
                                    required
                                    placeholder="16 digit NIK"
                                    value={hireForm.data.nik}
                                    onChange={(e) => hireForm.setData('nik', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                />
                                {hireForm.errors.nik && (
                                    <p className="mt-1 text-[11px] text-rose-600">
                                        {hireForm.errors.nik}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Tempat Lahir
                                </label>
                                <input
                                    type="text"
                                    value={hireForm.data.birth_place}
                                    onChange={(e) =>
                                        hireForm.setData('birth_place', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Tanggal Lahir
                                </label>
                                <input
                                    type="date"
                                    value={hireForm.data.birth_date}
                                    onChange={(e) => hireForm.setData('birth_date', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Jenis Kelamin
                                </label>
                                <select
                                    value={hireForm.data.gender_id}
                                    onChange={(e) => hireForm.setData('gender_id', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih...</option>
                                    {(lookups.gender ?? []).map((g) => (
                                        <option key={g.id} value={g.id}>
                                            {g.label_id}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Status Nikah
                                </label>
                                <select
                                    value={hireForm.data.marital_status_id}
                                    onChange={(e) =>
                                        hireForm.setData('marital_status_id', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih...</option>
                                    {(lookups.marital_status ?? []).map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.label_id}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    </div>

                    {/* Section B: Employment Period & Placement */}
                    <div>
                        <h3 className="mb-2.5 text-xs font-semibold tracking-wider text-slate-400 uppercase">
                            2. Masa Kerja & Penempatan Awal (employment_periods +
                            employee_assignments)
                        </h3>
                        <div className="grid gap-3 sm:grid-cols-4">
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Perusahaan *
                                </label>
                                <select
                                    required
                                    value={hireForm.data.company_id}
                                    onChange={(e) => {
                                        hireForm.setData('company_id', e.target.value);
                                        hireForm.setData('branch_id', '');
                                        hireForm.setData('department_id', '');
                                        hireForm.setData('position_id', '');
                                    }}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {companies.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.code} — {c.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    NIP / Employee Number *
                                </label>
                                <input
                                    type="text"
                                    required
                                    placeholder="EMP-2026-001"
                                    value={hireForm.data.employee_number}
                                    onChange={(e) =>
                                        hireForm.setData('employee_number', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                />
                                {hireForm.errors.employee_number && (
                                    <p className="mt-1 text-[11px] text-rose-600">
                                        {hireForm.errors.employee_number}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Tanggal Masuk (Hire Date) *
                                </label>
                                <input
                                    type="date"
                                    required
                                    value={hireForm.data.hire_date}
                                    onChange={(e) => hireForm.setData('hire_date', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Status Karyawan *
                                </label>
                                <select
                                    required
                                    value={hireForm.data.employment_status_id}
                                    onChange={(e) =>
                                        hireForm.setData('employment_status_id', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {(lookups.employment_status ?? [])
                                        .filter((s) => s.code !== 'TERMINATED')
                                        .map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.label_id}
                                            </option>
                                        ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Cabang *
                                </label>
                                <select
                                    required
                                    value={hireForm.data.branch_id}
                                    onChange={(e) => hireForm.setData('branch_id', e.target.value)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Cabang...</option>
                                    {filteredBranches.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.code} — {b.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Departemen *
                                </label>
                                <select
                                    required
                                    value={hireForm.data.department_id}
                                    onChange={(e) => {
                                        hireForm.setData('department_id', e.target.value);
                                        hireForm.setData('position_id', '');
                                    }}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Departemen...</option>
                                    {filteredDepts.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.code} — {d.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Jabatan *
                                </label>
                                <select
                                    required
                                    value={hireForm.data.position_id}
                                    onChange={(e) =>
                                        hireForm.setData('position_id', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Jabatan...</option>
                                    {filteredPositions.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.code} — {p.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Atasan Langsung (Opsional)
                                </label>
                                <select
                                    value={hireForm.data.manager_period_id}
                                    onChange={(e) =>
                                        hireForm.setData('manager_period_id', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Tanpa Atasan</option>
                                    {filteredManagers.map((m) => (
                                        <option
                                            key={m.employment_period_id}
                                            value={m.employment_period_id}
                                        >
                                            {m.employee_number} — {m.full_name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    </div>

                    {/* Section C: Optional Initial Tax & Contract */}
                    <div>
                        <h3 className="mb-2.5 text-xs font-semibold tracking-wider text-slate-400 uppercase">
                            3. Pajak Awal & Kontrak (Opsional — dapat diisi menyusul di Detail 360°)
                        </h3>
                        <div className="grid gap-3 sm:grid-cols-5">
                            <select
                                value={hireForm.data.ptkp_status_id}
                                onChange={(e) => hireForm.setData('ptkp_status_id', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                <option value="">PTKP (Opsional)</option>
                                {(lookups.ptkp_status ?? []).map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.code} — {p.label_id}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="text"
                                placeholder="NPWP (opsional)"
                                value={hireForm.data.npwp}
                                onChange={(e) => hireForm.setData('npwp', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                            />
                            <select
                                value={hireForm.data.contract_type_id}
                                onChange={(e) =>
                                    hireForm.setData('contract_type_id', e.target.value)
                                }
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                <option value="">Jenis Kontrak (Opsional)</option>
                                {(lookups.contract_type ?? []).map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.label_id}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="text"
                                placeholder="No. Kontrak"
                                value={hireForm.data.contract_number}
                                onChange={(e) =>
                                    hireForm.setData('contract_number', e.target.value)
                                }
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <button
                                type="submit"
                                disabled={hireForm.processing}
                                className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                            >
                                {hireForm.processing ? 'Menyimpan...' : 'Simpan Karyawan'}
                            </button>
                        </div>
                    </div>
                </form>
            )}

            {/* Employee Directory Table */}
            <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                <div className="mb-4 flex items-center justify-between">
                    <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
                        <Users className="h-4 w-4" /> Direktori Karyawan ({employees.length})
                    </h2>
                    <span className="text-xs text-slate-500">
                        NIK otomatis dimasking sesuai UU PDP
                    </span>
                </div>

                {employees.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-slate-200 p-10 text-center">
                        <p className="text-sm font-medium text-slate-700">
                            Belum ada data karyawan
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            Klik tombol &ldquo;Rekrut Karyawan Baru&rdquo; di atas untuk menambahkan
                            karyawan pertama.
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead>
                                <tr className="border-b border-slate-200 text-slate-500">
                                    <th className="pb-2.5 font-medium">Karyawan</th>
                                    <th className="pb-2.5 font-medium">NIP & Perusahaan</th>
                                    <th className="pb-2.5 font-medium">Penempatan Aktif</th>
                                    <th className="pb-2.5 font-medium">Status</th>
                                    <th className="pb-2.5 font-medium">NIK</th>
                                    <th className="pb-2.5 text-right font-medium">Profil</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {employees.map((emp) => {
                                    const lp = emp.latest_period;
                                    return (
                                        <tr key={emp.public_id} className="hover:bg-slate-50/70">
                                            <td className="py-3">
                                                <p className="font-semibold text-slate-900">
                                                    {emp.full_name}
                                                </p>
                                                <p className="text-[11px] text-slate-500">
                                                    {emp.gender ?? '—'} · {emp.periods_count} masa
                                                    kerja
                                                </p>
                                            </td>
                                            <td className="py-3">
                                                <div className="flex items-center gap-1.5">
                                                    <span className="font-mono font-semibold text-slate-800">
                                                        {lp?.employee_number ?? '—'}
                                                    </span>
                                                    {lp?.is_rehire && (
                                                        <span className="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-medium text-indigo-700">
                                                            Rehire
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="text-[11px] text-slate-500">
                                                    {lp?.company_name ?? '—'}
                                                </p>
                                            </td>
                                            <td className="py-3">
                                                <p className="font-medium text-slate-800">
                                                    {lp?.position_name ?? '—'}
                                                </p>
                                                <p className="text-[11px] text-slate-500">
                                                    {lp?.department_name ?? '—'} ·{' '}
                                                    {lp?.branch_name ?? '—'}
                                                </p>
                                            </td>
                                            <td className="py-3">
                                                {lp?.status_code ? (
                                                    <span
                                                        className={`inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset ${
                                                            statusColors[lp.status_code] ??
                                                            'bg-slate-100 text-slate-700 ring-slate-500/20'
                                                        }`}
                                                    >
                                                        {lp.status_label}
                                                    </span>
                                                ) : (
                                                    '—'
                                                )}
                                            </td>
                                            <td className="py-3 font-mono text-slate-600">
                                                {emp.nik_masked ?? '—'}
                                            </td>
                                            <td className="py-3 text-right">
                                                <Link
                                                    href={`/employees/${emp.public_id}`}
                                                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                                >
                                                    Detail 360°
                                                    <ChevronRight className="h-3.5 w-3.5" />
                                                </Link>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
