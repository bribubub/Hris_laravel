import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Award,
    Briefcase,
    CheckCircle2,
    CreditCard,
    Download,
    Eye,
    EyeOff,
    FileText,
    GraduationCap,
    HeartHandshake,
    RefreshCw,
    Shield,
    Trash2,
    Upload,
} from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

interface LookupItem {
    id: number;
    code: string;
    label_id: string;
}

interface PeriodItem {
    id: number;
    public_id: string;
    company_id: number;
    company_name: string | null;
    employee_number: string;
    hire_date: string | null;
    probation_end_date: string | null;
    termination_date: string | null;
    is_active: boolean;
    status_code: string | null;
    status_label: string | null;
    is_rehire: boolean;
    rehire_from_number: string | null;
    assignments: {
        id: number;
        branch_name: string | null;
        department_name: string | null;
        position_name: string | null;
        manager_name: string | null;
        effective_from: string | null;
        effective_to: string | null;
        assignment_reason: string | null;
        is_active: boolean;
    }[];
    contracts: {
        id: number;
        contract_type_label: string | null;
        contract_number: string;
        start_date: string | null;
        end_date: string | null;
        signed_at: string | null;
        notes: string | null;
        file_name: string | null;
        file_download_url: string | null;
    }[];
    disciplinary_actions: {
        id: number;
        type_code: string | null;
        type_label: string | null;
        reference_number: string | null;
        effective_from: string | null;
        valid_until: string | null;
        reason: string;
        issued_by_email: string | null;
        file_name: string | null;
        file_download_url: string | null;
    }[];
}

interface EmployeeDetailProps {
    canManage: boolean;
    canViewPii: boolean;
    employee: {
        public_id: string;
        full_name: string;
        nickname: string | null;
        birth_place: string | null;
        birth_date: string | null;
        gender_id: number | null;
        gender_label: string | null;
        religion_id: number | null;
        religion_label: string | null;
        marital_status_id: number | null;
        marital_status_label: string | null;
        blood_type: string | null;
        nik_masked: string | null;
        photo_url: string | null;
        contacts: {
            id: number;
            contact_type_label: string | null;
            contact_value: string;
            contact_name: string | null;
            relationship_label: string | null;
            is_primary: boolean;
            is_emergency_contact: boolean;
            emergency_priority: number | null;
        }[];
        addresses: {
            id: number;
            address_type: string;
            address_line: string;
            province_name: string | null;
            city_name: string | null;
            postal_code: string | null;
            is_primary: boolean;
        }[];
        families: {
            id: number;
            relationship_label: string | null;
            full_name: string;
            nik_masked: string | null;
            birth_date: string | null;
            gender_label: string | null;
            phone: string | null;
            is_bpjs_covered: boolean;
            is_ptkp_dependent: boolean;
            is_emergency_contact: boolean;
        }[];
        documents: {
            id: number;
            document_type_label: string | null;
            document_number: string | null;
            issued_at: string | null;
            expires_at: string | null;
            notes: string | null;
            verified_by_email: string | null;
            verified_at: string | null;
            file_name: string | null;
            file_download_url: string | null;
        }[];
        education_history: {
            id: number;
            level_label: string | null;
            institution_name: string;
            major: string | null;
            start_year: number | null;
            end_year: number | null;
            gpa: number | null;
        }[];
        work_experiences: {
            id: number;
            company_name: string;
            position_title: string;
            start_date: string | null;
            end_date: string | null;
            reason_for_leaving: string | null;
        }[];
        certifications: {
            id: number;
            name: string;
            issuer: string;
            credential_number: string | null;
            issued_at: string | null;
            expires_at: string | null;
            is_mandatory: boolean;
            file_name: string | null;
            file_download_url: string | null;
        }[];
        tax_profiles: {
            id: number;
            npwp_masked: string | null;
            has_npwp: boolean;
            ptkp_code: string | null;
            ptkp_label: string | null;
            tax_method: string;
            effective_from: string | null;
            effective_to: string | null;
            is_active: boolean;
        }[];
        bpjs_records: {
            id: number;
            bpjs_program_code: string;
            card_masked: string | null;
            enrolled_at: string | null;
            terminated_at: string | null;
            is_active: boolean;
        }[];
        bank_accounts: {
            id: number;
            bank_name: string | null;
            bank_code: string | null;
            account_holder_name: string;
            account_masked: string | null;
            branch_name: string | null;
            is_primary: boolean;
        }[];
        employment_periods: PeriodItem[];
    };
    options: {
        companies: { id: number; code: string; name: string }[];
        branches: { id: number; company_id: number; code: string; name: string }[];
        departments: { id: number; company_id: number; code: string; name: string }[];
        positions: { id: number; company_id: number; department_id: number; code: string; name: string }[];
        managers: { employment_period_id: number; company_id: number; employee_number: string; full_name: string }[];
        provinces: { id: number; name: string }[];
        cities: { id: number; province_id: number; name: string }[];
        banks: { id: number; code: string; name: string }[];
        documentTypes: { id: number; code: string; label_id: string; retention_months: number | null }[];
        bpjsPrograms: { code: string; name: string }[];
        lookups: Record<string, LookupItem[]>;
    };
}

type DetailTab = 'lifecycle' | 'contracts_sp' | 'tax_bpjs_bank' | 'personal' | 'documents' | 'career';

