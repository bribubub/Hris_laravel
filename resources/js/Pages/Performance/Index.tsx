import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Award,
    CheckCircle2,
    Download,
    Layers,
    Settings2,
    Target,
    Trash2,
    TrendingUp,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { getTabFromUrl } from '@/lib/urlTab';

interface OptionItem {
    id: number;
    code: string;
    name: string;
    company_id?: number;
}

interface UnitOption {
    id: number;
    code: string;
    label_id: string;
}

interface ReviewCycleItem {
    id: number;
    company_id: number;
    company_code: string | null;
    code: string;
    name: string;
    cycle_type: string;
    period_start_date: string | null;
    period_end_date: string | null;
    status: string;
    appraisals_count: number;
}

interface RatingScaleItem {
    id: number;
    company_id: number;
    company_code: string | null;
    grade_code: string;
    label_id: string;
    label_en: string;
    min_score: number;
    max_score: number;
    is_active: boolean;
}

interface KpiDefinitionItem {
    id: number;
    company_id: number;
    company_code: string | null;
    code: string;
    name: string;
    description: string | null;
    unit_id: number;
    unit_label: string | null;
    polarity: string;
    is_active: boolean;
}

interface TargetOverrideItem {
    id: number;
    branch_name: string | null;
    department_name: string | null;
    override_target: number;
    effective_from: string | null;
    effective_to: string | null;
}

interface KpiTemplateItemRow {
    id: number;
    kpi_definition_id: number;
    kpi_code: string | null;
    kpi_name: string | null;
    polarity: string | null;
    default_target: number;
    weight_pct: number;
    overrides: TargetOverrideItem[];
}

interface KpiTemplateRow {
    id: number;
    company_id: number;
    company_code: string | null;
    position_id: number;
    position_name: string | null;
    position_code: string | null;
    name: string;
    status: string;
    effective_from: string | null;
    effective_to: string | null;
    total_weight: number;
    items: KpiTemplateItemRow[];
}

interface PeriodOption {
    id: number;
    company_id: number;
    employee_number: string;
    employee_name: string;
    position_name: string | null;
    employment_status_code: string | null;
}

interface KpiProgressRow {
    id: number;
    recorded_at: string | null;
    progress_value: number;
    notes: string | null;
    recorded_by_email: string | null;
    evidence_file: {
        id: number;
        public_id: string;
        original_name: string;
    } | null;
}

interface AppraisalKpiRow {
    id: number;
    kpi_code: string | null;
    kpi_name: string | null;
    polarity: string | null;
    unit_label: string | null;
    target_value_snapshot: number;
    weight_pct_snapshot: number;
    actual_value: number | null;
    achievement_pct: number | null;
    weighted_score: number | null;
    progress_entries: KpiProgressRow[];
}

interface AppraisalRow {
    id: number;
    review_cycle_id: number;
    cycle_code: string | null;
    cycle_name: string | null;
    cycle_type: string | null;
    employment_period_id: number;
    employee_id: number | null;
    employee_name: string | null;
    employee_number: string | null;
    employment_status_label: string | null;
    reviewer_email: string | null;
    status: string;
    final_score: number | null;
    rating_grade: string | null;
    rating_label: string | null;
    probation_outcome: string | null;
    employee_feedback: string | null;
    manager_feedback: string | null;
    acknowledged_at: string | null;
    finalized_at: string | null;
    is_mine: boolean;
    kpis: AppraisalKpiRow[];
}

interface PerformancePageProps {
    activeTab: 'appraisals' | 'templates' | 'setup';
    companies: OptionItem[];
    branches: OptionItem[];
    departments: OptionItem[];
    positions: OptionItem[];
    units: UnitOption[];
    reviewCycles: ReviewCycleItem[];
    ratingScales: RatingScaleItem[];
    kpiDefinitions: KpiDefinitionItem[];
    kpiTemplates: KpiTemplateRow[];
    employmentPeriods: PeriodOption[];
    appraisals: AppraisalRow[];
    abilities: {
        canManage: boolean;
        canReview: boolean;
    };
}

const badgeCls = (status: string): string => {
    switch (status) {
        case 'active':
        case 'finalized':
        case 'pass':
            return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
        case 'in_progress':
        case 'review':
        case 'submitted':
            return 'bg-sky-50 text-sky-700 ring-sky-600/20';
        case 'draft':
        case 'extend':
            return 'bg-amber-50 text-amber-700 ring-amber-600/20';
        default:
            return 'bg-rose-50 text-rose-700 ring-rose-600/20';
    }
};

