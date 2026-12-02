import { Head, router, useForm } from '@inertiajs/react';
import {
    Briefcase,
    Building2,
    Eye,
    EyeOff,
    GitBranch,
    MapPin,
    Navigation,
    Trash2,
} from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

interface CompanyItem {
    id: number;
    public_id: string;
    code: string;
    name: string;
    legal_name: string;
    npwp_masked: string | null;
    has_npwp: boolean;
    default_jkk_risk_level: number;
    default_tax_method: string;
    address: string | null;
    phone: string | null;
    email: string | null;
    is_active: boolean;
    branches_count: number;
    departments_count: number;
    positions_count: number;
}

interface BranchItem {
    id: number;
    company_id: number;
    company_name: string | null;
    code: string;
    name: string;
    time_zone: string;
    jkk_risk_level: number | null;
    city_id: number | null;
    city_name: string | null;
    province_name: string | null;
    address: string | null;
    is_head_office: boolean;
    is_active: boolean;
    office_locations_count: number;
}

interface OfficeLocationItem {
    id: number;
    branch_id: number;
    branch_name: string | null;
    company_name: string | null;
    name: string;
    address: string | null;
    latitude: number;
    longitude: number;
    radius_meters: number;
    is_active: boolean;
}

interface DepartmentItem {
    id: number;
    company_id: number;
    company_name: string | null;
    parent_id: number | null;
    parent_name: string | null;
    code: string;
    name: string;
    is_active: boolean;
    positions_count: number;
}

interface JobLevelItem {
    id: number;
    company_id: number;
    company_name: string | null;
    code: string;
    name: string;
    rank_order: number;
    is_active: boolean;
    positions_count: number;
}

interface PositionItem {
    id: number;
    company_id: number;
    company_name: string | null;
    department_id: number;
    department_name: string | null;
    job_level_id: number;
    job_level_name: string | null;
    code: string;
    name: string;
    is_active: boolean;
}

interface CityOption {
    id: number;
    label: string;
}

interface OrganizationProps {
    canManage: boolean;
    canViewPii: boolean;
    timeZones: string[];
    taxMethods: string[];
    companies: CompanyItem[];
    branches: BranchItem[];
    officeLocations: OfficeLocationItem[];
    departments: DepartmentItem[];
    jobLevels: JobLevelItem[];
    positions: PositionItem[];
    cities: CityOption[];
}

type OrgTab = 'companies' | 'branches' | 'locations' | 'departments' | 'positions';

