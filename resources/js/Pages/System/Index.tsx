import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Bell,
    CheckCheck,
    Download,
    FileText,
    Shield,
    Sliders,
    Upload,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { getTabFromUrl } from '@/lib/urlTab';

interface OptionItem {
    id: number;
    code: string;
    name?: string;
    label_id?: string;
}

interface PeriodOption {
    id: number;
    company_id: number;
    employee_number: string;
    employee_name: string;
    company_code: string;
}

interface DocTemplateRow {
    id: number;
    company_id: number;
    company_code: string | null;
    document_type_label: string | null;
    code: string;
    name: string;
    number_pattern: string;
    body_template: string;
    is_active: boolean;
    current_year_seq: number;
}

interface GeneratedDocRow {
    id: number;
    document_number: string;
    template_name: string | null;
    employee_name: string | null;
    employee_number: string | null;
    issuer_email: string | null;
    issued_at: string | null;
    file_name: string | null;
}

interface ImportErrorRow {
    id: number;
    source_row_number: number;
    column_name: string | null;
    error_message: string;
}

interface ImportJobRow {
    id: number;
    public_id: string;
    company_code: string | null;
    import_type: string;
    file_name: string | null;
    status: string;
    total_rows: number;
    processed_rows: number;
    failed_rows: number;
    creator_email: string | null;
    created_at: string | null;
    errors: ImportErrorRow[];
}

interface NotificationRow {
    id: number;
    channel: string;
    category: string;
    title: string;
    body: string;
    action_url: string | null;
    read_at: string | null;
    created_at: string | null;
}

interface SettingRow {
    id: number;
    company_id: number | null;
    company_code: string;
    setting_key: string;
    setting_value: string;
    value_type: string;
    description: string | null;
    updated_by_email: string | null;
    updated_at: string | null;
}

interface AuditLogRow {
    id: number;
    actor_user_id: number | null;
    action: string;
    entity_table: string;
    entity_id: number;
    ip_address: string | null;
    created_at: string | null;
}

interface AccessLogRow {
    id: number;
    user_id: number;
    resource_type: string;
    resource_id: number;
    action: string;
    ip_address: string | null;
    created_at: string | null;
}

interface LoginLogRow {
    id: number;
    email_attempted: string;
    event_type: string;
    ip_address: string | null;
    failure_reason: string | null;
    created_at: string | null;
}

interface SystemPageProps {
    activeTab: 'documents' | 'imports' | 'notifications' | 'settings' | 'audit';
    companies: OptionItem[];
    documentTypes: OptionItem[];
    employmentPeriods: PeriodOption[];
    documentTemplates: DocTemplateRow[];
    generatedDocuments: GeneratedDocRow[];
    importJobs: ImportJobRow[];
    notifications: NotificationRow[];
    usersList: { id: number; email: string }[];
    settings: SettingRow[];
    auditLogs: AuditLogRow[];
    accessLogs: AccessLogRow[];
    loginLogs: LoginLogRow[];
    auditEntityFilter: string;
    abilities: {
        canDocs: boolean;
        canImports: boolean;
        canSettings: boolean;
        canAudit: boolean;
    };
}

const statusCls = (status: string): string => {
    switch (status) {
        case 'completed':
        case 'login_success':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
        case 'completed_with_errors':
        case 'processing':
            return 'bg-amber-50 text-amber-700 ring-amber-600/20';
        case 'failed':
        case 'login_failed':
            return 'bg-rose-50 text-rose-700 ring-rose-600/20';
        default:
            return 'bg-sky-50 text-sky-700 ring-sky-600/20';
    }
};