const polarityLabel = (p: string | null): string => {
    switch (p) {
        case 'lower_better':
            return 'Lebih Rendah Lebih Baik';
        case 'exact_target':
            return 'Tepat Target';
        default:
            return 'Lebih Tinggi Lebih Baik';
    }
};

export default function PerformanceIndex({
    activeTab,
    companies,
    branches,
    departments,
    positions,
    units,
    reviewCycles,
    ratingScales,
    kpiDefinitions,
    kpiTemplates,
    employmentPeriods,
    appraisals,
    abilities,
}: PerformancePageProps) {
    const page = usePage();
    const tab = getTabFromUrl<PerformancePageProps['activeTab']>(
        page.url,
        ['appraisals', 'templates', 'setup'],
        activeTab
    );
    const defaultCompanyId = companies[0]?.id ? String(companies[0].id) : '';
    const today = new Date().toISOString().slice(0, 10);

    // Initiate Appraisal Form
    const appraisalForm = useForm({
        review_cycle_id: reviewCycles[0]?.id ? String(reviewCycles[0].id) : '',
        employment_period_id: employmentPeriods[0]?.id ? String(employmentPeriods[0].id) : '',
        kpi_template_id: '',
    });

    // Progress modal/inline for a specific KPI
    const [progressKpiId, setProgressKpiId] = useState<number | null>(null);
    const progressForm = useForm<{
        recorded_at: string;
        progress_value: string;
        notes: string;
        evidence_file: File | null;
    }>({
        recorded_at: today,
        progress_value: '',
        notes: '',
        evidence_file: null,
    });

    // Finalize appraisal inline
    const [finalizeAppraisalId, setFinalizeAppraisalId] = useState<number | null>(null);
    const finalizeForm = useForm({
        status: 'finalized',
        probation_outcome: 'pass',
        new_probation_end_date: '',
        manager_feedback: '',
    });

    // Employee acknowledge inline
    const [ackAppraisalId, setAckAppraisalId] = useState<number | null>(null);
    const ackForm = useForm({
        employee_feedback: '',
    });

    // Template Creation Form
    const tplForm = useForm({
        company_id: defaultCompanyId,
        position_id: positions[0]?.id ? String(positions[0].id) : '',
        name: '',
        effective_from: today,
    });

    // Template Item Form
    const [itemTemplateId, setItemTemplateId] = useState<number | null>(null);
    const itemForm = useForm({
        kpi_definition_id: kpiDefinitions[0]?.id ? String(kpiDefinitions[0].id) : '',
        default_target: '100',
        weight_pct: '25',
    });

    // Target Override Form
    const [overrideItemId, setOverrideItemId] = useState<number | null>(null);
    const overrideForm = useForm({
        branch_id: '',
        department_id: '',
        override_target: '',
        effective_from: today,
    });

    // Setup Forms (Review Cycle, Rating Scale, KPI Definition)
    const cycleForm = useForm({
        company_id: defaultCompanyId,
        code: '',
        name: '',
        cycle_type: 'annual',
        period_start_date: today,
        period_end_date: today,
        status: 'active',
    });

    const scaleForm = useForm({
        company_id: defaultCompanyId,
        grade_code: '',
        label_id: '',
        label_en: '',
        min_score: '0',
        max_score: '100',
    });

    const defForm = useForm({
        company_id: defaultCompanyId,
        code: '',
        name: '',
        description: '',
        unit_id: units[0]?.id ? String(units[0].id) : '',
        polarity: 'higher_better',
    });

    const handleCreateAppraisal = (e: FormEvent) => {
        e.preventDefault();
        appraisalForm.post('/performance/appraisals', { preserveScroll: true });
    };

    const handleRecordProgress = (e: FormEvent) => {
        e.preventDefault();
        if (!progressKpiId) return;
        progressForm.post(`/performance/kpis/${progressKpiId}/progress`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setProgressKpiId(null);
                progressForm.reset('progress_value', 'notes', 'evidence_file');
            },
        });
    };

    const handleFinalize = (e: FormEvent) => {
        e.preventDefault();
        if (!finalizeAppraisalId) return;
        finalizeForm.patch(`/performance/appraisals/${finalizeAppraisalId}/finalize`, {
            preserveScroll: true,
            onSuccess: () => {
                setFinalizeAppraisalId(null);
                finalizeForm.reset('manager_feedback', 'new_probation_end_date');
            },
        });
    };

    const handleAcknowledge = (e: FormEvent) => {
        e.preventDefault();
        if (!ackAppraisalId) return;
        ackForm.post(`/performance/appraisals/${ackAppraisalId}/acknowledge`, {
            preserveScroll: true,
            onSuccess: () => {
                setAckAppraisalId(null);
                ackForm.reset('employee_feedback');
            },
        });
    };

    const handleCreateTemplate = (e: FormEvent) => {
        e.preventDefault();
        tplForm.post('/performance/kpi-templates', {
            preserveScroll: true,
            onSuccess: () => tplForm.reset('name'),
        });
    };

    const handleAddTemplateItem = (e: FormEvent) => {
        e.preventDefault();
        if (!itemTemplateId) return;
        itemForm.post(`/performance/kpi-templates/${itemTemplateId}/items`, {
            preserveScroll: true,
            onSuccess: () => setItemTemplateId(null),
        });
    };

    const handleAddOverride = (e: FormEvent) => {
        e.preventDefault();
        if (!overrideItemId) return;
        overrideForm.post(`/performance/kpi-template-items/${overrideItemId}/overrides`, {
            preserveScroll: true,
            onSuccess: () => {
                setOverrideItemId(null);
                overrideForm.reset('override_target', 'branch_id', 'department_id');
            },
        });
    };

    const handleCreateCycle = (e: FormEvent) => {
        e.preventDefault();
        cycleForm.post('/performance/review-cycles', {
            preserveScroll: true,
            onSuccess: () => cycleForm.reset('code', 'name'),
        });
    };

    const handleCreateScale = (e: FormEvent) => {
        e.preventDefault();
        scaleForm.post('/performance/rating-scales', {
            preserveScroll: true,
            onSuccess: () => scaleForm.reset('grade_code', 'label_id', 'label_en'),
        });
    };

    const handleCreateDef = (e: FormEvent) => {
        e.preventDefault();
        defForm.post('/performance/kpi-definitions', {
            preserveScroll: true,
            onSuccess: () => defForm.reset('code', 'name', 'description'),
        });
    };

    const tabLabels: Record<PerformancePageProps['activeTab'], string> = {
        appraisals: 'Penilaian & Probation',
        templates: 'Template KPI (100%) & Override',
        setup: 'Siklus, Rating & Katalog KPI',
    };

    return (
        <AppLayout title="Kinerja & KPI" subtitle={tabLabels[tab]}>
            <Head title={`Kinerja & KPI - ${tabLabels[tab]}`} />

            {/* TAB 1: APPRAISALS & PROBATION */}
            {tab === 'appraisals' && (
                <div className="space-y-6">
                    {(abilities.canReview || abilities.canManage) && (
                        <form
                            onSubmit={handleCreateAppraisal}
                            className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="text-sm font-semibold text-slate-900">
                                Mulai Penilaian Kinerja / Evaluasi Probation
                            </h2>
                            <p className="mt-0.5 text-xs text-slate-500">
                                Target & bobot KPI disalin otomatis dari Template KPI aktif jabatan karyawan dengan prioritas Target Override (Cabang + Departemen).
                            </p>
                            <div className="mt-4 grid gap-3 sm:grid-cols-3">
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Siklus Review</label>
                                    <select
                                        value={appraisalForm.data.review_cycle_id}
                                        onChange={(e) => appraisalForm.setData('review_cycle_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {reviewCycles.map((rc) => (
                                            <option key={rc.id} value={rc.id}>
                                                {rc.code} — {rc.name} ({rc.cycle_type})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Karyawan</label>
                                    <select
                                        value={appraisalForm.data.employment_period_id}
                                        onChange={(e) => appraisalForm.setData('employment_period_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {employmentPeriods.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.employee_number} — {p.employee_name}
                                                {p.position_name ? ` (${p.position_name})` : ''}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Template KPI Aktif (Opsional / Auto)</label>
                                    <select
                                        value={appraisalForm.data.kpi_template_id}
                                        onChange={(e) => appraisalForm.setData('kpi_template_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="">Otomatis sesuai jabatan karyawan</option>
                                        {kpiTemplates
                                            .filter((t) => t.status === 'active')
                                            .map((t) => (
                                                <option key={t.id} value={t.id}>
                                                    {t.name} ({t.position_name})
                                                </option>
                                            ))}
                                    </select>
                                </div>
                            </div>
                            <div className="mt-4 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={appraisalForm.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Buat Lembar Penilaian
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Inline Progress Form */}
                    {progressKpiId && (
                        <form
                            onSubmit={handleRecordProgress}
                            className="rounded-xl border border-sky-200 bg-sky-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-sky-900">
                                    Catat Progres & Bukti KPI #{progressKpiId}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setProgressKpiId(null)}
                                    className="text-xs text-slate-500"
                                >
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Tanggal</label>
                                    <input
                                        type="date"
                                        required
                                        value={progressForm.data.recorded_at}
                                        onChange={(e) => progressForm.setData('recorded_at', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Nilai Realisasi Aktual</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        required
                                        value={progressForm.data.progress_value}
                                        onChange={(e) => progressForm.setData('progress_value', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Catatan Pencapaian</label>
                                    <input
                                        type="text"
                                        value={progressForm.data.notes}
                                        onChange={(e) => progressForm.setData('notes', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Lampiran Bukti (Privat)</label>
                                    <input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png,.xlsx,.csv"
                                        onChange={(e) =>
                                            progressForm.setData('evidence_file', e.target.files?.[0] ?? null)
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                                    />
                                </div>
                            </div>
                            <div className="mt-3 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={progressForm.processing}
                                    className="rounded-lg bg-sky-700 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-800"
                                >
                                    Simpan Progres & Hitung Skor
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Inline Finalize Form */}
                    {finalizeAppraisalId && (
                        <form
                            onSubmit={handleFinalize}
                            className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-emerald-900">
                                    Finalisasi Penilaian #{finalizeAppraisalId}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setFinalizeAppraisalId(null)}
                                    className="text-xs text-slate-500"
                                >
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-3">
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Status</label>
                                    <select
                                        value={finalizeForm.data.status}
                                        onChange={(e) => finalizeForm.setData('status', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        <option value="submitted">Submitted (Review)</option>
                                        <option value="finalized">Finalized (Kunci Nilai)</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Hasil Probation (Khusus Siklus Probation)</label>
                                    <select
                                        value={finalizeForm.data.probation_outcome}
                                        onChange={(e) => finalizeForm.setData('probation_outcome', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        <option value="pass">Lulus (Pass → Status Aktif)</option>
                                        <option value="extend">Perpanjang Probation (Extend)</option>
                                        <option value="fail">Tidak Lulus (Fail)</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Feedback Atasan / Reviewer</label>
                                    <input
                                        type="text"
                                        placeholder="Catatan evaluasi kinerja..."
                                        value={finalizeForm.data.manager_feedback}
                                        onChange={(e) => finalizeForm.setData('manager_feedback', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>
                            <div className="mt-3 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={finalizeForm.processing}
                                    className="rounded-lg bg-emerald-700 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-800"
                                >
                                    Simpan Keputusan
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Inline Employee Acknowledge Form */}
                    {ackAppraisalId && (
                        <form
                            onSubmit={handleAcknowledge}
                            className="rounded-xl border border-indigo-200 bg-indigo-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-indigo-900">
                                    Umpan Balik & Persetujuan Karyawan — Penilaian #{ackAppraisalId}
                                </h3>
                                <button
                                    type="button"
                                    onClick={() => setAckAppraisalId(null)}
                                    className="text-xs text-slate-500"
                                >
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3">
                                <textarea
                                    rows={2}
                                    placeholder="Tuliskan tanggapan atau rencana pengembangan Anda..."
                                    value={ackForm.data.employee_feedback}
                                    onChange={(e) => ackForm.setData('employee_feedback', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                />
                            </div>
                            <div className="mt-3 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={ackForm.processing}
                                    className="rounded-lg bg-indigo-700 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-800"
                                >
                                    Konfirmasi Acknowledge
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Appraisals List */}
                    <div className="space-y-4">
                        {appraisals.length === 0 && (
                            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
                                Belum ada lembar penilaian kinerja yang dibuat.
                            </div>
                        )}
                        {appraisals.map((a) => (
                            <div
                                key={a.id}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="text-base font-semibold text-slate-900">
                                                {a.employee_name} ({a.employee_number})
                                            </h3>
                                            <span
                                                className={`rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${badgeCls(
                                                    a.status
                                                )}`}
                                            >
                                                {a.status}
                                            </span>
                                            {a.rating_grade && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-slate-900 px-2.5 py-0.5 text-xs font-semibold text-white">
                                                    <Award className="h-3.5 w-3.5" />
                                                    Grade {a.rating_grade} ({a.final_score?.toFixed(2)}) — {a.rating_label}
                                                </span>
                                            )}
                                            {a.probation_outcome && (
                                                <span
                                                    className={`rounded-full px-2.5 py-0.5 text-xs font-semibold uppercase ring-1 ring-inset ${badgeCls(
                                                        a.probation_outcome
                                                    )}`}
                                                >
                                                    Probation: {a.probation_outcome}
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-1 text-xs text-slate-600">
                                            Siklus: <strong>{a.cycle_name}</strong> ({a.cycle_type}) • Status Kerja:{' '}
                                            {a.employment_status_label ?? '-'}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {(abilities.canReview || abilities.canManage) && a.status !== 'finalized' && (
                                            <button
                                                type="button"
                                                onClick={() => setFinalizeAppraisalId(a.id)}
                                                className="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
                                            >
                                                Submit / Finalisasi
                                            </button>
                                        )}
                                        {(a.is_mine || abilities.canManage) && !a.acknowledged_at && (
                                            <button
                                                type="button"
                                                onClick={() => setAckAppraisalId(a.id)}
                                                className="rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100"
                                            >
                                                Feedback & Acknowledge
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {/* KPI Breakdown Table */}
                                <div className="mt-4 overflow-x-auto rounded-lg border border-slate-200">
                                    <table className="min-w-full divide-y divide-slate-200 text-xs">
                                        <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                            <tr>
                                                <th className="px-3 py-2.5">Indikator KPI</th>
                                                <th className="px-3 py-2.5">Bobot</th>
                                                <th className="px-3 py-2.5">Target Snapshot</th>
                                                <th className="px-3 py-2.5">Aktual</th>
                                                <th className="px-3 py-2.5">Pencapaian</th>
                                                <th className="px-3 py-2.5">Skor Terbobot</th>
                                                {a.status !== 'finalized' && (
                                                    <th className="px-3 py-2.5 text-right">Aksi</th>
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {a.kpis.map((k) => (
                                                <tr key={k.id}>
                                                    <td className="px-3 py-2.5">
                                                        <p className="font-medium text-slate-900">
                                                            <span className="mr-1 font-mono text-slate-500">
                                                                {k.kpi_code}
                                                            </span>
                                                            {k.kpi_name}
                                                        </p>
                                                        <p className="text-[11px] text-slate-500">
                                                            {polarityLabel(k.polarity)} • Satuan: {k.unit_label}
                                                        </p>
                                                        {k.progress_entries.length > 0 && (
                                                            <div className="mt-1 space-y-0.5 text-[11px] text-slate-500">
                                                                {k.progress_entries.slice(0, 2).map((pr) => (
                                                                    <div key={pr.id} className="flex items-center gap-2">
                                                                        <span>
                                                                            [{pr.recorded_at}] Aktual: {pr.progress_value}
                                                                            {pr.notes ? ` — ${pr.notes}` : ''}
                                                                        </span>
                                                                        {pr.evidence_file && (
                                                                            <a
                                                                                href={`/performance/kpi-progress/${pr.id}/download`}
                                                                                className="inline-flex items-center gap-0.5 text-sky-700 hover:underline"
                                                                            >
                                                                                <Download className="h-3 w-3" /> Bukti
                                                                            </a>
                                                                        )}
                                                                    </div>
                                                                ))}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5 font-medium">{k.weight_pct_snapshot}%</td>
                                                    <td className="px-3 py-2.5 font-medium text-slate-900">
                                                        {k.target_value_snapshot}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        {k.actual_value !== null ? k.actual_value : '—'}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        {k.achievement_pct !== null ? `${k.achievement_pct}%` : '—'}
                                                    </td>
                                                    <td className="px-3 py-2.5 font-semibold text-slate-900">
                                                        {k.weighted_score !== null ? k.weighted_score : '—'}
                                                    </td>
                                                    {a.status !== 'finalized' && (
                                                        <td className="px-3 py-2.5 text-right">
                                                            <button
                                                                type="button"
                                                                onClick={() => setProgressKpiId(k.id)}
                                                                className="rounded-lg bg-slate-900 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-slate-800"
                                                            >
                                                                + Catat Progres
                                                            </button>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {(a.manager_feedback || a.employee_feedback || a.acknowledged_at) && (
                                    <div className="mt-3 grid gap-2 rounded-lg bg-slate-50 p-3 text-xs sm:grid-cols-2">
                                        {a.manager_feedback && (
                                            <div>
                                                <p className="font-semibold text-slate-700">Feedback Atasan:</p>
                                                <p className="text-slate-600">{a.manager_feedback}</p>
                                            </div>
                                        )}
                                        {(a.employee_feedback || a.acknowledged_at) && (
                                            <div>
                                                <p className="font-semibold text-slate-700">
                                                    Tanggapan Karyawan {a.acknowledged_at ? `(Ack: ${a.acknowledged_at})` : ''}:
                                                </p>
                                                <p className="text-slate-600">{a.employee_feedback ?? 'Disetujui'}</p>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* TAB 2: KPI TEMPLATES (100% WEIGHT TRIGGER) & TARGET OVERRIDES */}
            {tab === 'templates' && (
                <div className="space-y-6">
                    {abilities.canManage && (
                        <form
                            onSubmit={handleCreateTemplate}
                            className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="text-sm font-semibold text-slate-900">
                                Buat Template KPI Jabatan (Draft → Wajib Total Bobot 100.00% Saat Aktivasi)
                            </h2>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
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
                                    <label className="text-xs font-medium text-slate-600">Jabatan (Position)</label>
                                    <select
                                        value={tplForm.data.position_id}
                                        onChange={(e) => tplForm.setData('position_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        {positions.map((pos) => (
                                            <option key={pos.id} value={pos.id}>
                                                {pos.code} — {pos.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Nama Template</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Template KPI HR Generalist 2026"
                                        value={tplForm.data.name}
                                        onChange={(e) => tplForm.setData('name', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Berlaku Mulai</label>
                                    <input
                                        type="date"
                                        required
                                        value={tplForm.data.effective_from}
                                        onChange={(e) => tplForm.setData('effective_from', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>
                            <div className="mt-4 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={tplForm.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Buat Draft Template
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Inline Add Template Item */}
                    {itemTemplateId && (
                        <form
                            onSubmit={handleAddTemplateItem}
                            className="rounded-xl border border-sky-200 bg-sky-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-sky-900">
                                    Tambah Indikator KPI ke Template #{itemTemplateId}
                                </h3>
                                <button type="button" onClick={() => setItemTemplateId(null)} className="text-xs text-slate-500">
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-700">Katalog KPI</label>
                                    <select
                                        value={itemForm.data.kpi_definition_id}
                                        onChange={(e) => itemForm.setData('kpi_definition_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        {kpiDefinitions.map((d) => (
                                            <option key={d.id} value={d.id}>
                                                {d.code} — {d.name} ({d.polarity})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Target Default</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        required
                                        value={itemForm.data.default_target}
                                        onChange={(e) => itemForm.setData('default_target', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Bobot (%)</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        max="100"
                                        required
                                        value={itemForm.data.weight_pct}
                                        onChange={(e) => itemForm.setData('weight_pct', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>
                            <div className="mt-3 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={itemForm.processing}
                                    className="rounded-lg bg-sky-700 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-800"
                                >
                                    Tambahkan Item
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Inline Target Override Form */}
                    {overrideItemId && (
                        <form
                            onSubmit={handleAddOverride}
                            className="rounded-xl border border-amber-200 bg-amber-50/70 p-5"
                        >
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-amber-900">
                                    Tambah Target Override (Cabang / Departemen) — Item #{overrideItemId}
                                </h3>
                                <button type="button" onClick={() => setOverrideItemId(null)} className="text-xs text-slate-500">
                                    Batal
                                </button>
                            </div>
                            <div className="mt-3 grid gap-3 sm:grid-cols-4">
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Cabang</label>
                                    <select
                                        value={overrideForm.data.branch_id}
                                        onChange={(e) => overrideForm.setData('branch_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        <option value="">— Opsional —</option>
                                        {branches.map((b) => (
                                            <option key={b.id} value={b.id}>
                                                {b.code} — {b.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Departemen</label>
                                    <select
                                        value={overrideForm.data.department_id}
                                        onChange={(e) => overrideForm.setData('department_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    >
                                        <option value="">— Opsional —</option>
                                        {departments.map((d) => (
                                            <option key={d.id} value={d.id}>
                                                {d.code} — {d.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Nilai Target Override</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        required
                                        value={overrideForm.data.override_target}
                                        onChange={(e) => overrideForm.setData('override_target', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-700">Berlaku Mulai</label>
                                    <input
                                        type="date"
                                        required
                                        value={overrideForm.data.effective_from}
                                        onChange={(e) => overrideForm.setData('effective_from', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                                    />
                                </div>
                            </div>
                            <div className="mt-3 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={overrideForm.processing}
                                    className="rounded-lg bg-amber-700 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-800"
                                >
                                    Simpan Override
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Template Cards */}
                    <div className="space-y-4">
                        {kpiTemplates.map((tpl) => (
                            <div key={tpl.id} className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <h3 className="text-sm font-semibold text-slate-900">{tpl.name}</h3>
                                            <span
                                                className={`rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${badgeCls(
                                                    tpl.status
                                                )}`}
                                            >
                                                {tpl.status}
                                            </span>
                                            <span
                                                className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                    tpl.total_weight === 100
                                                        ? 'bg-emerald-50 text-emerald-700'
                                                        : 'bg-amber-50 text-amber-700'
                                                }`}
                                            >
                                                Total Bobot: {tpl.total_weight.toFixed(2)}%
                                            </span>
                                        </div>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            Jabatan: {tpl.position_name} ({tpl.position_code}) • Efektif: {tpl.effective_from}
                                        </p>
                                    </div>
                                    {abilities.canManage && tpl.status === 'draft' && (
                                        <div className="flex gap-2">
                                            <button
                                                type="button"
                                                onClick={() => setItemTemplateId(tpl.id)}
                                                className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                            >
                                                + Tambah Item
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.patch(
                                                        `/performance/kpi-templates/${tpl.id}/activate`,
                                                        {},
                                                        { preserveScroll: true }
                                                    )
                                                }
                                                className="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
                                            >
                                                Aktifkan Template (100%)
                                            </button>
                                        </div>
                                    )}
                                </div>

                                <div className="mt-3 divide-y divide-slate-100 rounded-lg border border-slate-200 text-xs">
                                    {tpl.items.length === 0 && (
                                        <p className="p-3 text-slate-400">Belum ada indikator KPI dalam template ini.</p>
                                    )}
                                    {tpl.items.map((item) => (
                                        <div key={item.id} className="flex flex-wrap items-center justify-between gap-2 p-3">
                                            <div>
                                                <p className="font-medium text-slate-900">
                                                    <span className="mr-1 font-mono text-slate-500">{item.kpi_code}</span>
                                                    {item.kpi_name}
                                                </p>
                                                <p className="text-slate-500">
                                                    Target Default: <strong>{item.default_target}</strong> • Bobot:{' '}
                                                    <strong>{item.weight_pct}%</strong> • {polarityLabel(item.polarity)}
                                                </p>
                                                {item.overrides.length > 0 && (
                                                    <div className="mt-1 flex flex-wrap gap-1.5">
                                                        {item.overrides.map((ov) => (
                                                            <span
                                                                key={ov.id}
                                                                className="rounded bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800 ring-1 ring-amber-200"
                                                            >
                                                                Override{' '}
                                                                {[ov.branch_name, ov.department_name]
                                                                    .filter(Boolean)
                                                                    .join(' / ')}
                                                                : {ov.override_target}
                                                            </span>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                            {abilities.canManage && (
                                                <div className="flex items-center gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => setOverrideItemId(item.id)}
                                                        className="rounded border border-amber-300 bg-amber-50 px-2.5 py-1 text-[11px] font-medium text-amber-800 hover:bg-amber-100"
                                                    >
                                                        + Override Target
                                                    </button>
                                                    {tpl.status === 'draft' && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                router.delete(`/performance/kpi-template-items/${item.id}`, {
                                                                    preserveScroll: true,
                                                                })
                                                            }
                                                            className="rounded p-1 text-rose-600 hover:bg-rose-50"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* TAB 3: SETUP (REVIEW CYCLES, RATING SCALES, KPI DEFINITIONS) */}
            {tab === 'setup' && (
                <div className="space-y-6">
                    {abilities.canManage && (
                        <div className="grid gap-5 lg:grid-cols-3">
                            {/* Review Cycle Form */}
                            <form
                                onSubmit={handleCreateCycle}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-3"
                            >
                                <h3 className="text-sm font-semibold text-slate-900">Tambah Siklus Review</h3>
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode (REV-2026-Q3)"
                                    value={cycleForm.data.code}
                                    onChange={(e) => cycleForm.setData('code', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Siklus"
                                    value={cycleForm.data.name}
                                    onChange={(e) => cycleForm.setData('name', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <select
                                    value={cycleForm.data.cycle_type}
                                    onChange={(e) => cycleForm.setData('cycle_type', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="annual">Tahunan (Annual)</option>
                                    <option value="mid_year">Tengah Tahun (Mid-Year)</option>
                                    <option value="quarterly">Kuartalan (Quarterly)</option>
                                    <option value="probation">Probation</option>
                                </select>
                                <div className="grid grid-cols-2 gap-2">
                                    <input
                                        type="date"
                                        required
                                        value={cycleForm.data.period_start_date}
                                        onChange={(e) => cycleForm.setData('period_start_date', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        required
                                        value={cycleForm.data.period_end_date}
                                        onChange={(e) => cycleForm.setData('period_end_date', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={cycleForm.processing}
                                    className="w-full rounded-lg bg-slate-900 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Siklus
                                </button>
                            </form>

                            {/* Rating Scale Form */}
                            <form
                                onSubmit={handleCreateScale}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-3"
                            >
                                <h3 className="text-sm font-semibold text-slate-900">Tambah Skala Rating</h3>
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode Grade (A+)"
                                    value={scaleForm.data.grade_code}
                                    onChange={(e) => scaleForm.setData('grade_code', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Label Indonesia"
                                    value={scaleForm.data.label_id}
                                    onChange={(e) => scaleForm.setData('label_id', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Label Inggris"
                                    value={scaleForm.data.label_en}
                                    onChange={(e) => scaleForm.setData('label_en', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <input
                                        type="number"
                                        step="0.01"
                                        placeholder="Min"
                                        value={scaleForm.data.min_score}
                                        onChange={(e) => scaleForm.setData('min_score', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <input
                                        type="number"
                                        step="0.01"
                                        placeholder="Max"
                                        value={scaleForm.data.max_score}
                                        onChange={(e) => scaleForm.setData('max_score', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    disabled={scaleForm.processing}
                                    className="w-full rounded-lg bg-slate-900 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Skala
                                </button>
                            </form>

                            {/* KPI Definition Form */}
                            <form
                                onSubmit={handleCreateDef}
                                className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-3"
                            >
                                <h3 className="text-sm font-semibold text-slate-900">Tambah Katalog KPI</h3>
                                <input
                                    type="text"
                                    required
                                    placeholder="Kode (KPI-SALES-REV)"
                                    value={defForm.data.code}
                                    onChange={(e) => defForm.setData('code', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <input
                                    type="text"
                                    required
                                    placeholder="Nama Indikator KPI"
                                    value={defForm.data.name}
                                    onChange={(e) => defForm.setData('name', e.target.value)}
                                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <select
                                        value={defForm.data.unit_id}
                                        onChange={(e) => defForm.setData('unit_id', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    >
                                        {units.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.label_id}
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        value={defForm.data.polarity}
                                        onChange={(e) => defForm.setData('polarity', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    >
                                        <option value="higher_better">Higher Better</option>
                                        <option value="lower_better">Lower Better</option>
                                        <option value="exact_target">Exact Target</option>
                                    </select>
                                </div>
                                <button
                                    type="submit"
                                    disabled={defForm.processing}
                                    className="w-full rounded-lg bg-slate-900 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan KPI
                                </button>
                            </form>
                        </div>
                    )}

                    {/* Reference Tables */}
                    <div className="grid gap-5 lg:grid-cols-2">
                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                            <div className="border-b border-slate-200 px-5 py-3">
                                <h3 className="text-sm font-semibold text-slate-900">Siklus Review ({reviewCycles.length})</h3>
                            </div>
                            <div className="divide-y divide-slate-100 text-xs">
                                {reviewCycles.map((rc) => (
                                    <div key={rc.id} className="flex items-center justify-between px-5 py-3">
                                        <div>
                                            <p className="font-medium text-slate-900">
                                                <span className="mr-1.5 font-mono text-slate-500">{rc.code}</span>
                                                {rc.name}
                                            </p>
                                            <p className="text-slate-500">
                                                {rc.cycle_type} • {rc.period_start_date} s/d {rc.period_end_date} •{' '}
                                                {rc.appraisals_count} penilaian
                                            </p>
                                        </div>
                                        <span
                                            className={`rounded-full px-2.5 py-0.5 font-medium ring-1 ring-inset ${badgeCls(
                                                rc.status
                                            )}`}
                                        >
                                            {rc.status}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                            <div className="border-b border-slate-200 px-5 py-3">
                                <h3 className="text-sm font-semibold text-slate-900">Skala Rating ({ratingScales.length})</h3>
                            </div>
                            <div className="divide-y divide-slate-100 text-xs">
                                {ratingScales.map((rs) => (
                                    <div key={rs.id} className="flex items-center justify-between px-5 py-3">
                                        <div>
                                            <span className="mr-2 inline-flex h-6 w-6 items-center justify-center rounded-md bg-slate-900 font-bold text-white">
                                                {rs.grade_code}
                                            </span>
                                            <span className="font-medium text-slate-900">{rs.label_id}</span>
                                        </div>
                                        <span className="font-mono text-slate-600">
                                            {rs.min_score} – {rs.max_score}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Katalog Indikator KPI ({kpiDefinitions.length})
                            </h3>
                        </div>
                        <div className="divide-y divide-slate-100 text-xs">
                            {kpiDefinitions.map((d) => (
                                <div key={d.id} className="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                                    <div>
                                        <p className="font-medium text-slate-900">
                                            <Target className="mr-1.5 inline h-3.5 w-3.5 text-slate-500" />
                                            <span className="mr-1 font-mono text-slate-500">{d.code}</span>
                                            {d.name}
                                        </p>
                                        {d.description && <p className="mt-0.5 text-slate-500">{d.description}</p>}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span className="rounded bg-slate-100 px-2 py-0.5 text-slate-700">{d.unit_label}</span>
                                        <span className="inline-flex items-center gap-1 rounded bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700">
                                            <CheckCircle2 className="h-3 w-3" /> {polarityLabel(d.polarity)}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