export default function EmployeeShow({ canManage, canViewPii, employee, options }: EmployeeDetailProps) {
    const [tab, setTab] = useState<DetailTab>('lifecycle');
    const [revealed, setRevealed] = useState<Record<string, string>>({});
    const [selectedPeriodPublicId, setSelectedPeriodPublicId] = useState<string>(
        employee.employment_periods[0]?.public_id ?? ''
    );
    const [showRehire, setShowRehire] = useState(false);

    const activePeriod = useMemo(
        () =>
            employee.employment_periods.find((p) => p.public_id === selectedPeriodPublicId) ??
            employee.employment_periods[0] ??
            null,
        [employee.employment_periods, selectedPeriodPublicId]
    );

    const revealPii = async (key: string, field: string, recordId?: number) => {
        if (revealed[key]) {
            setRevealed((prev) => {
                const copy = { ...prev };
                delete copy[key];
                return copy;
            });
            return;
        }
        const url = recordId
            ? `/employees/${employee.public_id}/pii/${field}/${recordId}`
            : `/employees/${employee.public_id}/pii/${field}`;
        const res = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (res.ok) {
            const data = (await res.json()) as { value: string | null };
            if (data.value) {
                setRevealed((prev) => ({ ...prev, [key]: data.value as string }));
            }
        }
    };

    // Forms
    const assignForm = useForm({
        branch_id: '',
        department_id: '',
        position_id: '',
        manager_period_id: '',
        effective_from: new Date().toISOString().slice(0, 10),
        assignment_reason: '',
    });

    const endPeriodForm = useForm({
        termination_date: new Date().toISOString().slice(0, 10),
    });

    const rehireForm = useForm({
        company_id: options.companies[0]?.id ? String(options.companies[0].id) : '',
        employee_number: '',
        hire_date: new Date().toISOString().slice(0, 10),
        employment_status_id: String(
            options.lookups.employment_status?.find((s) => s.code === 'ACTIVE')?.id ??
                options.lookups.employment_status?.[0]?.id ??
                ''
        ),
        branch_id: '',
        department_id: '',
        position_id: '',
    });

    const contractForm = useForm<{
        contract_type_id: string;
        contract_number: string;
        start_date: string;
        end_date: string;
        file: File | null;
    }>({
        contract_type_id: String(options.lookups.contract_type?.[0]?.id ?? ''),
        contract_number: '',
        start_date: new Date().toISOString().slice(0, 10),
        end_date: '',
        file: null,
    });

    const spForm = useForm<{
        disciplinary_type_id: string;
        reference_number: string;
        effective_from: string;
        valid_until: string;
        reason: string;
        file: File | null;
    }>({
        disciplinary_type_id: String(options.lookups.disciplinary_type?.[1]?.id ?? ''),
        reference_number: '',
        effective_from: new Date().toISOString().slice(0, 10),
        valid_until: '',
        reason: '',
        file: null,
    });

    const taxForm = useForm({
        npwp: '',
        ptkp_status_id: String(options.lookups.ptkp_status?.[0]?.id ?? ''),
        tax_method: 'gross',
        effective_from: new Date().toISOString().slice(0, 10),
    });

    const bpjsForm = useForm({
        bpjs_program_code: options.bpjsPrograms[0]?.code ?? 'JKN',
        card_number: '',
        enrolled_at: new Date().toISOString().slice(0, 10),
    });

    const bankForm = useForm({
        bank_id: options.banks[0]?.id ? String(options.banks[0].id) : '',
        account_holder_name: employee.full_name,
        account_number: '',
        branch_name: '',
        is_primary: true,
    });

    const contactForm = useForm({
        contact_type_id: String(options.lookups.contact_type?.[0]?.id ?? ''),
        contact_value: '',
        contact_name: '',
        is_primary: true,
        is_emergency_contact: false,
    });

    const addressForm = useForm({
        address_type: 'domicile',
        address_line: '',
        province_id: '',
        city_id: '',
        postal_code: '',
        is_primary: true,
    });

    const familyForm = useForm({
        relationship_id: String(options.lookups.family_relationship?.[0]?.id ?? ''),
        full_name: '',
        nik: '',
        birth_date: '',
        phone: '',
        is_bpjs_covered: false,
        is_ptkp_dependent: false,
        is_emergency_contact: false,
    });

    const docForm = useForm<{
        document_type_id: string;
        document_number: string;
        issued_at: string;
        expires_at: string;
        file: File | null;
    }>({
        document_type_id: String(options.documentTypes[0]?.id ?? ''),
        document_number: '',
        issued_at: '',
        expires_at: '',
        file: null,
    });

    const eduForm = useForm({
        education_level_id: String(options.lookups.education_level?.[2]?.id ?? ''),
        institution_name: '',
        major: '',
        start_year: '',
        end_year: '',
        gpa: '',
    });

    const expForm = useForm({
        company_name: '',
        position_title: '',
        start_date: '',
        end_date: '',
        reason_for_leaving: '',
    });

    const certForm = useForm<{
        name: string;
        issuer: string;
        credential_number: string;
        issued_at: string;
        expires_at: string;
        is_mandatory: boolean;
        file: File | null;
    }>({
        name: '',
        issuer: '',
        credential_number: '',
        issued_at: new Date().toISOString().slice(0, 10),
        expires_at: '',
        is_mandatory: false,
        file: null,
    });

    const activeCompanyId = activePeriod ? String(activePeriod.company_id) : '';
    const assignBranches = options.branches.filter((b) => String(b.company_id) === activeCompanyId);
    const assignDepts = options.departments.filter((d) => String(d.company_id) === activeCompanyId);
    const assignPositions = options.positions.filter(
        (p) =>
            String(p.company_id) === activeCompanyId &&
            (!assignForm.data.department_id ||
                String(p.department_id) === assignForm.data.department_id)
    );

    const rehireBranches = options.branches.filter(
        (b) => String(b.company_id) === rehireForm.data.company_id
    );
    const rehireDepts = options.departments.filter(
        (d) => String(d.company_id) === rehireForm.data.company_id
    );
    const rehirePositions = options.positions.filter(
        (p) =>
            String(p.company_id) === rehireForm.data.company_id &&
            (!rehireForm.data.department_id ||
                String(p.department_id) === rehireForm.data.department_id)
    );

    const addrCities = options.cities.filter(
        (c) => !addressForm.data.province_id || String(c.province_id) === addressForm.data.province_id
    );

    const submitAssignment = (e: FormEvent) => {
        e.preventDefault();
        if (!activePeriod) return;
        assignForm.post(`/employees/periods/${activePeriod.public_id}/assignments`, {
            preserveScroll: true,
            onSuccess: () => assignForm.reset('assignment_reason'),
        });
    };

    const submitEndPeriod = (e: FormEvent) => {
        e.preventDefault();
        if (!activePeriod) return;
        endPeriodForm.patch(`/employees/periods/${activePeriod.public_id}/end`, {
            preserveScroll: true,
        });
    };

    const submitRehire = (e: FormEvent) => {
        e.preventDefault();
        rehireForm.post(`/employees/${employee.public_id}/rehire`, {
            preserveScroll: true,
            onSuccess: () => {
                rehireForm.reset('employee_number', 'branch_id', 'department_id', 'position_id');
                setShowRehire(false);
            },
        });
    };

    const tabs: { key: DetailTab; label: string; icon: typeof Briefcase }[] = [
        { key: 'lifecycle', label: 'Masa Kerja, Mutasi & Rehire', icon: Briefcase },
        { key: 'contracts_sp', label: 'Kontrak & Disiplin (SP)', icon: AlertTriangle },
        { key: 'tax_bpjs_bank', label: 'Pajak, BPJS & Bank', icon: CreditCard },
        { key: 'personal', label: 'Kontak, Alamat & Keluarga', icon: HeartHandshake },
        { key: 'documents', label: 'Dokumen Privat', icon: FileText },
        { key: 'career', label: 'Pendidikan, Pengalaman & Sertifikasi', icon: GraduationCap },
    ];

    return (
        <AppLayout title={employee.full_name}>
            <Head title={employee.full_name} />

            {/* Top Header */}
            <div className="mb-5">
                <Link
                    href="/employees"
                    className="inline-flex items-center gap-1.5 text-xs font-medium text-slate-500 hover:text-slate-900"
                >
                    <ArrowLeft className="h-3.5 w-3.5" /> Kembali ke Direktori Karyawan
                </Link>
            </div>

            <div className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                <div className="flex items-center gap-4">
                    {employee.photo_url ? (
                        <img
                            src={employee.photo_url}
                            alt={employee.full_name}
                            className="h-14 w-14 rounded-2xl object-cover ring-1 ring-slate-200"
                        />
                    ) : (
                        <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-900 text-lg font-bold text-white">
                            {employee.full_name.slice(0, 2).toUpperCase()}
                        </div>
                    )}
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="text-lg font-bold text-slate-900">
                                {employee.full_name}
                            </h2>
                            {activePeriod && (
                                <span className="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">
                                    {activePeriod.employee_number}
                                </span>
                            )}
                            {activePeriod?.is_rehire && (
                                <span className="rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">
                                    Rehire
                                </span>
                            )}
                        </div>
                        <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                            <span>{employee.gender_label ?? '—'}</span>
                            <span>{employee.marital_status_label ?? '—'}</span>
                            <span className="inline-flex items-center gap-1.5 font-mono text-slate-700">
                                NIK: {revealed.nik ?? employee.nik_masked ?? '—'}
                                {canViewPii && (
                                    <button
                                        type="button"
                                        onClick={() => revealPii('nik', 'nik')}
                                        className="text-slate-400 hover:text-slate-800"
                                        title="Buka NIK (tercatat di access_logs)"
                                    >
                                        {revealed.nik ? (
                                            <EyeOff className="h-3.5 w-3.5" />
                                        ) : (
                                            <Eye className="h-3.5 w-3.5" />
                                        )}
                                    </button>
                                )}
                            </span>
                        </div>
                    </div>
                </div>

                {canManage && (
                    <button
                        type="button"
                        onClick={() => {
                            setTab('lifecycle');
                            setShowRehire((prev) => !prev);
                        }}
                        className="inline-flex items-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                    >
                        <RefreshCw className="h-3.5 w-3.5" />
                        Rehire / Masa Kerja Baru
                    </button>
                )}
            </div>

            {/* Tabs */}
            <div className="mb-6 flex flex-wrap gap-2">
                {tabs.map((item) => {
                    const Icon = item.icon;
                    const isActive = tab === item.key;
                    return (
                        <button
                            key={item.key}
                            type="button"
                            onClick={() => setTab(item.key)}
                            className={`inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-medium transition ${
                                isActive
                                    ? 'border-slate-900 bg-slate-900 text-white'
                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            }`}
                        >
                            <Icon className="h-3.5 w-3.5" />
                            {item.label}
                        </button>
                    );
                })}
            </div>

            {/* TAB 1: LIFECYCLE, MUTASI & REHIRE */}
            {tab === 'lifecycle' && (
                <div className="space-y-6">
                    {showRehire && canManage && (
                        <form
                            onSubmit={submitRehire}
                            className="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-5"
                        >
                            <h3 className="mb-3 text-sm font-semibold text-indigo-950">
                                Rehire / Tambah Masa Kerja Baru (employment_periods)
                            </h3>
                            <div className="grid gap-3 sm:grid-cols-4">
                                <select
                                    value={rehireForm.data.company_id}
                                    onChange={(e) => {
                                        rehireForm.setData('company_id', e.target.value);
                                        rehireForm.setData('branch_id', '');
                                        rehireForm.setData('department_id', '');
                                        rehireForm.setData('position_id', '');
                                    }}
                                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                                >
                                    {options.companies.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="NIP Baru (mis. EMP-REHIRE-01)"
                                    value={rehireForm.data.employee_number}
                                    onChange={(e) =>
                                        rehireForm.setData('employee_number', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs"
                                />
                                <input
                                    type="date"
                                    required
                                    value={rehireForm.data.hire_date}
                                    onChange={(e) =>
                                        rehireForm.setData('hire_date', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                                />
                                <select
                                    required
                                    value={rehireForm.data.branch_id}
                                    onChange={(e) =>
                                        rehireForm.setData('branch_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Cabang</option>
                                    {rehireBranches.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    required
                                    value={rehireForm.data.department_id}
                                    onChange={(e) => {
                                        rehireForm.setData('department_id', e.target.value);
                                        rehireForm.setData('position_id', '');
                                    }}
                                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Departemen</option>
                                    {rehireDepts.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    required
                                    value={rehireForm.data.position_id}
                                    onChange={(e) =>
                                        rehireForm.setData('position_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Jabatan</option>
                                    {rehirePositions.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="submit"
                                    disabled={rehireForm.processing}
                                    className="rounded-lg bg-indigo-700 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-800 sm:col-span-2"
                                >
                                    Proses Rehire
                                </button>
                            </div>
                            {(rehireForm.errors.company_id || rehireForm.errors.employee_number) && (
                                <p className="mt-2 text-xs text-rose-600">
                                    {rehireForm.errors.company_id ??
                                        rehireForm.errors.employee_number}
                                </p>
                            )}
                        </form>
                    )}

                    {/* Period Selector */}
                    <div className="grid gap-4 lg:grid-cols-3">
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                Riwayat Masa Kerja ({employee.employment_periods.length})
                            </h3>
                            <div className="space-y-2">
                                {employee.employment_periods.map((p) => (
                                    <button
                                        key={p.public_id}
                                        type="button"
                                        onClick={() => setSelectedPeriodPublicId(p.public_id)}
                                        className={`w-full rounded-xl border p-3 text-left text-xs transition ${
                                            activePeriod?.public_id === p.public_id
                                                ? 'border-slate-900 bg-slate-900 text-white'
                                                : 'border-slate-200 bg-white text-slate-800 hover:bg-slate-50'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="font-mono font-semibold">
                                                {p.employee_number}
                                            </span>
                                            <span className="text-[10px] opacity-80">
                                                {p.is_active ? 'Aktif' : 'Selesai'}
                                            </span>
                                        </div>
                                        <p className="mt-0.5 font-medium">{p.company_name}</p>
                                        <p className="mt-0.5 text-[11px] opacity-75">
                                            {p.hire_date} → {p.termination_date ?? 'Sekarang'}
                                        </p>
                                        {p.rehire_from_number && (
                                            <p className="mt-1 text-[10px] opacity-80">
                                                Rehire dari: {p.rehire_from_number}
                                            </p>
                                        )}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-5 lg:col-span-2">
                            {activePeriod && canManage && activePeriod.is_active && (
                                <form
                                    onSubmit={submitAssignment}
                                    className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                                >
                                    <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                        Mutasi / Promosi (Effective-Dated Assignment)
                                    </h3>
                                    <div className="grid gap-3 sm:grid-cols-3">
                                        <select
                                            required
                                            value={assignForm.data.branch_id}
                                            onChange={(e) =>
                                                assignForm.setData('branch_id', e.target.value)
                                            }
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        >
                                            <option value="">Cabang Baru</option>
                                            {assignBranches.map((b) => (
                                                <option key={b.id} value={b.id}>
                                                    {b.name}
                                                </option>
                                            ))}
                                        </select>
                                        <select
                                            required
                                            value={assignForm.data.department_id}
                                            onChange={(e) => {
                                                assignForm.setData('department_id', e.target.value);
                                                assignForm.setData('position_id', '');
                                            }}
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        >
                                            <option value="">Departemen Baru</option>
                                            {assignDepts.map((d) => (
                                                <option key={d.id} value={d.id}>
                                                    {d.name}
                                                </option>
                                            ))}
                                        </select>
                                        <select
                                            required
                                            value={assignForm.data.position_id}
                                            onChange={(e) =>
                                                assignForm.setData('position_id', e.target.value)
                                            }
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        >
                                            <option value="">Jabatan Baru</option>
                                            {assignPositions.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.name}
                                                </option>
                                            ))}
                                        </select>
                                        <input
                                            type="date"
                                            required
                                            value={assignForm.data.effective_from}
                                            onChange={(e) =>
                                                assignForm.setData('effective_from', e.target.value)
                                            }
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                        <input
                                            type="text"
                                            placeholder="Alasan (Promosi / Rotasi)"
                                            value={assignForm.data.assignment_reason}
                                            onChange={(e) =>
                                                assignForm.setData(
                                                    'assignment_reason',
                                                    e.target.value
                                                )
                                            }
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                        <button
                                            type="submit"
                                            disabled={assignForm.processing}
                                            className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                        >
                                            Catat Penempatan
                                        </button>
                                    </div>
                                    {assignForm.errors.effective_from && (
                                        <p className="mt-2 text-xs text-rose-600">
                                            {assignForm.errors.effective_from}
                                        </p>
                                    )}
                                </form>
                            )}

                            {activePeriod && (
                                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-sm font-semibold text-slate-900">
                                            Histori Penempatan — {activePeriod.employee_number}
                                        </h3>
                                        {canManage && activePeriod.is_active && (
                                            <form
                                                onSubmit={submitEndPeriod}
                                                className="flex items-center gap-2"
                                            >
                                                <input
                                                    type="date"
                                                    required
                                                    value={endPeriodForm.data.termination_date}
                                                    onChange={(e) =>
                                                        endPeriodForm.setData(
                                                            'termination_date',
                                                            e.target.value
                                                        )
                                                    }
                                                    className="rounded-lg border border-rose-200 px-2 py-1 text-xs"
                                                />
                                                <button
                                                    type="submit"
                                                    className="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-rose-700"
                                                >
                                                    Akhiri Masa Kerja
                                                </button>
                                            </form>
                                        )}
                                    </div>

                                    <div className="space-y-2.5">
                                        {activePeriod.assignments.map((a) => (
                                            <div
                                                key={a.id}
                                                className={`rounded-xl border p-3.5 text-xs ${
                                                    a.is_active
                                                        ? 'border-emerald-200 bg-emerald-50/40'
                                                        : 'border-slate-200 bg-slate-50/50'
                                                }`}
                                            >
                                                <div className="flex items-center justify-between">
                                                    <p className="font-semibold text-slate-900">
                                                        {a.position_name} — {a.department_name}
                                                    </p>
                                                    <span className="font-mono text-[11px] text-slate-600">
                                                        {a.effective_from} →{' '}
                                                        {a.effective_to ?? 'Aktif'}
                                                    </span>
                                                </div>
                                                <p className="mt-1 text-slate-600">
                                                    Cabang: {a.branch_name}
                                                    {a.manager_name
                                                        ? ` · Atasan: ${a.manager_name}`
                                                        : ''}
                                                    {a.assignment_reason
                                                        ? ` · ${a.assignment_reason}`
                                                        : ''}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 2: CONTRACTS & DISCIPLINARY (SP) */}
            {tab === 'contracts_sp' && activePeriod && (
                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="space-y-4">
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    contractForm.post(
                                        `/employees/periods/${activePeriod.public_id}/contracts`,
                                        {
                                            forceFormData: true,
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                contractForm.reset(
                                                    'contract_number',
                                                    'end_date',
                                                    'file'
                                                ),
                                        }
                                    );
                                }}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                    Tambah Kontrak Kerja ({activePeriod.employee_number})
                                </h3>
                                <div className="grid gap-2.5 sm:grid-cols-2">
                                    <select
                                        value={contractForm.data.contract_type_id}
                                        onChange={(e) =>
                                            contractForm.setData('contract_type_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {(options.lookups.contract_type ?? []).map((ct) => (
                                            <option key={ct.id} value={ct.id}>
                                                {ct.label_id}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        required
                                        placeholder="No. Kontrak"
                                        value={contractForm.data.contract_number}
                                        onChange={(e) =>
                                            contractForm.setData('contract_number', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        required
                                        value={contractForm.data.start_date}
                                        onChange={(e) =>
                                            contractForm.setData('start_date', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        value={contractForm.data.end_date}
                                        onChange={(e) =>
                                            contractForm.setData('end_date', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        onChange={(e) =>
                                            contractForm.setData(
                                                'file',
                                                e.target.files?.[0] ?? null
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs sm:col-span-2"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={contractForm.processing}
                                    className="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Kontrak
                                </button>
                            </form>
                        )}

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                Riwayat Kontrak ({activePeriod.contracts.length})
                            </h3>
                            <div className="space-y-2.5">
                                {activePeriod.contracts.map((c) => (
                                    <div
                                        key={c.id}
                                        className="flex items-center justify-between rounded-xl border border-slate-200 p-3 text-xs"
                                    >
                                        <div>
                                            <p className="font-semibold text-slate-900">
                                                {c.contract_number} ({c.contract_type_label})
                                            </p>
                                            <p className="text-slate-500">
                                                {c.start_date} → {c.end_date ?? 'Tidak Terbatas'}
                                            </p>
                                        </div>
                                        {c.file_download_url && (
                                            <a
                                                href={c.file_download_url}
                                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                            >
                                                <Download className="h-3.5 w-3.5" /> PDF
                                            </a>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="space-y-4">
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    spForm.post(
                                        `/employees/periods/${activePeriod.public_id}/disciplinary`,
                                        {
                                            forceFormData: true,
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                spForm.reset('reference_number', 'reason', 'file'),
                                        }
                                    );
                                }}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                    Catat Tindakan Disipliner (Teguran / SP1–SP3 / Skorsing)
                                </h3>
                                <div className="grid gap-2.5 sm:grid-cols-2">
                                    <select
                                        value={spForm.data.disciplinary_type_id}
                                        onChange={(e) =>
                                            spForm.setData('disciplinary_type_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {(options.lookups.disciplinary_type ?? []).map((dt) => (
                                            <option key={dt.id} value={dt.id}>
                                                {dt.label_id}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        placeholder="No. Surat SP"
                                        value={spForm.data.reference_number}
                                        onChange={(e) =>
                                            spForm.setData('reference_number', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        required
                                        value={spForm.data.effective_from}
                                        onChange={(e) =>
                                            spForm.setData('effective_from', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        placeholder="Berlaku s/d (+6 bln otomatis)"
                                        value={spForm.data.valid_until}
                                        onChange={(e) =>
                                            spForm.setData('valid_until', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <textarea
                                        required
                                        rows={2}
                                        placeholder="Alasan / kronologi pelanggaran..."
                                        value={spForm.data.reason}
                                        onChange={(e) => spForm.setData('reason', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
                                    />
                                    <input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        onChange={(e) =>
                                            spForm.setData('file', e.target.files?.[0] ?? null)
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs sm:col-span-2"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={spForm.processing}
                                    className="mt-3 rounded-lg bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700"
                                >
                                    Terbitkan Catatan SP
                                </button>
                            </form>
                        )}

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                Riwayat SP / Disiplin ({activePeriod.disciplinary_actions.length})
                            </h3>
                            <div className="space-y-2.5">
                                {activePeriod.disciplinary_actions.map((da) => (
                                    <div
                                        key={da.id}
                                        className="rounded-xl border border-rose-100 bg-rose-50/40 p-3 text-xs"
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="font-semibold text-rose-900">
                                                {da.type_label}{' '}
                                                {da.reference_number
                                                    ? `(${da.reference_number})`
                                                    : ''}
                                            </span>
                                            <span className="font-mono text-[11px] text-slate-600">
                                                {da.effective_from} s/d {da.valid_until}
                                            </span>
                                        </div>
                                        <p className="mt-1 text-slate-700">{da.reason}</p>
                                        {da.file_download_url && (
                                            <a
                                                href={da.file_download_url}
                                                className="mt-2 inline-flex items-center gap-1 text-xs font-medium text-rose-700 hover:underline"
                                            >
                                                <Download className="h-3.5 w-3.5" /> Unduh Berkas SP
                                            </a>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: TAX, BPJS & BANK (ALL ENCRYPTED PII) */}
            {tab === 'tax_bpjs_bank' && (
                <div className="space-y-6">
                    {/* Tax Profile */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                            <Shield className="h-4 w-4 text-emerald-600" /> Profil Pajak PPh 21
                            (NPWP Terenkripsi + PTKP)
                        </h3>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    taxForm.post(`/employees/${employee.public_id}/tax-profiles`, {
                                        preserveScroll: true,
                                        onSuccess: () => taxForm.reset('npwp'),
                                    });
                                }}
                                className="mb-4 grid gap-2.5 sm:grid-cols-5"
                            >
                                <input
                                    type="text"
                                    placeholder="NPWP (opsional)"
                                    value={taxForm.data.npwp}
                                    onChange={(e) => taxForm.setData('npwp', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                />
                                <select
                                    value={taxForm.data.ptkp_status_id}
                                    onChange={(e) =>
                                        taxForm.setData('ptkp_status_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {(options.lookups.ptkp_status ?? []).map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.code} — {p.label_id}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={taxForm.data.tax_method}
                                    onChange={(e) => taxForm.setData('tax_method', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="gross">Gross</option>
                                    <option value="gross_up">Gross-Up</option>
                                    <option value="net">Net</option>
                                </select>
                                <input
                                    type="date"
                                    required
                                    value={taxForm.data.effective_from}
                                    onChange={(e) =>
                                        taxForm.setData('effective_from', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <button
                                    type="submit"
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Pajak
                                </button>
                            </form>
                        )}
                        <div className="space-y-2">
                            {employee.tax_profiles.map((tp) => {
                                const key = `npwp-${tp.id}`;
                                return (
                                    <div
                                        key={tp.id}
                                        className="flex flex-wrap items-center justify-between rounded-xl border border-slate-200 p-3 text-xs"
                                    >
                                        <div className="flex items-center gap-3">
                                            <span className="font-semibold text-slate-900">
                                                PTKP {tp.ptkp_code}
                                            </span>
                                            <span className="uppercase text-slate-600">
                                                {tp.tax_method}
                                            </span>
                                            <span className="inline-flex items-center gap-1.5 font-mono text-slate-700">
                                                NPWP: {revealed[key] ?? tp.npwp_masked ?? '—'}
                                                {tp.has_npwp && canViewPii && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            revealPii(key, 'npwp', tp.id)
                                                        }
                                                        className="text-slate-400 hover:text-slate-800"
                                                    >
                                                        {revealed[key] ? (
                                                            <EyeOff className="h-3.5 w-3.5" />
                                                        ) : (
                                                            <Eye className="h-3.5 w-3.5" />
                                                        )}
                                                    </button>
                                                )}
                                            </span>
                                        </div>
                                        <span className="font-mono text-[11px] text-slate-500">
                                            {tp.effective_from} → {tp.effective_to ?? 'Aktif'}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    {/* BPJS & Bank side-by-side */}
                    <div className="grid gap-6 lg:grid-cols-2">
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                Kepesertaan BPJS (Kartu Terenkripsi)
                            </h3>
                            {canManage && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        bpjsForm.post(`/employees/${employee.public_id}/bpjs`, {
                                            preserveScroll: true,
                                            onSuccess: () => bpjsForm.reset('card_number'),
                                        });
                                    }}
                                    className="mb-4 grid gap-2 sm:grid-cols-4"
                                >
                                    <select
                                        value={bpjsForm.data.bpjs_program_code}
                                        onChange={(e) =>
                                            bpjsForm.setData('bpjs_program_code', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    >
                                        {options.bpjsPrograms.map((bp) => (
                                            <option key={bp.code} value={bp.code}>
                                                {bp.code}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        required
                                        placeholder="No. Kartu BPJS"
                                        value={bpjsForm.data.card_number}
                                        onChange={(e) =>
                                            bpjsForm.setData('card_number', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 font-mono text-xs"
                                    />
                                    <input
                                        type="date"
                                        required
                                        value={bpjsForm.data.enrolled_at}
                                        onChange={(e) =>
                                            bpjsForm.setData('enrolled_at', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                                    >
                                        Simpan
                                    </button>
                                </form>
                            )}
                            <div className="space-y-2">
                                {employee.bpjs_records.map((b) => {
                                    const key = `bpjs-${b.id}`;
                                    return (
                                        <div
                                            key={b.id}
                                            className="flex items-center justify-between rounded-xl border border-slate-200 p-3 text-xs"
                                        >
                                            <div>
                                                <span className="font-mono font-semibold text-slate-900">
                                                    {b.bpjs_program_code}
                                                </span>{' '}
                                                <span className="font-mono text-slate-600">
                                                    {revealed[key] ?? b.card_masked}
                                                </span>
                                                {canViewPii && (
                                                    <button
                                                        type="button"
                                                        onClick={() => revealPii(key, 'bpjs', b.id)}
                                                        className="ml-1.5 text-slate-400 hover:text-slate-800"
                                                    >
                                                        {revealed[key] ? (
                                                            <EyeOff className="inline h-3.5 w-3.5" />
                                                        ) : (
                                                            <Eye className="inline h-3.5 w-3.5" />
                                                        )}
                                                    </button>
                                                )}
                                            </div>
                                            <span
                                                className={`rounded px-1.5 py-0.5 text-[10px] font-medium ${
                                                    b.is_active
                                                        ? 'bg-emerald-50 text-emerald-700'
                                                        : 'bg-slate-100 text-slate-500'
                                                }`}
                                            >
                                                {b.is_active ? 'Aktif' : 'Nonaktif'}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h3 className="mb-3 text-sm font-semibold text-slate-900">
                                Rekening Bank Payroll (Terenkripsi)
                            </h3>
                            {canManage && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        bankForm.post(
                                            `/employees/${employee.public_id}/bank-accounts`,
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    bankForm.reset('account_number', 'branch_name'),
                                            }
                                        );
                                    }}
                                    className="mb-4 grid gap-2 sm:grid-cols-2"
                                >
                                    <select
                                        value={bankForm.data.bank_id}
                                        onChange={(e) =>
                                            bankForm.setData('bank_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    >
                                        {options.banks.map((bk) => (
                                            <option key={bk.id} value={bk.id}>
                                                {bk.code} — {bk.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        required
                                        placeholder="No. Rekening"
                                        value={bankForm.data.account_number}
                                        onChange={(e) =>
                                            bankForm.setData('account_number', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 font-mono text-xs"
                                    />
                                    <input
                                        type="text"
                                        required
                                        placeholder="Nama Pemilik Rekening"
                                        value={bankForm.data.account_holder_name}
                                        onChange={(e) =>
                                            bankForm.setData('account_holder_name', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                                    >
                                        Simpan Rekening
                                    </button>
                                </form>
                            )}
                            <div className="space-y-2">
                                {employee.bank_accounts.map((ba) => {
                                    const key = `bank-${ba.id}`;
                                    return (
                                        <div
                                            key={ba.id}
                                            className="flex items-center justify-between rounded-xl border border-slate-200 p-3 text-xs"
                                        >
                                            <div>
                                                <p className="font-semibold text-slate-900">
                                                    {ba.bank_name}{' '}
                                                    {ba.is_primary && (
                                                        <span className="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] text-emerald-700">
                                                            Utama
                                                        </span>
                                                    )}
                                                </p>
                                                <p className="font-mono text-slate-600">
                                                    {revealed[key] ?? ba.account_masked} ·{' '}
                                                    {ba.account_holder_name}
                                                    {canViewPii && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                revealPii(key, 'bank', ba.id)
                                                            }
                                                            className="ml-1.5 text-slate-400 hover:text-slate-800"
                                                        >
                                                            {revealed[key] ? (
                                                                <EyeOff className="inline h-3.5 w-3.5" />
                                                            ) : (
                                                                <Eye className="inline h-3.5 w-3.5" />
                                                            )}
                                                        </button>
                                                    )}
                                                </p>
                                            </div>
                                            {canManage && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.delete(
                                                            `/employees/bank-accounts/${ba.id}`,
                                                            { preserveScroll: true }
                                                        )
                                                    }
                                                    className="text-slate-400 hover:text-rose-600"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                </button>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 4: CONTACTS, ADDRESSES & FAMILIES */}
            {tab === 'personal' && (
                <div className="grid gap-6 lg:grid-cols-3">
                    {/* Contacts */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 text-sm font-semibold text-slate-900">
                            Kontak & Darurat ({employee.contacts.length})
                        </h3>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    contactForm.post(
                                        `/employees/${employee.public_id}/contacts`,
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                contactForm.reset('contact_value', 'contact_name'),
                                        }
                                    );
                                }}
                                className="mb-4 space-y-2"
                            >
                                <select
                                    value={contactForm.data.contact_type_id}
                                    onChange={(e) =>
                                        contactForm.setData('contact_type_id', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    {(options.lookups.contact_type ?? []).map((ct) => (
                                        <option key={ct.id} value={ct.id}>
                                            {ct.label_id}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="Nomor HP / Email"
                                    value={contactForm.data.contact_value}
                                    onChange={(e) =>
                                        contactForm.setData('contact_value', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <label className="flex items-center gap-1.5 text-xs text-slate-600">
                                    <input
                                        type="checkbox"
                                        checked={contactForm.data.is_emergency_contact}
                                        onChange={(e) =>
                                            contactForm.setData(
                                                'is_emergency_contact',
                                                e.target.checked
                                            )
                                        }
                                    />
                                    Kontak Darurat
                                </label>
                                <button
                                    type="submit"
                                    className="w-full rounded-lg bg-slate-900 py-1.5 text-xs font-semibold text-white"
                                >
                                    Tambah Kontak
                                </button>
                            </form>
                        )}
                        <div className="space-y-2 text-xs">
                            {employee.contacts.map((c) => (
                                <div
                                    key={c.id}
                                    className="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 p-2.5"
                                >
                                    <div>
                                        <p className="font-medium text-slate-900">
                                            {c.contact_value}
                                        </p>
                                        <p className="text-[11px] text-slate-500">
                                            {c.contact_type_label}{' '}
                                            {c.is_emergency_contact ? '· Darurat' : ''}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.delete(`/employees/contacts/${c.id}`, {
                                                    preserveScroll: true,
                                                })
                                            }
                                            className="text-slate-400 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>

                    {/* Addresses */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 text-sm font-semibold text-slate-900">
                            Alamat ({employee.addresses.length})
                        </h3>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    addressForm.post(
                                        `/employees/${employee.public_id}/addresses`,
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                addressForm.reset('address_line', 'postal_code'),
                                        }
                                    );
                                }}
                                className="mb-4 space-y-2"
                            >
                                <select
                                    value={addressForm.data.address_type}
                                    onChange={(e) =>
                                        addressForm.setData('address_type', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    <option value="ktp">Alamat KTP</option>
                                    <option value="domicile">Domisili</option>
                                    <option value="other">Lainnya</option>
                                </select>
                                <textarea
                                    required
                                    rows={2}
                                    placeholder="Alamat lengkap..."
                                    value={addressForm.data.address_line}
                                    onChange={(e) =>
                                        addressForm.setData('address_line', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <select
                                    value={addressForm.data.province_id}
                                    onChange={(e) => {
                                        addressForm.setData('province_id', e.target.value);
                                        addressForm.setData('city_id', '');
                                    }}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    <option value="">Provinsi</option>
                                    {options.provinces.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                                <select
                                    value={addressForm.data.city_id}
                                    onChange={(e) => addressForm.setData('city_id', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    <option value="">Kota / Kabupaten</option>
                                    {addrCities.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="submit"
                                    className="w-full rounded-lg bg-slate-900 py-1.5 text-xs font-semibold text-white"
                                >
                                    Tambah Alamat
                                </button>
                            </form>
                        )}
                        <div className="space-y-2 text-xs">
                            {employee.addresses.map((a) => (
                                <div
                                    key={a.id}
                                    className="flex items-start justify-between rounded-lg border border-slate-100 bg-slate-50 p-2.5"
                                >
                                    <div>
                                        <span className="font-semibold uppercase text-slate-700">
                                            {a.address_type}
                                        </span>
                                        <p className="mt-0.5 text-slate-800">{a.address_line}</p>
                                        <p className="text-[11px] text-slate-500">
                                            {[a.city_name, a.province_name]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.delete(`/employees/addresses/${a.id}`, {
                                                    preserveScroll: true,
                                                })
                                            }
                                            className="text-slate-400 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>

                    {/* Families */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 text-sm font-semibold text-slate-900">
                            Keluarga & Tanggungan ({employee.families.length})
                        </h3>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    familyForm.post(
                                        `/employees/${employee.public_id}/families`,
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                familyForm.reset('full_name', 'nik', 'phone'),
                                        }
                                    );
                                }}
                                className="mb-4 space-y-2"
                            >
                                <select
                                    value={familyForm.data.relationship_id}
                                    onChange={(e) =>
                                        familyForm.setData('relationship_id', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    {(options.lookups.family_relationship ?? []).map((fr) => (
                                        <option key={fr.id} value={fr.id}>
                                            {fr.label_id}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Anggota Keluarga"
                                    value={familyForm.data.full_name}
                                    onChange={(e) =>
                                        familyForm.setData('full_name', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <input
                                    type="text"
                                    placeholder="NIK (opsional, terenkripsi)"
                                    value={familyForm.data.nik}
                                    onChange={(e) => familyForm.setData('nik', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                                />
                                <div className="flex flex-wrap gap-3 text-[11px] text-slate-600">
                                    <label className="flex items-center gap-1">
                                        <input
                                            type="checkbox"
                                            checked={familyForm.data.is_bpjs_covered}
                                            onChange={(e) =>
                                                familyForm.setData(
                                                    'is_bpjs_covered',
                                                    e.target.checked
                                                )
                                            }
                                        />
                                        BPJS
                                    </label>
                                    <label className="flex items-center gap-1">
                                        <input
                                            type="checkbox"
                                            checked={familyForm.data.is_ptkp_dependent}
                                            onChange={(e) =>
                                                familyForm.setData(
                                                    'is_ptkp_dependent',
                                                    e.target.checked
                                                )
                                            }
                                        />
                                        PTKP
                                    </label>
                                </div>
                                <button
                                    type="submit"
                                    className="w-full rounded-lg bg-slate-900 py-1.5 text-xs font-semibold text-white"
                                >
                                    Tambah Keluarga
                                </button>
                            </form>
                        )}
                        <div className="space-y-2 text-xs">
                            {employee.families.map((f) => (
                                <div
                                    key={f.id}
                                    className="flex items-start justify-between rounded-lg border border-slate-100 bg-slate-50 p-2.5"
                                >
                                    <div>
                                        <p className="font-medium text-slate-900">{f.full_name}</p>
                                        <p className="text-[11px] text-slate-500">
                                            {f.relationship_label}
                                            {f.is_bpjs_covered ? ' · BPJS' : ''}
                                            {f.is_ptkp_dependent ? ' · PTKP' : ''}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.delete(`/employees/families/${f.id}`, {
                                                    preserveScroll: true,
                                                })
                                            }
                                            className="text-slate-400 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 5: PRIVATE DOCUMENTS */}
            {tab === 'documents' && (
                <div className="space-y-5">
                    {canManage && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                docForm.post(`/employees/${employee.public_id}/documents`, {
                                    forceFormData: true,
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        docForm.reset(
                                            'document_number',
                                            'issued_at',
                                            'expires_at',
                                            'file'
                                        ),
                                });
                            }}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h3 className="mb-3 flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                <Upload className="h-4 w-4" /> Unggah Dokumen ke Penyimpanan Privat
                                (SHA-256 + Retensi UU PDP)
                            </h3>
                            <div className="grid gap-3 sm:grid-cols-5">
                                <select
                                    value={docForm.data.document_type_id}
                                    onChange={(e) =>
                                        docForm.setData('document_type_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    {options.documentTypes.map((dt) => (
                                        <option key={dt.id} value={dt.id}>
                                            {dt.label_id}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    placeholder="Nomor Dokumen"
                                    value={docForm.data.document_number}
                                    onChange={(e) =>
                                        docForm.setData('document_number', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="date"
                                    value={docForm.data.expires_at}
                                    onChange={(e) => docForm.setData('expires_at', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="file"
                                    required
                                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                                    onChange={(e) =>
                                        docForm.setData('file', e.target.files?.[0] ?? null)
                                    }
                                    className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                                />
                                <button
                                    type="submit"
                                    disabled={docForm.processing}
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Unggah Privat
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 text-sm font-semibold text-slate-900">
                            Arsip Dokumen Pribadi ({employee.documents.length})
                        </h3>
                        <div className="space-y-2.5">
                            {employee.documents.map((d) => (
                                <div
                                    key={d.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3.5 text-xs"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {d.document_type_label}{' '}
                                            {d.document_number ? `· ${d.document_number}` : ''}
                                        </p>
                                        <p className="text-[11px] text-slate-500">
                                            {d.file_name}
                                            {d.expires_at ? ` · Berlaku s/d ${d.expires_at}` : ''}
                                            {d.verified_at
                                                ? ` · Terverifikasi oleh ${d.verified_by_email}`
                                                : ' · Belum diverifikasi'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {d.file_download_url && (
                                            <a
                                                href={d.file_download_url}
                                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-50"
                                            >
                                                <Download className="h-3.5 w-3.5" /> Unduh
                                            </a>
                                        )}
                                        {canManage && !d.verified_at && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.patch(
                                                        `/employees/documents/${d.id}/verify`,
                                                        {},
                                                        { preserveScroll: true }
                                                    )
                                                }
                                                className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 font-medium text-white hover:bg-emerald-700"
                                            >
                                                <CheckCircle2 className="h-3.5 w-3.5" /> Verifikasi
                                            </button>
                                        )}
                                        {canManage && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.delete(`/employees/documents/${d.id}`, {
                                                        preserveScroll: true,
                                                    })
                                                }
                                                className="text-slate-400 hover:text-rose-600"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 6: EDUCATION, WORK EXPERIENCE & CERTIFICATIONS */}
            {tab === 'career' && (
                <div className="grid gap-6 lg:grid-cols-3">
                    {/* Education */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 text-sm font-semibold text-slate-900">
                            Pendidikan ({employee.education_history.length})
                        </h3>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    eduForm.post(`/employees/${employee.public_id}/education`, {
                                        preserveScroll: true,
                                        onSuccess: () => eduForm.reset('institution_name', 'major'),
                                    });
                                }}
                                className="mb-4 space-y-2"
                            >
                                <select
                                    value={eduForm.data.education_level_id}
                                    onChange={(e) =>
                                        eduForm.setData('education_level_id', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    {(options.lookups.education_level ?? []).map((el) => (
                                        <option key={el.id} value={el.id}>
                                            {el.label_id}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Institusi / Universitas"
                                    value={eduForm.data.institution_name}
                                    onChange={(e) =>
                                        eduForm.setData('institution_name', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <input
                                    type="text"
                                    placeholder="Jurusan"
                                    value={eduForm.data.major}
                                    onChange={(e) => eduForm.setData('major', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <button
                                    type="submit"
                                    className="w-full rounded-lg bg-slate-900 py-1.5 text-xs font-semibold text-white"
                                >
                                    Tambah Pendidikan
                                </button>
                            </form>
                        )}
                        <div className="space-y-2 text-xs">
                            {employee.education_history.map((e) => (
                                <div
                                    key={e.id}
                                    className="flex items-start justify-between rounded-lg border border-slate-100 bg-slate-50 p-2.5"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {e.level_label} — {e.institution_name}
                                        </p>
                                        <p className="text-[11px] text-slate-500">
                                            {e.major ?? '—'}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.delete(`/employees/education/${e.id}`, {
                                                    preserveScroll: true,
                                                })
                                            }
                                            className="text-slate-400 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>

                    {/* Work Experience */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 text-sm font-semibold text-slate-900">
                            Pengalaman Kerja ({employee.work_experiences.length})
                        </h3>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    expForm.post(
                                        `/employees/${employee.public_id}/work-experiences`,
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => expForm.reset(),
                                        }
                                    );
                                }}
                                className="mb-4 space-y-2"
                            >
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Perusahaan Sebelumnya"
                                    value={expForm.data.company_name}
                                    onChange={(e) =>
                                        expForm.setData('company_name', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Jabatan"
                                    value={expForm.data.position_title}
                                    onChange={(e) =>
                                        expForm.setData('position_title', e.target.value)
                                    }
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <input
                                        type="date"
                                        required
                                        value={expForm.data.start_date}
                                        onChange={(e) =>
                                            expForm.setData('start_date', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                    />
                                    <input
                                        type="date"
                                        value={expForm.data.end_date}
                                        onChange={(e) =>
                                            expForm.setData('end_date', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    className="w-full rounded-lg bg-slate-900 py-1.5 text-xs font-semibold text-white"
                                >
                                    Tambah Pengalaman
                                </button>
                            </form>
                        )}
                        <div className="space-y-2 text-xs">
                            {employee.work_experiences.map((w) => (
                                <div
                                    key={w.id}
                                    className="flex items-start justify-between rounded-lg border border-slate-100 bg-slate-50 p-2.5"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {w.position_title}
                                        </p>
                                        <p className="text-[11px] text-slate-600">
                                            {w.company_name} ({w.start_date} →{' '}
                                            {w.end_date ?? 'Sekarang'})
                                        </p>
                                    </div>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.delete(
                                                    `/employees/work-experiences/${w.id}`,
                                                    { preserveScroll: true }
                                                )
                                            }
                                            className="text-slate-400 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>

                    {/* Certifications */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                            <Award className="h-4 w-4" /> Sertifikasi & Lisensi (
                            {employee.certifications.length})
                        </h3>
                        {canManage && (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    certForm.post(
                                        `/employees/${employee.public_id}/certifications`,
                                        {
                                            forceFormData: true,
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                certForm.reset(
                                                    'name',
                                                    'issuer',
                                                    'credential_number',
                                                    'expires_at',
                                                    'file'
                                                ),
                                        }
                                    );
                                }}
                                className="mb-4 space-y-2"
                            >
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Sertifikasi (AK3, SIM, STR)"
                                    value={certForm.data.name}
                                    onChange={(e) => certForm.setData('name', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Penerbit (Kemnaker, BNSP, dll.)"
                                    value={certForm.data.issuer}
                                    onChange={(e) => certForm.setData('issuer', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <input
                                        type="date"
                                        required
                                        value={certForm.data.issued_at}
                                        onChange={(e) =>
                                            certForm.setData('issued_at', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                    />
                                    <input
                                        type="date"
                                        value={certForm.data.expires_at}
                                        onChange={(e) =>
                                            certForm.setData('expires_at', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    className="w-full rounded-lg bg-slate-900 py-1.5 text-xs font-semibold text-white"
                                >
                                    Tambah Sertifikasi
                                </button>
                            </form>
                        )}
                        <div className="space-y-2 text-xs">
                            {employee.certifications.map((cert) => (
                                <div
                                    key={cert.id}
                                    className="flex items-start justify-between rounded-lg border border-slate-100 bg-slate-50 p-2.5"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-900">{cert.name}</p>
                                        <p className="text-[11px] text-slate-500">
                                            {cert.issuer}
                                            {cert.expires_at
                                                ? ` · Exp: ${cert.expires_at}`
                                                : ' · Permanen'}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.delete(
                                                    `/employees/certifications/${cert.id}`,
                                                    { preserveScroll: true }
                                                )
                                            }
                                            className="text-slate-400 hover:text-rose-600"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