export default function SystemIndex({
    activeTab,
    companies,
    documentTypes,
    employmentPeriods,
    documentTemplates,
    generatedDocuments,
    importJobs,
    notifications,
    usersList,
    settings,
    auditLogs,
    accessLogs,
    loginLogs,
    auditEntityFilter,
    abilities,
}: SystemPageProps) {
    const page = usePage();
    const allowedTabs: SystemPageProps['activeTab'][] = [
        'documents',
        ...(abilities.canImports ? (['imports'] as const) : []),
        'notifications',
        ...(abilities.canSettings ? (['settings'] as const) : []),
        ...(abilities.canAudit ? (['audit'] as const) : []),
    ];
    const tab = getTabFromUrl<SystemPageProps['activeTab']>(page.url, allowedTabs, activeTab);
    const [auditSubTab, setAuditSubTab] = useState<'audit' | 'access' | 'login'>('audit');
    const [entityFilter, setEntityFilter] = useState(auditEntityFilter);
    const defaultCompanyId = companies[0]?.id ? String(companies[0].id) : '';

    // Document Template Form
    const tplForm = useForm({
        company_id: defaultCompanyId,
        document_type_id: documentTypes[0]?.id ? String(documentTypes[0].id) : '',
        code: '',
        name: '',
        number_pattern: '{SEQ:4}/HRD-SRT/{ROMAN_MONTH}/{YEAR}',
        body_template:
            'Nomor: {{document_number}}\n\nDengan ini {{company_legal_name}} menerangkan bahwa {{employee_name}} ({{employee_number}}) menjabat sebagai {{position_name}} sejak {{hire_date}}.',
    });

    // Generate Document Form
    const genForm = useForm({
        document_template_id: documentTemplates[0]?.id ? String(documentTemplates[0].id) : '',
        employment_period_id: employmentPeriods[0]?.id ? String(employmentPeriods[0].id) : '',
    });

    // CSV Import Form
    const importForm = useForm<{
        company_id: string;
        import_type: 'holidays' | 'employees';
        csv_file: File | null;
    }>({
        company_id: defaultCompanyId,
        import_type: 'holidays',
        csv_file: null,
    });

    // Send Notification Form
    const notifForm = useForm({
        user_id: usersList[0]?.id ? String(usersList[0].id) : '',
        category: 'hr_notice',
        title: '',
        body: '',
        action_url: '',
    });

    // Setting Upsert Form
    const settingForm = useForm({
        company_id: '',
        setting_key: '',
        setting_value: '',
        value_type: 'string',
        description: '',
    });

    const handleStoreTemplate = (e: FormEvent) => {
        e.preventDefault();
        tplForm.post('/system/document-templates', {
            preserveScroll: true,
            onSuccess: () => tplForm.reset('code', 'name'),
        });
    };

    const handleGenerateDoc = (e: FormEvent) => {
        e.preventDefault();
        genForm.post('/system/documents/generate', { preserveScroll: true });
    };

    const handleRunImport = (e: FormEvent) => {
        e.preventDefault();
        importForm.post('/system/imports', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => importForm.reset('csv_file'),
        });
    };

    const handleSendNotif = (e: FormEvent) => {
        e.preventDefault();
        notifForm.post('/system/notifications/send', {
            preserveScroll: true,
            onSuccess: () => notifForm.reset('title', 'body', 'action_url'),
        });
    };

    const handleUpsertSetting = (e: FormEvent) => {
        e.preventDefault();
        settingForm.post('/system/settings', {
            preserveScroll: true,
            onSuccess: () => settingForm.reset('setting_key', 'setting_value', 'description'),
        });
    };

    const handleFilterAudit = (e: FormEvent) => {
        e.preventDefault();
        router.get('/system', { tab: 'audit', entity_table: entityFilter }, { preserveState: true, replace: true });
    };

    const unreadCount = notifications.filter((n) => !n.read_at).length;

    const tabLabels: Record<SystemPageProps['activeTab'], string> = {
        documents: 'Otomatisasi Surat',
        imports: 'Bulk Import CSV',
        notifications: 'Notifikasi',
        settings: 'Pengaturan Sistem',
        audit: 'Pusat Audit & Log',
    };

    return (
        <AppLayout title="Sistem & Surat" subtitle={tabLabels[tab]}>
            <Head title={`Sistem & Surat - ${tabLabels[tab]}`} />

            {/* TAB 1: DOCUMENT AUTOMATION */}
            {tab === 'documents' && (
                <div className="space-y-6">
                    {abilities.canDocs && (
                        <div className="grid gap-5 lg:grid-cols-2">
                            <form
                                onSubmit={handleGenerateDoc}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-3"
                            >
                                <h2 className="text-sm font-semibold text-slate-900">
                                    Terbitkan Surat Resmi Karyawan (Penomoran Otomatis)
                                </h2>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Template Surat</label>
                                    <select
                                        value={genForm.data.document_template_id}
                                        onChange={(e) => genForm.setData('document_template_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {documentTemplates.map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.code} — {t.name} (Urut tahun ini: #{t.current_year_seq})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Karyawan</label>
                                    <select
                                        value={genForm.data.employment_period_id}
                                        onChange={(e) => genForm.setData('employment_period_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {employmentPeriods.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.employee_number} — {p.employee_name} ({p.company_code})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="flex justify-end pt-2">
                                    <button
                                        type="submit"
                                        disabled={genForm.processing}
                                        className="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-800"
                                    >
                                        Terbitkan & Simpan ke Penyimpanan Privat
                                    </button>
                                </div>
                            </form>

                            <form
                                onSubmit={handleStoreTemplate}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-3"
                            >
                                <h2 className="text-sm font-semibold text-slate-900">Buat Template Surat Baru</h2>
                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">Kode Template</label>
                                        <input
                                            type="text"
                                            required
                                            placeholder="TPL-SK-MUTASI"
                                            value={tplForm.data.code}
                                            onChange={(e) => tplForm.setData('code', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">Tipe Dokumen</label>
                                        <select
                                            value={tplForm.data.document_type_id}
                                            onChange={(e) => tplForm.setData('document_type_id', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                        >
                                            {documentTypes.map((dt) => (
                                                <option key={dt.id} value={dt.id}>
                                                    {dt.label_id}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <input
                                        type="text"
                                        required
                                        placeholder="Nama Template Surat"
                                        value={tplForm.data.name}
                                        onChange={(e) => tplForm.setData('name', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    <input
                                        type="text"
                                        required
                                        placeholder="{SEQ:4}/HRD-SK/{ROMAN_MONTH}/{YEAR}"
                                        value={tplForm.data.number_pattern}
                                        onChange={(e) => tplForm.setData('number_pattern', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                    />
                                </div>
                                <textarea
                                    rows={3}
                                    required
                                    value={tplForm.data.body_template}
                                    onChange={(e) => tplForm.setData('body_template', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <div className="flex justify-end">
                                    <button
                                        type="submit"
                                        disabled={tplForm.processing}
                                        className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                    >
                                        Simpan Template
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    {/* Generated Documents List */}
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Arsip Surat Resmi Diterbitkan ({generatedDocuments.length})
                            </h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-xs">
                                <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-4 py-3">Nomor Surat</th>
                                        <th className="px-4 py-3">Jenis Template</th>
                                        <th className="px-4 py-3">Karyawan</th>
                                        <th className="px-4 py-3">Diterbitkan</th>
                                        <th className="px-4 py-3 text-right">Berkas Privat</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {generatedDocuments.length === 0 && (
                                        <tr>
                                            <td colSpan={5} className="px-4 py-6 text-center text-slate-400">
                                                Belum ada surat resmi yang diterbitkan.
                                            </td>
                                        </tr>
                                    )}
                                    {generatedDocuments.map((gd) => (
                                        <tr key={gd.id}>
                                            <td className="px-4 py-3 font-mono font-semibold text-slate-900">
                                                {gd.document_number}
                                            </td>
                                            <td className="px-4 py-3 text-slate-700">{gd.template_name}</td>
                                            <td className="px-4 py-3">
                                                {gd.employee_name} ({gd.employee_number})
                                            </td>
                                            <td className="px-4 py-3 text-slate-500">
                                                {gd.issued_at} • {gd.issuer_email}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <a
                                                    href={`/system/documents/${gd.id}/download`}
                                                    className="inline-flex items-center gap-1 rounded-lg bg-slate-900 px-3 py-1.5 font-medium text-white hover:bg-slate-800"
                                                >
                                                    <Download className="h-3.5 w-3.5" /> Unduh
                                                </a>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 2: BULK CSV IMPORT */}
            {tab === 'imports' && abilities.canImports && (
                <div className="space-y-6">
                    <form
                        onSubmit={handleRunImport}
                        className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="text-sm font-semibold text-slate-900">Unggah & Jalankan Bulk Import CSV</h2>
                        <p className="mt-1 text-xs text-slate-500">
                            {importForm.data.import_type === 'holidays'
                                ? 'Header CSV wajib: holiday_date,name,is_national,is_mass_leave (contoh: 2026-03-19,Hari Raya Nyepi,1,0)'
                                : 'Header CSV wajib: employee_number,full_name,nik,gender,birth_date,hire_date (NIK otomatis terenkripsi AES-256-GCM & dicek duplikatnya via HMAC)'}
                        </p>
                        <div className="mt-4 grid gap-3 sm:grid-cols-3">
                            <div>
                                <label className="text-xs font-medium text-slate-600">Perusahaan</label>
                                <select
                                    value={importForm.data.company_id}
                                    onChange={(e) => importForm.setData('company_id', e.target.value)}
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
                                <label className="text-xs font-medium text-slate-600">Tipe Data Import</label>
                                <select
                                    value={importForm.data.import_type}
                                    onChange={(e) =>
                                        importForm.setData('import_type', e.target.value as 'holidays' | 'employees')
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="holidays">Hari Libur Nasional / Cuti Bersama (holidays)</option>
                                    <option value="employees">Data Master Karyawan Baru (employees)</option>
                                </select>
                            </div>
                            <div>
                                <label className="text-xs font-medium text-slate-600">Berkas CSV (.csv / .txt)</label>
                                <input
                                    type="file"
                                    required
                                    accept=".csv,.txt"
                                    onChange={(e) => importForm.setData('csv_file', e.target.files?.[0] ?? null)}
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                            </div>
                        </div>
                        <div className="mt-4 flex justify-end">
                            <button
                                type="submit"
                                disabled={importForm.processing}
                                className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                            >
                                Proses Bulk Import
                            </button>
                        </div>
                    </form>

                    {/* Import Job History & Row Errors */}
                    <div className="space-y-4">
                        {importJobs.map((job) => (
                            <div key={job.id} className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <span className="font-mono text-xs font-semibold uppercase text-slate-900">
                                                {job.import_type}
                                            </span>
                                            <span
                                                className={`rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusCls(
                                                    job.status
                                                )}`}
                                            >
                                                {job.status}
                                            </span>
                                        </div>
                                        <p className="mt-1 text-xs text-slate-500">
                                            File: {job.file_name} • Oleh: {job.creator_email} • {job.created_at}
                                        </p>
                                    </div>
                                    <div className="flex gap-3 text-xs">
                                        <span>Total: <strong>{job.total_rows}</strong></span>
                                        <span className="text-emerald-700">Berhasil: <strong>{job.processed_rows}</strong></span>
                                        <span className="text-rose-700">Gagal: <strong>{job.failed_rows}</strong></span>
                                    </div>
                                </div>

                                {job.errors.length > 0 && (
                                    <div className="mt-3 rounded-lg border border-rose-200 bg-rose-50/60 p-3 text-xs">
                                        <p className="font-semibold text-rose-800">Detail Error Validasi Baris:</p>
                                        <ul className="mt-1.5 space-y-1 text-rose-700">
                                            {job.errors.map((err) => (
                                                <li key={err.id}>
                                                    <strong>Baris #{err.source_row_number}</strong>
                                                    {err.column_name ? ` [${err.column_name}]` : ''}: {err.error_message}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* TAB 3: NOTIFICATIONS */}
            {tab === 'notifications' && (
                <div className="space-y-6">
                    {abilities.canSettings && (
                        <form
                            onSubmit={handleSendNotif}
                            className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="text-sm font-semibold text-slate-900">Kirim Notifikasi In-App</h2>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <select
                                    value={notifForm.data.user_id}
                                    onChange={(e) => notifForm.setData('user_id', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    {usersList.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.email}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="text"
                                    required
                                    placeholder="Judul Notifikasi"
                                    value={notifForm.data.title}
                                    onChange={(e) => notifForm.setData('title', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Isi pesan singkat..."
                                    value={notifForm.data.body}
                                    onChange={(e) => notifForm.setData('body', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <button
                                    type="submit"
                                    disabled={notifForm.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Kirim Notifikasi
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Kotak Masuk Notifikasi ({unreadCount} belum dibaca)
                            </h3>
                            {unreadCount > 0 && (
                                <button
                                    type="button"
                                    onClick={() => router.post('/system/notifications/read-all', {}, { preserveScroll: true })}
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    <CheckCheck className="h-3.5 w-3.5" /> Tandai Semua Dibaca
                                </button>
                            )}
                        </div>
                        <div className="divide-y divide-slate-100">
                            {notifications.length === 0 && (
                                <p className="p-6 text-center text-sm text-slate-400">Tidak ada notifikasi.</p>
                            )}
                            {notifications.map((n) => (
                                <div
                                    key={n.id}
                                    className={`flex flex-wrap items-start justify-between gap-3 px-5 py-4 ${
                                        n.read_at ? 'bg-white' : 'bg-sky-50/50'
                                    }`}
                                >
                                    <div>
                                        <p className="text-sm font-semibold text-slate-900">{n.title}</p>
                                        <p className="mt-0.5 text-xs text-slate-600">{n.body}</p>
                                        <p className="mt-1 text-[11px] text-slate-400">
                                            {n.category} • {n.created_at}
                                        </p>
                                    </div>
                                    {!n.read_at ? (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.patch(`/system/notifications/${n.id}/read`, {}, { preserveScroll: true })
                                            }
                                            className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800"
                                        >
                                            Tandai Dibaca
                                        </button>
                                    ) : (
                                        <span className="text-xs text-slate-400">Dibaca {n.read_at}</span>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 4: SYSTEM SETTINGS */}
            {tab === 'settings' && abilities.canSettings && (
                <div className="space-y-6">
                    <form
                        onSubmit={handleUpsertSetting}
                        className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="text-sm font-semibold text-slate-900">Tambah / Perbarui Konfigurasi Sistem</h2>
                        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            <select
                                value={settingForm.data.company_id}
                                onChange={(e) => settingForm.setData('company_id', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">GLOBAL (Semua Perusahaan)</option>
                                {companies.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.code} — {c.name}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="text"
                                required
                                placeholder="setting.key.name"
                                value={settingForm.data.setting_key}
                                onChange={(e) => settingForm.setData('setting_key', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                            />
                            <input
                                type="text"
                                required
                                placeholder="Nilai (value)"
                                value={settingForm.data.setting_value}
                                onChange={(e) => settingForm.setData('setting_value', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <select
                                value={settingForm.data.value_type}
                                onChange={(e) => settingForm.setData('value_type', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="string">string</option>
                                <option value="integer">integer</option>
                                <option value="decimal">decimal</option>
                                <option value="boolean">boolean</option>
                                <option value="json">json</option>
                            </select>
                            <button
                                type="submit"
                                disabled={settingForm.processing}
                                className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                            >
                                Simpan Setting
                            </button>
                        </div>
                    </form>

                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-xs">
                                <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-4 py-3">Cakupan</th>
                                        <th className="px-4 py-3">Key</th>
                                        <th className="px-4 py-3">Value</th>
                                        <th className="px-4 py-3">Tipe</th>
                                        <th className="px-4 py-3">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {settings.map((s) => (
                                        <tr key={s.id}>
                                            <td className="px-4 py-3 font-semibold text-slate-700">{s.company_code}</td>
                                            <td className="px-4 py-3 font-mono text-slate-900">{s.setting_key}</td>
                                            <td className="px-4 py-3 font-mono font-semibold text-emerald-700">
                                                {s.setting_value}
                                            </td>
                                            <td className="px-4 py-3 text-slate-500">{s.value_type}</td>
                                            <td className="px-4 py-3 text-slate-600">{s.description ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 5: AUDIT, ACCESS & LOGIN LOG CENTER */}
            {tab === 'audit' && abilities.canAudit && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex gap-2">
                            <button
                                type="button"
                                onClick={() => setAuditSubTab('audit')}
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold ${
                                    auditSubTab === 'audit'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white text-slate-700 ring-1 ring-slate-200'
                                }`}
                            >
                                Audit Log Mutasi ({auditLogs.length})
                            </button>
                            <button
                                type="button"
                                onClick={() => setAuditSubTab('access')}
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold ${
                                    auditSubTab === 'access'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white text-slate-700 ring-1 ring-slate-200'
                                }`}
                            >
                                Access Log PII & File ({accessLogs.length})
                            </button>
                            <button
                                type="button"
                                onClick={() => setAuditSubTab('login')}
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold ${
                                    auditSubTab === 'login'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-white text-slate-700 ring-1 ring-slate-200'
                                }`}
                            >
                                Login & Keamanan ({loginLogs.length})
                            </button>
                        </div>

                        {auditSubTab === 'audit' && (
                            <form onSubmit={handleFilterAudit} className="flex gap-2">
                                <input
                                    type="text"
                                    placeholder="Filter tabel (mis: employees, payroll)"
                                    value={entityFilter}
                                    onChange={(e) => setEntityFilter(e.target.value)}
                                    className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                />
                                <button
                                    type="submit"
                                    className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white"
                                >
                                    Filter
                                </button>
                            </form>
                        )}
                    </div>

                    {auditSubTab === 'audit' && (
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                        <tr>
                                            <th className="px-4 py-2.5">Waktu</th>
                                            <th className="px-4 py-2.5">Aksi</th>
                                            <th className="px-4 py-2.5">Entitas</th>
                                            <th className="px-4 py-2.5">Actor User ID</th>
                                            <th className="px-4 py-2.5">IP</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {auditLogs.map((al) => (
                                            <tr key={al.id}>
                                                <td className="px-4 py-2.5 font-mono text-slate-500">{al.created_at}</td>
                                                <td className="px-4 py-2.5 font-semibold uppercase text-slate-900">{al.action}</td>
                                                <td className="px-4 py-2.5 font-mono">
                                                    {al.entity_table}#{al.entity_id}
                                                </td>
                                                <td className="px-4 py-2.5">{al.actor_user_id ?? 'system'}</td>
                                                <td className="px-4 py-2.5 font-mono text-slate-500">{al.ip_address ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {auditSubTab === 'access' && (
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                        <tr>
                                            <th className="px-4 py-2.5">Waktu</th>
                                            <th className="px-4 py-2.5">User ID</th>
                                            <th className="px-4 py-2.5">Resource PII / File</th>
                                            <th className="px-4 py-2.5">Aksi</th>
                                            <th className="px-4 py-2.5">IP</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {accessLogs.map((ac) => (
                                            <tr key={ac.id}>
                                                <td className="px-4 py-2.5 font-mono text-slate-500">{ac.created_at}</td>
                                                <td className="px-4 py-2.5">#{ac.user_id}</td>
                                                <td className="px-4 py-2.5 font-mono">
                                                    {ac.resource_type}#{ac.resource_id}
                                                </td>
                                                <td className="px-4 py-2.5 font-semibold text-amber-700">{ac.action}</td>
                                                <td className="px-4 py-2.5 font-mono text-slate-500">{ac.ip_address ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {auditSubTab === 'login' && (
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                        <tr>
                                            <th className="px-4 py-2.5">Waktu</th>
                                            <th className="px-4 py-2.5">Email</th>
                                            <th className="px-4 py-2.5">Event</th>
                                            <th className="px-4 py-2.5">Alasan Gagal</th>
                                            <th className="px-4 py-2.5">IP</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {loginLogs.map((ll) => (
                                            <tr key={ll.id}>
                                                <td className="px-4 py-2.5 font-mono text-slate-500">{ll.created_at}</td>
                                                <td className="px-4 py-2.5">{ll.email_attempted}</td>
                                                <td className="px-4 py-2.5">
                                                    <span
                                                        className={`rounded-full px-2 py-0.5 font-medium ring-1 ring-inset ${statusCls(
                                                            ll.event_type
                                                        )}`}
                                                    >
                                                        {ll.event_type}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5 text-rose-600">{ll.failure_reason ?? '—'}</td>
                                                <td className="px-4 py-2.5 font-mono text-slate-500">{ll.ip_address ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </AppLayout>
    );
}
