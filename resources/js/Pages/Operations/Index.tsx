import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Award,
    BookOpen,
    CheckCircle2,
    ClipboardCheck,
    Download,
    Laptop,
    ShieldAlert,
    UserMinus,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { getTabFromUrl } from '@/lib/urlTab';

interface CompanyOption {
    id: number;
    code: string;
    name: string;
}

interface BranchOption {
    id: number;
    company_id: number;
    code: string;
    name: string;
}

interface AssetCategoryOption {
    id: number;
    code: string;
    label_id: string;
    requires_serial_number: boolean;
}

interface TerminationTypeOption {
    id: number;
    code: string;
    label_id: string;
    is_voluntary: boolean;
    severance_rule_code: string | null;
}

interface RoleOption {
    id: number;
    code: string;
    name: string;
}

interface EmploymentPeriodOption {
    id: number;
    public_id: string;
    company_id: number;
    employee_number: string;
    employee_name: string;
    company_code: string;
    hire_date: string | null;
    termination_date: string | null;
}

interface PrivateFileRef {
    public_id: string;
    original_name: string;
}

interface AssetItem {
    id: number;
    company_id: number;
    company_code: string | null;
    branch_name: string | null;
    category_id: number;
    category_label: string | null;
    asset_tag: string;
    name: string;
    serial_number: string | null;
    purchase_date: string | null;
    purchase_price: number | null;
    asset_status: string;
    notes: string | null;
    active_assignment: {
        id: number;
        employment_period_id: number;
        employee_name: string | null;
        employee_number: string | null;
        assigned_at: string | null;
        condition_on_assign: string;
        handover_file: PrivateFileRef | null;
    } | null;
}

interface AssignmentHistoryItem {
    id: number;
    asset_tag: string | null;
    asset_name: string | null;
    employee_name: string | null;
    employee_number: string | null;
    assigned_at: string | null;
    returned_at: string | null;
    condition_on_assign: string;
    condition_on_return: string | null;
    handover_file: PrivateFileRef | null;
    return_file: PrivateFileRef | null;
}

interface ChecklistTemplateItem {
    id: number;
    company_id: number;
    company_code: string | null;
    stage: string;
    title: string;
    description: string | null;
    pic_role_name: string | null;
    is_blocking: boolean;
    sort_order: number;
    is_active: boolean;
}

interface EmployeeChecklistItem {
    id: number;
    employment_period_id: number;
    termination_id: number | null;
    employee_name: string | null;
    employee_number: string | null;
    stage: string;
    title: string;
    is_blocking: boolean;
    status: string;
    due_date: string | null;
    completed_by_email: string | null;
    completed_at: string | null;
    notes: string | null;
}

interface SettlementItemRow {
    id: number;
    item_category: string;
    description: string;
    direction: 'credit' | 'debit';
    amount: number;
}

interface TerminationItem {
    id: number;
    employment_period_id: number;
    employee_name: string | null;
    employee_number: string | null;
    hire_date: string | null;
    termination_type_label: string | null;
    severance_rule_code: string | null;
    notice_date: string | null;
    effective_termination_date: string | null;
    reason: string;
    is_eligible_for_rehire: boolean;
    clearance_status: string;
    exit_interview_notes: string | null;
    decree_file: PrivateFileRef | null;
    clearance_eval: {
        blocking_checklists_pending: number;
        unreturned_assets: number;
        can_complete_clearance: boolean;
    };
    final_settlement: {
        id: number;
        tenure_years_snapshot: number;
        total_entitlements: number;
        total_deductions: number;
        pph21_final_severance: number;
        net_settlement_amount: number;
        status: string;
        approved_at: string | null;
        paid_at: string | null;
        items: SettlementItemRow[];
    } | null;
}

interface TrainingItem {
    id: number;
    company_id: number;
    company_code: string | null;
    code: string;
    title: string;
    provider: string | null;
    training_type: string;
    start_date: string | null;
    end_date: string | null;
    cost_per_participant: number;
    has_bond: boolean;
    enrollments_count: number;
}

interface EnrollmentItem {
    id: number;
    training_code: string | null;
    training_title: string | null;
    employee_name: string | null;
    employee_number: string | null;
    status: string;
    score: number | null;
    completed_at: string | null;
    certification: {
        id: number;
        name: string;
        credential_number: string | null;
    } | null;
    bond: {
        id: number;
        bond_start_date: string | null;
        bond_end_date: string | null;
        total_penalty_amount: number;
        is_prorated: boolean;
        status: string;
        agreement_file: PrivateFileRef | null;
    } | null;
}

interface OperationsPageProps {
    activeTab: 'assets' | 'checklists' | 'offboarding' | 'training';
    companies: CompanyOption[];
    branches: BranchOption[];
    assetCategories: AssetCategoryOption[];
    terminationTypes: TerminationTypeOption[];
    roles: RoleOption[];
    employmentPeriods: EmploymentPeriodOption[];
    assets: AssetItem[];
    recentAssignments: AssignmentHistoryItem[];
    checklistTemplates: ChecklistTemplateItem[];
    employeeChecklists: EmployeeChecklistItem[];
    terminations: TerminationItem[];
    trainings: TrainingItem[];
    enrollments: EnrollmentItem[];
    abilities: {
        canManageAssets: boolean;
        canProcessTermination: boolean;
        canManageTraining: boolean;
    };
}

const idr = (val: number | null | undefined) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val ?? 0);

const statusBadge = (status: string): string => {
    switch (status) {
        case 'available':
        case 'completed':
        case 'paid':
        case 'fulfilled':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
        case 'assigned':
        case 'in_progress':
        case 'enrolled':
        case 'approved':
        case 'active':
            return 'bg-sky-50 text-sky-700 ring-sky-600/20';
        case 'pending':
        case 'draft':
        case 'maintenance':
        case 'waived':
            return 'bg-amber-50 text-amber-700 ring-amber-600/20';
        default:
            return 'bg-rose-50 text-rose-700 ring-rose-600/20';
    }
};