export default function OrganizationIndex({
    canManage,
    canViewPii,
    timeZones,
    taxMethods,
    companies,
    branches,
    officeLocations,
    departments,
    jobLevels,
    positions,
    cities,
}: OrganizationProps) {
    const [tab, setTab] = useState<OrgTab>('companies');
    const [revealedNpwps, setRevealedNpwps] = useState<Record<string, string>>({});

    const defaultCompanyId = companies[0]?.id ? String(companies[0].id) : '';
    const defaultBranchId = branches[0]?.id ? String(branches[0].id) : '';

    const companyForm = useForm({
        code: '',
        name: '',
        legal_name: '',
        npwp: '',
        default_jkk_risk_level: 1,
        default_tax_method: 'gross',
        address: '',
        phone: '',
        email: '',
    });

    const branchForm = useForm({
        company_id: defaultCompanyId,
        code: '',
        name: '',
        time_zone: 'Asia/Jakarta',
        jkk_risk_level: '',
        city_id: '',
        address: '',
        is_head_office: false,
    });

    const locationForm = useForm({
        branch_id: defaultBranchId,
        name: '',
        address: '',
        latitude: '-6.2250138',
        longitude: '106.8095679',
        radius_meters: 100,
    });

    const deptForm = useForm({
        company_id: defaultCompanyId,
        parent_id: '',
        code: '',
        name: '',
    });

    const levelForm = useForm({
        company_id: defaultCompanyId,
        code: '',
        name: '',
        rank_order: 1,
    });

    const positionForm = useForm({
        company_id: defaultCompanyId,
        department_id: '',
        job_level_id: '',
        code: '',
        name: '',
    });

    const deptParentOptions = useMemo(
        () => departments.filter((d) => String(d.company_id) === deptForm.data.company_id),
        [departments, deptForm.data.company_id]
    );

    const posDeptOptions = useMemo(
        () => departments.filter((d) => String(d.company_id) === positionForm.data.company_id),
        [departments, positionForm.data.company_id]
    );

    const posLevelOptions = useMemo(
        () => jobLevels.filter((l) => String(l.company_id) === positionForm.data.company_id),
        [jobLevels, positionForm.data.company_id]
    );

    const toggleRevealNpwp = async (publicId: string) => {
        if (revealedNpwps[publicId]) {
            setRevealedNpwps((prev) => {
                const next = { ...prev };
                delete next[publicId];
                return next;
            });
            return;
        }
        const res = await fetch(`/organization/companies/${publicId}/npwp`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (res.ok) {
            const payload = (await res.json()) as { npwp: string | null };
            if (payload.npwp) {
                setRevealedNpwps((prev) => ({ ...prev, [publicId]: payload.npwp as string }));
            }
        }
    };

    const submitCompany = (e: FormEvent) => {
        e.preventDefault();
        companyForm.post('/organization/companies', {
            preserveScroll: true,
            onSuccess: () => companyForm.reset(),
        });
    };

    const submitBranch = (e: FormEvent) => {
        e.preventDefault();
        branchForm.post('/organization/branches', {
            preserveScroll: true,
            onSuccess: () => branchForm.reset('code', 'name', 'jkk_risk_level', 'address'),
        });
    };

    const submitLocation = (e: FormEvent) => {
        e.preventDefault();
        locationForm.post('/organization/office-locations', {
            preserveScroll: true,
            onSuccess: () => locationForm.reset('name', 'address'),
        });
    };

    const submitDept = (e: FormEvent) => {
        e.preventDefault();
        deptForm.post('/organization/departments', {
            preserveScroll: true,
            onSuccess: () => deptForm.reset('parent_id', 'code', 'name'),
        });
    };

    const submitLevel = (e: FormEvent) => {
        e.preventDefault();
        levelForm.post('/organization/job-levels', {
            preserveScroll: true,
            onSuccess: () => levelForm.reset('code', 'name'),
        });
    };

    const submitPosition = (e: FormEvent) => {
        e.preventDefault();
        positionForm.post('/organization/positions', {
            preserveScroll: true,
            onSuccess: () => positionForm.reset('code', 'name'),
        });
    };

    const tabs: { key: OrgTab; label: string; count: number; icon: typeof Building2 }[] = [
        { key: 'companies', label: 'Perusahaan', count: companies.length, icon: Building2 },
        { key: 'branches', label: 'Cabang', count: branches.length, icon: MapPin },
        { key: 'locations', label: 'Lokasi GPS', count: officeLocations.length, icon: Navigation },
        { key: 'departments', label: 'Departemen', count: departments.length, icon: GitBranch },
        {
            key: 'positions',
            label: 'Level & Jabatan',
            count: jobLevels.length + positions.length,
            icon: Briefcase,
        },
    ];

    return (
        <AppLayout title="Organisasi (Modul 3)">
            <Head title="Organisasi" />

            <div className="mb-6 flex flex-wrap gap-2">
                {tabs.map((item) => {
                    const Icon = item.icon;
                    const active = tab === item.key;
                    return (
                        <button
                            key={item.key}
                            type="button"
                            onClick={() => setTab(item.key)}
                            className={`inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-medium transition ${
                                active
                                    ? 'border-slate-900 bg-slate-900 text-white'
                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            }`}
                        >
                            <Icon className="h-3.5 w-3.5" />
                            {item.label}
                            <span
                                className={`rounded-md px-1.5 py-0.5 text-[10px] ${
                                    active
                                        ? 'bg-white/20 text-white'
                                        : 'bg-slate-100 text-slate-600'
                                }`}
                            >
                                {item.count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* COMPANIES */}
            {tab === 'companies' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={submitCompany}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tambah Perusahaan (NPWP otomatis terenkripsi AES-256-GCM)
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-4">
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode (mis. PTABC)"
                                    value={companyForm.data.code}
                                    onChange={(e) => companyForm.setData('code', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Singkat"
                                    value={companyForm.data.name}
                                    onChange={(e) => companyForm.setData('name', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Badan Hukum (PT ...)"
                                    value={companyForm.data.legal_name}
                                    onChange={(e) =>
                                        companyForm.setData('legal_name', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
                                />
                                <input
                                    type="text"
                                    placeholder="NPWP (opsional, terenkripsi)"
                                    value={companyForm.data.npwp}
                                    onChange={(e) => companyForm.setData('npwp', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <select
                                    value={companyForm.data.default_jkk_risk_level}
                                    onChange={(e) =>
                                        companyForm.setData(
                                            'default_jkk_risk_level',
                                            Number(e.target.value)
                                        )
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {[1, 2, 3, 4, 5].map((tier) => (
                                        <option key={tier} value={tier}>
                                            BPJS JKK Tingkat Risiko {tier}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={companyForm.data.default_tax_method}
                                    onChange={(e) =>
                                        companyForm.setData('default_tax_method', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {taxMethods.map((m) => (
                                        <option key={m} value={m}>
                                            PPh 21: {m}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="submit"
                                    disabled={companyForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Perusahaan
                                </button>
                            </div>
                            {companyForm.errors.code && (
                                <p className="mt-2 text-xs text-rose-600">
                                    {companyForm.errors.code}
                                </p>
                            )}
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Perusahaan</th>
                                        <th className="pb-2 font-medium">NPWP (UU PDP)</th>
                                        <th className="pb-2 font-medium">JKK / PPh 21</th>
                                        <th className="pb-2 text-right font-medium">
                                            Cabang / Dept / Jabatan
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {companies.map((c) => (
                                        <tr key={c.public_id}>
                                            <td className="py-3 font-mono font-semibold text-slate-800">
                                                {c.code}
                                            </td>
                                            <td className="py-3">
                                                <p className="font-medium text-slate-900">
                                                    {c.legal_name}
                                                </p>
                                                <p className="text-[11px] text-slate-500">
                                                    {c.name}
                                                </p>
                                            </td>
                                            <td className="py-3">
                                                <div className="flex items-center gap-2 font-mono">
                                                    <span>
                                                        {revealedNpwps[c.public_id] ??
                                                            c.npwp_masked ??
                                                            '—'}
                                                    </span>
                                                    {c.has_npwp && canViewPii && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                toggleRevealNpwp(c.public_id)
                                                            }
                                                            className="text-slate-400 hover:text-slate-800"
                                                            title="Buka NPWP (dicatat ke access_logs)"
                                                        >
                                                            {revealedNpwps[c.public_id] ? (
                                                                <EyeOff className="h-3.5 w-3.5" />
                                                            ) : (
                                                                <Eye className="h-3.5 w-3.5" />
                                                            )}
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-3 text-slate-600">
                                                Tier {c.default_jkk_risk_level} ·{' '}
                                                <span className="uppercase">
                                                    {c.default_tax_method}
                                                </span>
                                            </td>
                                            <td className="py-3 text-right font-medium text-slate-700">
                                                {c.branches_count} / {c.departments_count} /{' '}
                                                {c.positions_count}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* BRANCHES */}
            {tab === 'branches' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={submitBranch}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tambah Cabang Perusahaan
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-4">
                                <select
                                    value={branchForm.data.company_id}
                                    onChange={(e) =>
                                        branchForm.setData('company_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {companies.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode Cabang (mis. CAB-SBY)"
                                    value={branchForm.data.code}
                                    onChange={(e) => branchForm.setData('code', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Cabang"
                                    value={branchForm.data.name}
                                    onChange={(e) => branchForm.setData('name', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <select
                                    value={branchForm.data.time_zone}
                                    onChange={(e) =>
                                        branchForm.setData('time_zone', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {timeZones.map((tz) => (
                                        <option key={tz} value={tz}>
                                            {tz}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={branchForm.data.city_id}
                                    onChange={(e) => branchForm.setData('city_id', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
                                >
                                    <option value="">Pilih Kota (opsional)</option>
                                    {cities.map((ct) => (
                                        <option key={ct.id} value={ct.id}>
                                            {ct.label}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={branchForm.data.jkk_risk_level}
                                    onChange={(e) =>
                                        branchForm.setData('jkk_risk_level', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">JKK: Ikut Default Perusahaan</option>
                                    {[1, 2, 3, 4, 5].map((t) => (
                                        <option key={t} value={t}>
                                            Override JKK Tier {t}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="submit"
                                    disabled={branchForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Cabang
                                </button>
                            </div>
                            {branchForm.errors.code && (
                                <p className="mt-2 text-xs text-rose-600">
                                    {branchForm.errors.code}
                                </p>
                            )}
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Cabang & Perusahaan</th>
                                        <th className="pb-2 font-medium">Zona Waktu</th>
                                        <th className="pb-2 font-medium">Kota</th>
                                        <th className="pb-2 font-medium">Titik GPS</th>
                                        {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {branches.map((b) => (
                                        <tr key={b.id}>
                                            <td className="py-3 font-mono font-semibold text-slate-800">
                                                {b.code}
                                            </td>
                                            <td className="py-3">
                                                <div className="flex items-center gap-1.5">
                                                    <span className="font-medium text-slate-900">
                                                        {b.name}
                                                    </span>
                                                    {b.is_head_office && (
                                                        <span className="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700">
                                                            Head Office
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="text-[11px] text-slate-500">
                                                    {b.company_name}
                                                </p>
                                            </td>
                                            <td className="py-3 font-mono text-slate-600">
                                                {b.time_zone}
                                            </td>
                                            <td className="py-3 text-slate-600">
                                                {b.city_name ?? '—'}
                                            </td>
                                            <td className="py-3 text-slate-700">
                                                {b.office_locations_count} lokasi
                                            </td>
                                            {canManage && (
                                                <td className="py-3 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.delete(
                                                                `/organization/branches/${b.id}`,
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="text-slate-400 hover:text-rose-600"
                                                        title="Hapus cabang"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* OFFICE LOCATIONS (GPS) */}
            {tab === 'locations' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={submitLocation}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tambah Titik Koordinat GPS Kantor (Validasi Absensi Web)
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-6">
                                <select
                                    value={locationForm.data.branch_id}
                                    onChange={(e) =>
                                        locationForm.setData('branch_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {branches.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.code} — {b.name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Lokasi / Gedung"
                                    value={locationForm.data.name}
                                    onChange={(e) => locationForm.setData('name', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="number"
                                    step="0.0000001"
                                    required
                                    placeholder="Latitude"
                                    value={locationForm.data.latitude}
                                    onChange={(e) =>
                                        locationForm.setData('latitude', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="number"
                                    step="0.0000001"
                                    required
                                    placeholder="Longitude"
                                    value={locationForm.data.longitude}
                                    onChange={(e) =>
                                        locationForm.setData('longitude', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="number"
                                    min={10}
                                    max={10000}
                                    required
                                    placeholder="Radius (m)"
                                    value={locationForm.data.radius_meters}
                                    onChange={(e) =>
                                        locationForm.setData(
                                            'radius_meters',
                                            Number(e.target.value)
                                        )
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <button
                                    type="submit"
                                    disabled={locationForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Lokasi
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Lokasi Kantor</th>
                                        <th className="pb-2 font-medium">Cabang</th>
                                        <th className="pb-2 font-medium">Koordinat (Lat, Lng)</th>
                                        <th className="pb-2 font-medium">Radius Geofence</th>
                                        {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {officeLocations.map((loc) => (
                                        <tr key={loc.id}>
                                            <td className="py-3 font-medium text-slate-900">
                                                {loc.name}
                                            </td>
                                            <td className="py-3 text-slate-600">
                                                {loc.branch_name} ({loc.company_name})
                                            </td>
                                            <td className="py-3 font-mono text-slate-700">
                                                {loc.latitude}, {loc.longitude}
                                            </td>
                                            <td className="py-3 font-semibold text-emerald-700">
                                                {loc.radius_meters} meter
                                            </td>
                                            {canManage && (
                                                <td className="py-3 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.delete(
                                                                `/organization/office-locations/${loc.id}`,
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="text-slate-400 hover:text-rose-600"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* DEPARTMENTS */}
            {tab === 'departments' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={submitDept}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tambah Departemen / Divisi
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-5">
                                <select
                                    value={deptForm.data.company_id}
                                    onChange={(e) => {
                                        deptForm.setData('company_id', e.target.value);
                                        deptForm.setData('parent_id', '');
                                    }}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {companies.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={deptForm.data.parent_id}
                                    onChange={(e) => deptForm.setData('parent_id', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Induk: Root (Divisi Utama)</option>
                                    {deptParentOptions.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            Induk: {d.code} — {d.name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode (mis. OPS)"
                                    value={deptForm.data.code}
                                    onChange={(e) => deptForm.setData('code', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Departemen"
                                    value={deptForm.data.name}
                                    onChange={(e) => deptForm.setData('name', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <button
                                    type="submit"
                                    disabled={deptForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan
                                </button>
                            </div>
                            {(deptForm.errors.code || deptForm.errors.name) && (
                                <p className="mt-2 text-xs text-rose-600">
                                    {deptForm.errors.code ?? deptForm.errors.name}
                                </p>
                            )}
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Nama Departemen</th>
                                        <th className="pb-2 font-medium">Induk</th>
                                        <th className="pb-2 font-medium">Perusahaan</th>
                                        <th className="pb-2 font-medium">Jabatan</th>
                                        {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {departments.map((d) => (
                                        <tr key={d.id}>
                                            <td className="py-3 font-mono font-semibold text-slate-800">
                                                {d.code}
                                            </td>
                                            <td className="py-3 font-medium text-slate-900">
                                                {d.name}
                                            </td>
                                            <td className="py-3 text-slate-600">
                                                {d.parent_name ?? 'Root'}
                                            </td>
                                            <td className="py-3 text-slate-600">
                                                {d.company_name}
                                            </td>
                                            <td className="py-3 text-slate-700">
                                                {d.positions_count}
                                            </td>
                                            {canManage && (
                                                <td className="py-3 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.delete(
                                                                `/organization/departments/${d.id}`,
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="text-slate-400 hover:text-rose-600"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* JOB LEVELS & POSITIONS */}
            {tab === 'positions' && (
                <div className="grid gap-6 lg:grid-cols-3">
                    {/* Job Levels */}
                    <div className="space-y-4">
                        {canManage && (
                            <form
                                onSubmit={submitLevel}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                    Tambah Job Level
                                </h2>
                                <div className="space-y-2.5">
                                    <select
                                        value={levelForm.data.company_id}
                                        onChange={(e) =>
                                            levelForm.setData('company_id', e.target.value)
                                        }
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {companies.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Kode (mis. DIR)"
                                        value={levelForm.data.code}
                                        onChange={(e) => levelForm.setData('code', e.target.value)}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="text"
                                        required
                                        placeholder="Nama Level (mis. Director)"
                                        value={levelForm.data.name}
                                        onChange={(e) => levelForm.setData('name', e.target.value)}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="number"
                                        min={1}
                                        required
                                        placeholder="Urutan Rank"
                                        value={levelForm.data.rank_order}
                                        onChange={(e) =>
                                            levelForm.setData('rank_order', Number(e.target.value))
                                        }
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        disabled={levelForm.processing}
                                        className="w-full rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                    >
                                        Tambah Level
                                    </button>
                                </div>
                            </form>
                        )}

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Job Levels ({jobLevels.length})
                            </h2>
                            <div className="space-y-2">
                                {jobLevels.map((l) => (
                                    <div
                                        key={l.id}
                                        className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                                    >
                                        <div>
                                            <span className="mr-1.5 font-mono font-semibold text-slate-800">
                                                #{l.rank_order} {l.code}
                                            </span>
                                            <span className="text-slate-700">{l.name}</span>
                                        </div>
                                        <span className="text-[11px] text-slate-500">
                                            {l.positions_count} jabatan
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    {/* Positions */}
                    <div className="space-y-4 lg:col-span-2">
                        {canManage && (
                            <form
                                onSubmit={submitPosition}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                    Tambah Jabatan (Position)
                                </h2>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    <select
                                        value={positionForm.data.company_id}
                                        onChange={(e) => {
                                            positionForm.setData('company_id', e.target.value);
                                            positionForm.setData('department_id', '');
                                            positionForm.setData('job_level_id', '');
                                        }}
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {companies.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        required
                                        value={positionForm.data.department_id}
                                        onChange={(e) =>
                                            positionForm.setData('department_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        <option value="">Pilih Departemen</option>
                                        {posDeptOptions.map((d) => (
                                            <option key={d.id} value={d.id}>
                                                {d.code} — {d.name}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        required
                                        value={positionForm.data.job_level_id}
                                        onChange={(e) =>
                                            positionForm.setData('job_level_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        <option value="">Pilih Job Level</option>
                                        {posLevelOptions.map((l) => (
                                            <option key={l.id} value={l.id}>
                                                {l.code} — {l.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Kode Jabatan (mis. QA-STF)"
                                        value={positionForm.data.code}
                                        onChange={(e) =>
                                            positionForm.setData('code', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="text"
                                        required
                                        placeholder="Nama Jabatan"
                                        value={positionForm.data.name}
                                        onChange={(e) =>
                                            positionForm.setData('name', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        disabled={positionForm.processing}
                                        className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                    >
                                        Simpan Jabatan
                                    </button>
                                </div>
                                {(positionForm.errors.code || positionForm.errors.name) && (
                                    <p className="mt-2 text-xs text-rose-600">
                                        {positionForm.errors.code ?? positionForm.errors.name}
                                    </p>
                                )}
                            </form>
                        )}

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Daftar Jabatan ({positions.length})
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-slate-200 text-slate-500">
                                            <th className="pb-2 font-medium">Kode</th>
                                            <th className="pb-2 font-medium">Jabatan</th>
                                            <th className="pb-2 font-medium">Departemen</th>
                                            <th className="pb-2 font-medium">Level</th>
                                            {canManage && <th className="pb-2 text-right font-medium">Aksi</th>}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {positions.map((p) => (
                                            <tr key={p.id}>
                                                <td className="py-2.5 font-mono font-semibold text-slate-800">
                                                    {p.code}
                                                </td>
                                                <td className="py-2.5 font-medium text-slate-900">
                                                    {p.name}
                                                </td>
                                                <td className="py-2.5 text-slate-600">
                                                    {p.department_name}
                                                </td>
                                                <td className="py-2.5 text-slate-600">
                                                    {p.job_level_name}
                                                </td>
                                                {canManage && (
                                                    <td className="py-2.5 text-right">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                router.delete(
                                                                    `/organization/positions/${p.id}`,
                                                                    { preserveScroll: true }
                                                                )
                                                            }
                                                            className="text-slate-400 hover:text-rose-600"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