export default function OperationsIndex({
    activeTab,
    companies,
    branches,
    assetCategories,
    terminationTypes,
    roles,
    employmentPeriods,
    assets,
    recentAssignments,
    checklistTemplates,
    employeeChecklists,
    terminations,
    trainings,
    enrollments,
    abilities,
}: OperationsPageProps) {
    const page = usePage();
    const tab = getTabFromUrl<OperationsPageProps['activeTab']>(
        page.url,
        ['assets', 'checklists', 'offboarding', 'training'],
        activeTab
    );
    const defaultCompanyId = companies[0]?.id ? String(companies[0].id) : '';
    const defaultPeriodId = employmentPeriods[0]?.id ? String(employmentPeriods[0].id) : '';
    const today = new Date().toISOString().slice(0, 10);

    // Asset creation form
    const assetForm = useForm({
        company_id: defaultCompanyId,
        branch_id: '',
        asset_category_id: assetCategories[0]?.id ? String(assetCategories[0].id) : '',
        asset_tag: '',
        name: '',
        serial_number: '',
        purchase_date: today,
        purchase_price: '',
        notes: '',
    });

    // Asset assignment form (active modal/inline asset)
    const [assignAssetId, setAssignAssetId] = useState<number | null>(null);
    const assignForm = useForm<{
        employment_period_id: string;
        assigned_at: string;
        condition_on_assign: string;
        handover_file: File | null;
        notes: string;
    }>({
        employment_period_id: defaultPeriodId,
        assigned_at: today,
        condition_on_assign: 'Baik & Lengkap',
        handover_file: null,
        notes: '',
    });

    // Return asset form
    const [returnAssignmentId, setReturnAssignmentId] = useState<number | null>(null);
    const returnForm = useForm<{
        returned_at: string;
        condition_on_return: string;
        next_asset_status: string;
        return_file: File | null;
        notes: string;
    }>({
        returned_at: today,
        condition_on_return: 'Baik & Berfungsi Normal',
        next_asset_status: 'available',
        return_file: null,
        notes: '',
    });

    // Checklist template form
    const tplForm = useForm({
        company_id: defaultCompanyId,
        stage: 'offboarding',
        title: '',
        description: '',
        pic_role_id: roles[0]?.id ? String(roles[0].id) : '',
        is_blocking: true,
        sort_order: '10',
    });

    // Instantiate employee checklist form
    const instChkForm = useForm({
        employment_period_id: defaultPeriodId,
        stage: 'onboarding',
        due_date: today,
    });

    // Termination form
    const termForm = useForm<{
        employment_period_id: string;
        termination_type_id: string;
        notice_date: string;
        effective_termination_date: string;
        reason: string;
        is_eligible_for_rehire: boolean;
        exit_interview_notes: string;
        decree_file: File | null;
    }>({
        employment_period_id: defaultPeriodId,
        termination_type_id: terminationTypes[0]?.id ? String(terminationTypes[0].id) : '',
        notice_date: today,
        effective_termination_date: today,
        reason: '',
        is_eligible_for_rehire: true,
        exit_interview_notes: '',
        decree_file: null,
    });

    // Training creation form
    const trainingForm = useForm({
        company_id: defaultCompanyId,
        code: '',
        title: '',
        provider: '',
        training_type: 'external',
        start_date: today,
        end_date: today,
        cost_per_participant: '0',
        has_bond: false,
    });

    // Enrollment form
    const [enrollTrainingId, setEnrollTrainingId] = useState<number | null>(null);
    const enrollForm = useForm<{
        employment_period_id: string;
        create_bond: boolean;
        bond_duration_months: string;
        total_penalty_amount: string;
        is_prorated: boolean;
        agreement_file: File | null;
    }>({
        employment_period_id: defaultPeriodId,
        create_bond: false,
        bond_duration_months: '12',
        total_penalty_amount: '',
        is_prorated: true,
        agreement_file: null,
    });

    // Complete enrollment modal/inline
    const [resultEnrollId, setResultEnrollId] = useState<number | null>(null);
    const resultForm = useForm<{
        status: string;
        score: string;
        completed_at: string;
        issue_certification: boolean;
        cert_name: string;
        cert_issuer: string;
        cert_credential_number: string;
        cert_expires_at: string;
    }>({
        status: 'completed',
        score: '90',
        completed_at: today,
        issue_certification: true,
        cert_name: '',
        cert_issuer: '',
        cert_credential_number: '',
        cert_expires_at: '',
    });

    const handleCreateAsset = (e: FormEvent) => {
        e.preventDefault();
        assetForm.post('/operations/assets', {
            preserveScroll: true,
            onSuccess: () => assetForm.reset('asset_tag', 'name', 'serial_number', 'purchase_price', 'notes'),
        });
    };

    const handleAssignAsset = (e: FormEvent) => {
        e.preventDefault();
        if (!assignAssetId) return;
        assignForm.post(`/operations/assets/${assignAssetId}/assign`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setAssignAssetId(null);
                assignForm.reset('handover_file', 'notes');
            },
        });
    };

    const handleReturnAsset = (e: FormEvent) => {
        e.preventDefault();
        if (!returnAssignmentId) return;
        returnForm.post(`/operations/asset-assignments/${returnAssignmentId}/return`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setReturnAssignmentId(null);
                returnForm.reset('return_file', 'notes');
            },
        });
    };

    const handleCreateTemplate = (e: FormEvent) => {
        e.preventDefault();
        tplForm.post('/operations/checklist-templates', {
            preserveScroll: true,
            onSuccess: () => tplForm.reset('title', 'description'),
        });
    };

    const handleInstantiateChecklist = (e: FormEvent) => {
        e.preventDefault();
        instChkForm.post('/operations/employee-checklists/instantiate', { preserveScroll: true });
    };

    const handleCreateTermination = (e: FormEvent) => {
        e.preventDefault();
        termForm.post('/operations/terminations', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => termForm.reset('reason', 'exit_interview_notes', 'decree_file'),
        });
    };

    const handleCreateTraining = (e: FormEvent) => {
        e.preventDefault();
        trainingForm.post('/operations/trainings', {
            preserveScroll: true,
            onSuccess: () => trainingForm.reset('code', 'title', 'provider', 'cost_per_participant'),
        });
    };

    const handleEnroll = (e: FormEvent) => {
        e.preventDefault();
        if (!enrollTrainingId) return;
        enrollForm.post(`/operations/trainings/${enrollTrainingId}/enroll`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setEnrollTrainingId(null);
                enrollForm.reset('agreement_file', 'total_penalty_amount');
            },
        });
    };

    const handleResultSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (!resultEnrollId) return;
        resultForm.post(`/operations/training-enrollments/${resultEnrollId}/result`, {
            preserveScroll: true,
            onSuccess: () => {
                setResultEnrollId(null);
                resultForm.reset('cert_name', 'cert_issuer', 'cert_credential_number', 'cert_expires_at');
            },
        });
    };

    const tabLabels: Record<OperationsPageProps['activeTab'], string> = {
        assets: 'Aset & BAST',
        checklists: 'Checklist Lifecycle',
        offboarding: 'Offboarding & Final Settlement',
        training: 'Training & Ikatan Dinas',
    };

    return (
        <AppLayout title="Operasional HR" subtitle={tabLabels[tab]}>
            <Head title={`Operasional HR - ${tabLabels[tab]}`} />

            {/* TAB 1: ASSETS & BAST */}
            {tab === 'assets' && (
                <div className="space-y-6">
                    {abilities.canManageAssets && (
                        <form
                            onSubmit={handleCreateAsset}
                            className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="text-sm font-semibold text-slate-900">
                                Daftarkan Aset Perusahaan Baru
                            </h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Perusahaan</label>
                                    <select
                                        value={assetForm.data.company_id}
                                        onChange={(e) => assetForm.setData('company_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {companies.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.code} — {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Cabang (Opsional)</label>
                                    <select
                                        value={assetForm.data.branch_id}
                                        onChange={(e) => assetForm.setData('branch_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="">Semua / Pusat</option>
                                        {branches
                                            .filter((b) => String(b.company_id) === assetForm.data.company_id)
                                            .map((b) => (
                                                <option key={b.id} value={b.id}>
                                                    {b.code} — {b.name}
                                                </option>
                                            ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Kategori Aset</label>
                                    <select
                                        value={assetForm.data.asset_category_id}
                                        onChange={(e) => assetForm.setData('asset_category_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {assetCategories.map((cat) => (
                                            <option key={cat.id} value={cat.id}>
                                                {cat.label_id} {cat.requires_serial_number ? '(Wajib SN)' : ''}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Asset Tag</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="NHS-LTP-003"
                                        value={assetForm.data.asset_tag}
                                        onChange={(e) => assetForm.setData('asset_tag', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    {assetForm.errors.asset_tag && (
                                        <p className="mt-1 text-xs text-rose-600">{assetForm.errors.asset_tag}</p>
                                    )}
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-600">Nama Perangkat / Aset</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="MacBook Air 15 M3"
                                        value={assetForm.data.name}
                                        onChange={(e) => assetForm.setData('name', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Nomor Seri (Serial Number)</label>
                                    <input
                                        type="text"
                                        placeholder="C02XXXXX"
                                        value={assetForm.data.serial_number}
                                        onChange={(e) => assetForm.setData('serial_number', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    {assetForm.errors.serial_number && (
                                        <p className="mt-1 text-xs text-rose-600">{assetForm.errors.serial_number}</p>
                                    )}
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Harga Perolehan (IDR)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        value={assetForm.data.purchase_price}
                                        onChange={(e) => assetForm.setData('purchase_price', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>
                            <div className="mt-4 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={assetForm.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                                >
                                    Simpan Aset
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Inline Assign Form */}
                    {assignAssetId && (
                        <form
                            onSubmit={handleAssignAsset}
                            className="rounded-xl border border-sky-200 bg-sky-50/60 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-sky-900">
                                    Serah Terima Aset (BAST) — Asset #{assignAssetId}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setAssignAssetId(null)}
                                    className="text-xs text-slate-500 hover:text-slate-800"
                                >
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-700">Karyawan Penerima</label>
                                    <select
                                        value={assignForm.data.employment_period_id}
                                        onChange={(e) => assignForm.setData('employment_period_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        {employmentPeriods.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.employee_number} — {p.employee_name} ({p.company_code})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Tanggal Serah Terima</label>
                                    <input
                                        type="date"
                                        required
                                        value={assignForm.data.assigned_at}
                                        onChange={(e) => assignForm.setData('assigned_at', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Kondisi Awal</label>
                                    <input
                                        type="text"
                                        required
                                        value={assignForm.data.condition_on_assign}
                                        onChange={(e) => assignForm.setData('condition_on_assign', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-700">Berkas BAST (PDF/Foto Privat)</label>
                                    <input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        onChange={(e) => assignForm.setData('handover_file', e.target.files?.[0] ?? null)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                    />
                                </div>
                                <div className="sm:col-span-2 flex items-end justify-end">
                                    <button
                                        type="submit"
                                        disabled={assignForm.processing}
                                        className="rounded-lg bg-sky-700 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-800"
                                    >
                                        Konfirmasi Serah Terima
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    {/* Inline Return Form */}
                    {returnAssignmentId && (
                        <form
                            onSubmit={handleReturnAsset}
                            className="rounded-xl border border-amber-200 bg-amber-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-amber-900">
                                    Pengembalian Aset — Assignment #{returnAssignmentId}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setReturnAssignmentId(null)}
                                    className="text-xs text-slate-500 hover:text-slate-800"
                                >
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Tanggal Kembali</label>
                                    <input
                                        type="date"
                                        required
                                        value={returnForm.data.returned_at}
                                        onChange={(e) => returnForm.setData('returned_at', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Kondisi Saat Kembali</label>
                                    <input
                                        type="text"
                                        required
                                        value={returnForm.data.condition_on_return}
                                        onChange={(e) => returnForm.setData('condition_on_return', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Status Aset Berikutnya</label>
                                    <select
                                        value={returnForm.data.next_asset_status}
                                        onChange={(e) => returnForm.setData('next_asset_status', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        <option value="available">Tersedia (Available)</option>
                                        <option value="maintenance">Perbaikan (Maintenance)</option>
                                        <option value="retired">Pensiun (Retired)</option>
                                        <option value="lost">Hilang (Lost)</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">BAST Pengembalian (Opsional)</label>
                                    <input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        onChange={(e) => returnForm.setData('return_file', e.target.files?.[0] ?? null)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                    />
                                </div>
                            </div>
                            <div className="mt-3 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={returnForm.processing}
                                    className="rounded-lg bg-amber-700 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-800"
                                >
                                    Catat Pengembalian Aset
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Asset Inventory Table */}
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Inventaris Aset Perusahaan ({assets.length})
                            </h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <thead className="bg-slate-50 text-left text-xs font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-4 py-3">Tag / Kategori</th>
                                        <th className="px-4 py-3">Nama & Serial Number</th>
                                        <th className="px-4 py-3">Nilai Perolehan</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">Pemegang Aktif</th>
                                        {abilities.canManageAssets && <th className="px-4 py-3 text-right">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {assets.map((asset) => (
                                        <tr key={asset.id}>
                                            <td className="px-4 py-3">
                                                <p className="font-mono text-xs font-semibold text-slate-900">
                                                    {asset.asset_tag}
                                                </p>
                                                <p className="text-xs text-slate-500">{asset.category_label}</p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium text-slate-900">{asset.name}</p>
                                                <p className="text-xs text-slate-500">
                                                    SN: {asset.serial_number ?? '—'} • {asset.branch_name ?? asset.company_code}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-700">
                                                {asset.purchase_price !== null ? idr(asset.purchase_price) : '—'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <span
                                                    className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusBadge(
                                                        asset.asset_status
                                                    )}`}
                                                >
                                                    {asset.asset_status}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                {asset.active_assignment ? (
                                                    <div>
                                                        <p className="font-medium text-slate-900">
                                                            {asset.active_assignment.employee_name} (
                                                            {asset.active_assignment.employee_number})
                                                        </p>
                                                        <p className="text-slate-500">
                                                            Sejak {asset.active_assignment.assigned_at}
                                                        </p>
                                                        {asset.active_assignment.handover_file && (
                                                            <a
                                                                href={`/files/${asset.active_assignment.handover_file.public_id}/download`}
                                                                className="mt-0.5 inline-flex items-center gap-1 text-sky-700 hover:underline"
                                                            >
                                                                <Download className="h-3 w-3" /> BAST
                                                            </a>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="text-slate-400">Di gudang / tersedia</span>
                                                )}
                                            </td>
                                            {abilities.canManageAssets && (
                                                <td className="px-4 py-3 text-right">
                                                    {asset.asset_status === 'available' && !asset.active_assignment && (
                                                        <button
                                                            type="button"
                                                            onClick={() => setAssignAssetId(asset.id)}
                                                            className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800"
                                                        >
                                                            Serahkan (BAST)
                                                        </button>
                                                    )}
                                                    {asset.active_assignment && (
                                                        <button
                                                            type="button"
                                                            onClick={() => setReturnAssignmentId(asset.active_assignment!.id)}
                                                            className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800 hover:bg-amber-100"
                                                        >
                                                            Terima Kembali
                                                        </button>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {/* Recent Assignment Log */}
                    {recentAssignments.length > 0 && (
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                            <div className="border-b border-slate-200 px-5 py-3">
                                <h3 className="text-sm font-semibold text-slate-900">Riwayat Serah Terima & Pengembalian</h3>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                        <tr>
                                            <th className="px-4 py-2.5">Aset</th>
                                            <th className="px-4 py-2.5">Karyawan</th>
                                            <th className="px-4 py-2.5">Tanggal Pinjam</th>
                                            <th className="px-4 py-2.5">Tanggal Kembali</th>
                                            <th className="px-4 py-2.5">Kondisi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {recentAssignments.map((aa) => (
                                            <tr key={aa.id}>
                                                <td className="px-4 py-2.5 font-medium text-slate-900">
                                                    {aa.asset_tag} — {aa.asset_name}
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    {aa.employee_name} ({aa.employee_number})
                                                </td>
                                                <td className="px-4 py-2.5">{aa.assigned_at}</td>
                                                <td className="px-4 py-2.5">{aa.returned_at ?? 'Masih dipinjam'}</td>
                                                <td className="px-4 py-2.5">
                                                    Awal: {aa.condition_on_assign}
                                                    {aa.condition_on_return ? ` • Kembali: ${aa.condition_on_return}` : ''}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </div>
            )}

            {/* TAB 2: LIFECYCLE CHECKLISTS */}
            {tab === 'checklists' && (
                <div className="space-y-6">
                    {abilities.canProcessTermination && (
                        <div className="grid gap-5 lg:grid-cols-2">
                            <form
                                onSubmit={handleCreateTemplate}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h3 className="text-sm font-semibold text-slate-900">
                                    Tambah Template Checklist Lifecycle
                                </h3>
                                <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">Perusahaan</label>
                                        <select
                                            value={tplForm.data.company_id}
                                            onChange={(e) => tplForm.setData('company_id', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        >
                                            {companies.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.code} — {c.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">Tahap (Stage)</label>
                                        <select
                                            value={tplForm.data.stage}
                                            onChange={(e) => tplForm.setData('stage', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        >
                                            <option value="onboarding">Onboarding</option>
                                            <option value="transfer">Transfer / Mutasi</option>
                                            <option value="offboarding">Offboarding</option>
                                        </select>
                                    </div>
                                    <div className="sm:col-span-2">
                                        <label className="text-xs font-medium text-slate-600">Judul Item Checklist</label>
                                        <input
                                            type="text"
                                            required
                                            placeholder="Contoh: Pencabutan Kartu Akses & Akun VPN"
                                            value={tplForm.data.title}
                                            onChange={(e) => tplForm.setData('title', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">PIC Role</label>
                                        <select
                                            value={tplForm.data.pic_role_id}
                                            onChange={(e) => tplForm.setData('pic_role_id', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        >
                                            <option value="">Tanpa PIC spesifik</option>
                                            {roles.map((r) => (
                                                <option key={r.id} value={r.id}>
                                                    {r.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="flex items-center gap-2 pt-5">
                                        <input
                                            id="tpl_blocking"
                                            type="checkbox"
                                            checked={tplForm.data.is_blocking}
                                            onChange={(e) => tplForm.setData('is_blocking', e.target.checked)}
                                            className="h-4 w-4 rounded border-slate-300"
                                        />
                                        <label htmlFor="tpl_blocking" className="text-xs font-medium text-slate-700">
                                            Wajib selesai sebelum Clearance (Blocking)
                                        </label>
                                    </div>
                                </div>
                                <div className="mt-4 flex justify-end">
                                    <button
                                        type="submit"
                                        disabled={tplForm.processing}
                                        className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                    >
                                        Simpan Template
                                    </button>
                                </div>
                            </form>

                            <form
                                onSubmit={handleInstantiateChecklist}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h3 className="text-sm font-semibold text-slate-900">
                                    Terapkan Checklist ke Karyawan (Onboarding / Transfer)
                                </h3>
                                <div className="mt-3 grid gap-3">
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">Periode Kerja Karyawan</label>
                                        <select
                                            value={instChkForm.data.employment_period_id}
                                            onChange={(e) => instChkForm.setData('employment_period_id', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        >
                                            {employmentPeriods.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.employee_number} — {p.employee_name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <div>
                                            <label className="text-xs font-medium text-slate-600">Tahap</label>
                                            <select
                                                value={instChkForm.data.stage}
                                                onChange={(e) => instChkForm.setData('stage', e.target.value)}
                                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                            >
                                                <option value="onboarding">Onboarding</option>
                                                <option value="transfer">Transfer</option>
                                                <option value="offboarding">Offboarding</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label className="text-xs font-medium text-slate-600">Tenggat (Due Date)</label>
                                            <input
                                                type="date"
                                                value={instChkForm.data.due_date}
                                                onChange={(e) => instChkForm.setData('due_date', e.target.value)}
                                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                            />
                                        </div>
                                    </div>
                                </div>
                                <div className="mt-4 flex justify-end">
                                    <button
                                        type="submit"
                                        disabled={instChkForm.processing}
                                        className="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-800"
                                    >
                                        Generate Checklist
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    {/* Active Employee Checklists */}
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Daftar Tugas Checklist Karyawan ({employeeChecklists.length})
                            </h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <thead className="bg-slate-50 text-left text-xs font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-4 py-3">Karyawan</th>
                                        <th className="px-4 py-3">Tahap</th>
                                        <th className="px-4 py-3">Item Checklist</th>
                                        <th className="px-4 py-3">Status</th>
                                        {abilities.canProcessTermination && <th className="px-4 py-3 text-right">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {employeeChecklists.map((c) => (
                                        <tr key={c.id}>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-medium text-slate-900">{c.employee_name}</p>
                                                <p className="text-slate-500">{c.employee_number}</p>
                                            </td>
                                            <td className="px-4 py-3 text-xs capitalize text-slate-700">{c.stage}</td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium text-slate-900">{c.title}</p>
                                                {c.is_blocking && (
                                                    <span className="inline-flex items-center gap-1 text-[11px] font-medium text-rose-600">
                                                        <ShieldAlert className="h-3 w-3" /> Blocking Clearance
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <span
                                                    className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusBadge(
                                                        c.status
                                                    )}`}
                                                >
                                                    {c.status}
                                                </span>
                                                {c.completed_at && (
                                                    <p className="mt-0.5 text-[11px] text-slate-500">{c.completed_at}</p>
                                                )}
                                            </td>
                                            {abilities.canProcessTermination && (
                                                <td className="px-4 py-3 text-right space-x-1.5">
                                                    {c.status === 'pending' ? (
                                                        <>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    router.patch(
                                                                        `/operations/employee-checklists/${c.id}`,
                                                                        { status: 'completed' },
                                                                        { preserveScroll: true }
                                                                    )
                                                                }
                                                                className="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700"
                                                            >
                                                                Selesai
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    router.patch(
                                                                        `/operations/employee-checklists/${c.id}`,
                                                                        { status: 'not_applicable' },
                                                                        { preserveScroll: true }
                                                                    )
                                                                }
                                                                className="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50"
                                                            >
                                                                N/A
                                                            </button>
                                                        </>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                router.patch(
                                                                    `/operations/employee-checklists/${c.id}`,
                                                                    { status: 'pending' },
                                                                    { preserveScroll: true }
                                                                )
                                                            }
                                                            className="text-xs text-slate-500 hover:underline"
                                                        >
                                                            Buka Ulang
                                                        </button>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {/* Master Templates */}
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Master Template Checklist ({checklistTemplates.length})
                            </h3>
                        </div>
                        <div className="divide-y divide-slate-100 text-xs">
                            {checklistTemplates.map((t) => (
                                <div key={t.id} className="flex items-center justify-between px-5 py-3">
                                    <div>
                                        <span className="mr-2 rounded bg-slate-100 px-2 py-0.5 font-semibold uppercase text-slate-700">
                                            {t.stage}
                                        </span>
                                        <span className="font-medium text-slate-900">{t.title}</span>
                                        {t.pic_role_name && (
                                            <span className="ml-2 text-slate-500">• PIC: {t.pic_role_name}</span>
                                        )}
                                    </div>
                                    {t.is_blocking && (
                                        <span className="rounded-full bg-rose-50 px-2 py-0.5 font-medium text-rose-700">
                                            Blocking
                                        </span>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: OFFBOARDING & PP 35/2021 FINAL SETTLEMENT */}
            {tab === 'offboarding' && (
                <div className="space-y-6">
                    {abilities.canProcessTermination && (
                        <form
                            onSubmit={handleCreateTermination}
                            className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="text-sm font-semibold text-slate-900">
                                Mulai Proses Terminasi & Offboarding Karyawan
                            </h2>
                            <p className="mt-0.5 text-xs text-slate-500">
                                Checklist offboarding perusahaan akan digenerate otomatis saat terminasi dimulai.
                            </p>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-600">Periode Kerja Karyawan</label>
                                    <select
                                        value={termForm.data.employment_period_id}
                                        onChange={(e) => termForm.setData('employment_period_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {employmentPeriods.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.employee_number} — {p.employee_name} (Masuk: {p.hire_date})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Jenis Terminasi (PP 35/2021)</label>
                                    <select
                                        value={termForm.data.termination_type_id}
                                        onChange={(e) => termForm.setData('termination_type_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {terminationTypes.map((tt) => (
                                            <option key={tt.id} value={tt.id}>
                                                {tt.label_id} ({tt.severance_rule_code})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Tanggal Efektif Berhenti</label>
                                    <input
                                        type="date"
                                        required
                                        value={termForm.data.effective_termination_date}
                                        onChange={(e) => termForm.setData('effective_termination_date', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-600">Alasan Terminasi</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Efisiensi organisasi / Pengunduran diri baik-baik / Pensiun"
                                        value={termForm.data.reason}
                                        onChange={(e) => termForm.setData('reason', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">SK PHK / Surat Pengunduran (PDF)</label>
                                    <input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        onChange={(e) => termForm.setData('decree_file', e.target.files?.[0] ?? null)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                    />
                                </div>
                                <div className="flex items-center gap-2 pt-5">
                                    <input
                                        id="rehire_ok"
                                        type="checkbox"
                                        checked={termForm.data.is_eligible_for_rehire}
                                        onChange={(e) => termForm.setData('is_eligible_for_rehire', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300"
                                    />
                                    <label htmlFor="rehire_ok" className="text-xs font-medium text-slate-700">
                                        Eligible untuk Rehire
                                    </label>
                                </div>
                            </div>
                            <div className="mt-4 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={termForm.processing}
                                    className="rounded-lg bg-rose-700 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-800"
                                >
                                    Mulai Offboarding
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Terminations & Final Settlement Cards */}
                    <div className="space-y-4">
                        {terminations.length === 0 && (
                            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
                                Belum ada proses terminasi / offboarding yang tercatat.
                            </div>
                        )}
                        {terminations.map((term) => (
                            <div
                                key={term.id}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <h3 className="text-base font-semibold text-slate-900">
                                                {term.employee_name} ({term.employee_number})
                                            </h3>
                                            <span
                                                className={`rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusBadge(
                                                    term.clearance_status
                                                )}`}
                                            >
                                                Clearance: {term.clearance_status}
                                            </span>
                                        </div>
                                        <p className="mt-1 text-xs text-slate-600">
                                            {term.termination_type_label} ({term.severance_rule_code}) • Efektif:{' '}
                                            <strong>{term.effective_termination_date}</strong> • Masuk: {term.hire_date}
                                        </p>
                                        <p className="mt-1 text-xs text-slate-500">Alasan: {term.reason}</p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {abilities.canProcessTermination && term.clearance_status === 'in_progress' && (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.patch(
                                                            `/operations/terminations/${term.id}/clearance`,
                                                            { clearance_status: 'completed' },
                                                            { preserveScroll: true }
                                                        )
                                                    }
                                                    className="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-800"
                                                >
                                                    Selesaikan Clearance
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.patch(
                                                            `/operations/terminations/${term.id}/clearance`,
                                                            { clearance_status: 'waived' },
                                                            { preserveScroll: true }
                                                        )
                                                    }
                                                    className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800 hover:bg-amber-100"
                                                >
                                                    Waive Clearance
                                                </button>
                                            </>
                                        )}
                                        {abilities.canProcessTermination &&
                                            (!term.final_settlement || term.final_settlement.status === 'draft') && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.post(
                                                            `/operations/terminations/${term.id}/settlement`,
                                                            {},
                                                            { preserveScroll: true }
                                                        )
                                                    }
                                                    className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800"
                                                >
                                                    {term.final_settlement
                                                        ? 'Hitung Ulang Settlement PP 35'
                                                        : 'Hitung Final Settlement PP 35'}
                                                </button>
                                            )}
                                    </div>
                                </div>

                                {/* Blocker indicator */}
                                {term.clearance_status === 'in_progress' && (
                                    <div className="mt-3 flex flex-wrap gap-3 rounded-lg bg-slate-50 px-3.5 py-2 text-xs">
                                        <span
                                            className={
                                                term.clearance_eval.blocking_checklists_pending > 0
                                                    ? 'font-medium text-rose-700'
                                                    : 'text-emerald-700'
                                            }
                                        >
                                            Checklist Blocking Pending: {term.clearance_eval.blocking_checklists_pending}
                                        </span>
                                        <span
                                            className={
                                                term.clearance_eval.unreturned_assets > 0
                                                    ? 'font-medium text-rose-700'
                                                    : 'text-emerald-700'
                                            }
                                        >
                                            Aset Belum Dikembalikan: {term.clearance_eval.unreturned_assets}
                                        </span>
                                    </div>
                                )}

                                {/* Final Settlement Breakdown */}
                                {term.final_settlement && (
                                    <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="text-xs font-semibold text-slate-900">
                                                    Final Settlement (Masa Kerja: {term.final_settlement.tenure_years_snapshot} tahun)
                                                </p>
                                                <span
                                                    className={`mt-1 inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset ${statusBadge(
                                                        term.final_settlement.status
                                                    )}`}
                                                >
                                                    Status: {term.final_settlement.status}
                                                </span>
                                            </div>
                                            {abilities.canProcessTermination && term.final_settlement.status !== 'paid' && (
                                                <div className="flex gap-2">
                                                    {term.final_settlement.status === 'draft' && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                router.post(
                                                                    `/operations/final-settlements/${term.final_settlement!.id}/approve`,
                                                                    { mark_paid: false },
                                                                    { preserveScroll: true }
                                                                )
                                                            }
                                                            className="rounded-lg bg-sky-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-sky-800"
                                                        >
                                                            Setujui Settlement
                                                        </button>
                                                    )}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.post(
                                                                `/operations/final-settlements/${term.final_settlement!.id}/approve`,
                                                                { mark_paid: true },
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                        className="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
                                                    >
                                                        Tandai Dibayar & Nonaktifkan Akun
                                                    </button>
                                                </div>
                                            )}
                                        </div>

                                        <div className="mt-3 divide-y divide-slate-200 text-xs">
                                            {term.final_settlement.items.map((item) => (
                                                <div key={item.id} className="flex items-center justify-between py-1.5">
                                                    <span className="text-slate-700">
                                                        <span className="mr-1.5 rounded bg-white px-1.5 py-0.5 font-mono text-[10px] uppercase text-slate-500 ring-1 ring-slate-200">
                                                            {item.item_category}
                                                        </span>
                                                        {item.description}
                                                    </span>
                                                    <span
                                                        className={
                                                            item.direction === 'credit'
                                                                ? 'font-medium text-emerald-700'
                                                                : 'font-medium text-rose-700'
                                                        }
                                                    >
                                                        {item.direction === 'credit' ? '+' : '-'} {idr(item.amount)}
                                                    </span>
                                                </div>
                                            ))}
                                            <div className="flex items-center justify-between py-1.5 text-slate-600">
                                                <span>PPh 21 Final Pesangon (PP 68/2009)</span>
                                                <span className="font-medium text-rose-700">
                                                    - {idr(term.final_settlement.pph21_final_severance)}
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between pt-2 text-sm font-bold text-slate-900">
                                                <span>Net Final Settlement Diterima</span>
                                                <span>{idr(term.final_settlement.net_settlement_amount)}</span>
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* TAB 4: TRAINING & TRAINING BONDS */}
            {tab === 'training' && (
                <div className="space-y-6">
                    {abilities.canManageTraining && (
                        <form
                            onSubmit={handleCreateTraining}
                            className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="text-sm font-semibold text-slate-900">Buat Program Pelatihan Baru</h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Perusahaan</label>
                                    <select
                                        value={trainingForm.data.company_id}
                                        onChange={(e) => trainingForm.setData('company_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {companies.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.code} — {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Kode Pelatihan</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="TRN-2026-K3"
                                        value={trainingForm.data.code}
                                        onChange={(e) => trainingForm.setData('code', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-600">Judul Pelatihan</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Sertifikasi Ahli K3 Umum Kemnaker"
                                        value={trainingForm.data.title}
                                        onChange={(e) => trainingForm.setData('title', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Penyelenggara (Provider)</label>
                                    <input
                                        type="text"
                                        value={trainingForm.data.provider}
                                        onChange={(e) => trainingForm.setData('provider', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Jenis</label>
                                    <select
                                        value={trainingForm.data.training_type}
                                        onChange={(e) => trainingForm.setData('training_type', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="internal">Internal</option>
                                        <option value="external">External</option>
                                        <option value="online">Online</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Mulai</label>
                                    <input
                                        type="date"
                                        required
                                        value={trainingForm.data.start_date}
                                        onChange={(e) => trainingForm.setData('start_date', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Selesai</label>
                                    <input
                                        type="date"
                                        required
                                        value={trainingForm.data.end_date}
                                        onChange={(e) => trainingForm.setData('end_date', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Biaya / Peserta (IDR)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        value={trainingForm.data.cost_per_participant}
                                        onChange={(e) => trainingForm.setData('cost_per_participant', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="flex items-center gap-2 pt-5">
                                    <input
                                        id="tr_bond"
                                        type="checkbox"
                                        checked={trainingForm.data.has_bond}
                                        onChange={(e) => trainingForm.setData('has_bond', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300"
                                    />
                                    <label htmlFor="tr_bond" className="text-xs font-medium text-slate-700">
                                        Wajib Ikatan Dinas (Training Bond)
                                    </label>
                                </div>
                            </div>
                            <div className="mt-4 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={trainingForm.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Program
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Inline Enroll Form */}
                    {enrollTrainingId && (
                        <form
                            onSubmit={handleEnroll}
                            className="rounded-xl border border-sky-200 bg-sky-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-sky-900">
                                    Daftarkan Peserta — Training #{enrollTrainingId}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setEnrollTrainingId(null)}
                                    className="text-xs text-slate-500"
                                >
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-700">Karyawan</label>
                                    <select
                                        value={enrollForm.data.employment_period_id}
                                        onChange={(e) => enrollForm.setData('employment_period_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        {employmentPeriods.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.employee_number} — {p.employee_name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Durasi Ikatan Dinas (Bulan)</label>
                                    <input
                                        type="number"
                                        min="1"
                                        value={enrollForm.data.bond_duration_months}
                                        onChange={(e) => enrollForm.setData('bond_duration_months', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Penalti Bond (Kosong = Biaya)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        value={enrollForm.data.total_penalty_amount}
                                        onChange={(e) => enrollForm.setData('total_penalty_amount', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="flex items-center gap-2">
                                    <input
                                        id="enr_bond"
                                        type="checkbox"
                                        checked={enrollForm.data.create_bond}
                                        onChange={(e) => enrollForm.setData('create_bond', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300"
                                    />
                                    <label htmlFor="enr_bond" className="text-xs font-medium text-slate-700">
                                        Aktifkan Ikatan Dinas
                                    </label>
                                </div>
                                <div className="flex items-center gap-2">
                                    <input
                                        id="enr_prorata"
                                        type="checkbox"
                                        checked={enrollForm.data.is_prorated}
                                        onChange={(e) => enrollForm.setData('is_prorated', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300"
                                    />
                                    <label htmlFor="enr_prorata" className="text-xs font-medium text-slate-700">
                                        Penalti Prorata
                                    </label>
                                </div>
                                <div className="sm:col-span-2 flex justify-end">
                                    <button
                                        type="submit"
                                        disabled={enrollForm.processing}
                                        className="rounded-lg bg-sky-700 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-800"
                                    >
                                        Simpan Pendaftaran
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    {/* Inline Result + Auto-Certification Form */}
                    {resultEnrollId && (
                        <form
                            onSubmit={handleResultSubmit}
                            className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-emerald-900">
                                    Update Hasil & Terbitkan Sertifikasi — Enrollment #{resultEnrollId}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setResultEnrollId(null)}
                                    className="text-xs text-slate-500"
                                >
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Status Akhir</label>
                                    <select
                                        value={resultForm.data.status}
                                        onChange={(e) => resultForm.setData('status', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        <option value="completed">Lulus / Selesai (Completed)</option>
                                        <option value="in_progress">Sedang Berjalan</option>
                                        <option value="failed">Tidak Lulus</option>
                                        <option value="cancelled">Dibatalkan</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Skor (0–100)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        max="100"
                                        value={resultForm.data.score}
                                        onChange={(e) => resultForm.setData('score', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Nomor Sertifikat (Opsional)</label>
                                    <input
                                        type="text"
                                        placeholder="AWS-SAP-2026-001"
                                        value={resultForm.data.cert_credential_number}
                                        onChange={(e) => resultForm.setData('cert_credential_number', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div className="flex items-center gap-2 pt-5">
                                    <input
                                        id="issue_cert"
                                        type="checkbox"
                                        checked={resultForm.data.issue_certification}
                                        onChange={(e) => resultForm.setData('issue_certification', e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300"
                                    />
                                    <label htmlFor="issue_cert" className="text-xs font-medium text-slate-700">
                                        Auto-Catat ke Sertifikasi Karyawan
                                    </label>
                                </div>
                            </div>
                            <div className="mt-3 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={resultForm.processing}
                                    className="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-800"
                                >
                                    Simpan Hasil Pelatihan
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Training Programs Table */}
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Program Pelatihan ({trainings.length})
                            </h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <thead className="bg-slate-50 text-left text-xs font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-4 py-3">Kode & Judul</th>
                                        <th className="px-4 py-3">Jadwal & Tipe</th>
                                        <th className="px-4 py-3">Biaya / Peserta</th>
                                        <th className="px-4 py-3">Peserta</th>
                                        {abilities.canManageTraining && <th className="px-4 py-3 text-right">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {trainings.map((tr) => (
                                        <tr key={tr.id}>
                                            <td className="px-4 py-3">
                                                <p className="font-medium text-slate-900">
                                                    <span className="mr-1.5 font-mono text-xs text-slate-500">{tr.code}</span>
                                                    {tr.title}
                                                </p>
                                                <p className="text-xs text-slate-500">
                                                    {tr.provider ?? 'Internal'} {tr.has_bond ? '• Wajib Ikatan Dinas' : ''}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-700">
                                                {tr.start_date} s/d {tr.end_date} ({tr.training_type})
                                            </td>
                                            <td className="px-4 py-3 text-xs font-medium text-slate-800">
                                                {idr(tr.cost_per_participant)}
                                            </td>
                                            <td className="px-4 py-3 text-xs">{tr.enrollments_count} orang</td>
                                            {abilities.canManageTraining && (
                                                <td className="px-4 py-3 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setEnrollTrainingId(tr.id);
                                                            enrollForm.setData('create_bond', tr.has_bond);
                                                        }}
                                                        className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800"
                                                    >
                                                        + Daftarkan Peserta
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {/* Enrollments & Active Bonds */}
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Daftar Peserta, Sertifikasi & Ikatan Dinas ({enrollments.length})
                            </h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-xs">
                                <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-4 py-3">Peserta</th>
                                        <th className="px-4 py-3">Pelatihan</th>
                                        <th className="px-4 py-3">Status & Sertifikat</th>
                                        <th className="px-4 py-3">Ikatan Dinas (Bond)</th>
                                        {abilities.canManageTraining && <th className="px-4 py-3 text-right">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {enrollments.map((en) => (
                                        <tr key={en.id}>
                                            <td className="px-4 py-3">
                                                <p className="font-medium text-slate-900">{en.employee_name}</p>
                                                <p className="text-slate-500">{en.employee_number}</p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium text-slate-900">{en.training_title}</p>
                                                <p className="font-mono text-slate-500">{en.training_code}</p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <span
                                                    className={`inline-flex rounded-full px-2 py-0.5 font-medium ring-1 ring-inset ${statusBadge(
                                                        en.status
                                                    )}`}
                                                >
                                                    {en.status} {en.score !== null ? `(${en.score})` : ''}
                                                </span>
                                                {en.certification && (
                                                    <p className="mt-1 inline-flex items-center gap-1 text-emerald-700">
                                                        <Award className="h-3.5 w-3.5" />
                                                        {en.certification.name}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                {en.bond ? (
                                                    <div>
                                                        <span
                                                            className={`inline-flex rounded-full px-2 py-0.5 font-medium ring-1 ring-inset ${statusBadge(
                                                                en.bond.status
                                                            )}`}
                                                        >
                                                            {en.bond.status}
                                                        </span>
                                                        <p className="mt-1 text-slate-600">
                                                            {en.bond.bond_start_date} s/d {en.bond.bond_end_date}
                                                        </p>
                                                        <p className="font-medium text-slate-900">
                                                            Penalti: {idr(en.bond.total_penalty_amount)}{' '}
                                                            {en.bond.is_prorated ? '(Prorata)' : '(Penuh)'}
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <span className="text-slate-400">Tanpa ikatan dinas</span>
                                                )}
                                            </td>
                                            {abilities.canManageTraining && (
                                                <td className="px-4 py-3 text-right">
                                                    {en.status !== 'completed' ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => setResultEnrollId(en.id)}
                                                            className="rounded-lg bg-emerald-700 px-3 py-1.5 font-medium text-white hover:bg-emerald-800"
                                                        >
                                                            Catat Kelulusan
                                                        </button>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 text-emerald-700">
                                                            <CheckCircle2 className="h-3.5 w-3.5" /> Selesai
                                                        </span>
                                                    )}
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
        </AppLayout>
    );
}
