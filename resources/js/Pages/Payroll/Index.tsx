import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Banknote,
    Calculator,
    CreditCard,
    Download,
    FileSpreadsheet,
    HeartPulse,
    Landmark,
    Lock,
    Play,
    ReceiptText,
    ShieldCheck,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { getTabFromUrl } from '@/lib/urlTab';

interface PayslipItemRow {
    id: number;
    item_code: string;
    item_name: string;
    item_type: string;
    amount: number;
    is_taxable: boolean;
    is_non_cash: boolean;
    is_employer_paid: boolean;
}

interface PayslipCard {
    public_id: string;
    employee_name: string | null;
    employee_number: string | null;
    tax_method: string;
    ptkp_code: string | null;
    gross_earnings: number;
    total_non_cash_benefits: number;
    total_employer_contributions: number;
    total_deductions: number;
    pph21_amount: number;
    net_take_home_pay: number;
    is_locked: boolean;
    ter_rate: number | null;
    ter_category: string | null;
    items: PayslipItemRow[];
}

interface BpjsProgramRow {
    code: string;
    name: string;
    agency: string;
    has_risk_tier: boolean;
}

interface BpjsRateRow {
    id: number;
    bpjs_program_code: string;
    risk_level: number | null;
    employer_rate: number;
    employee_rate: number;
    wage_cap_amount: number | null;
    wage_floor_amount: number | null;
    effective_from: string | null;
    effective_to: string | null;
    regulation_ref: string | null;
}

interface BpjsReportRow {
    employee_number: string;
    employee_name: string;
    jkn_co: number;
    jkn_emp: number;
    jht_co: number;
    jht_emp: number;
    jp_co: number;
    jp_emp: number;
    jkk_co: number;
    jkm_co: number;
    kesehatan_total: number;
    ketenagakerjaan_total: number;
    total_co: number;
    total_emp: number;
    grand_total: number;
}

interface PayrollProps {
    activeTab: PayTab;
    permissions: {
        canManage: boolean;
        canFinalize: boolean;
        canManageLoans: boolean;
    };
    companies: { id: number; code: string; name: string }[];
    banks: { id: number; code: string; name: string }[];
    activeEmployees: {
        employment_period_id: number;
        company_id: number;
        employee_number: string;
        full_name: string;
    }[];
    salaryComponents: {
        id: number;
        code: string;
        name: string;
        component_type: string;
        is_fixed_wage: boolean;
        is_taxable: boolean;
        is_non_cash: boolean;
    }[];
    activeSalaries: {
        id: number;
        employment_period_id: number;
        employee_name: string | null;
        employee_number: string | null;
        effective_from: string;
        change_reason: string | null;
        total_fixed: number;
        total_package: number;
        components: { code: string; name: string; amount: number; is_non_cash: boolean }[];
    }[];
    payrollPeriods: {
        id: number;
        period_year: number;
        period_month: number;
        attendance_start_date: string;
        attendance_end_date: string;
        status: string;
        company?: { code: string; name: string };
    }[];
    payrollRuns: {
        id: number;
        public_id: string;
        run_code: string;
        run_type: string;
        pay_date: string;
        status: string;
        payslips_count: number;
        period_label: string;
    }[];
    selectedRunPublicId: string;
    payslips: PayslipCard[];
    loans: {
        id: number;
        loan_number: string;
        employee_name: string | null;
        employee_number: string | null;
        principal_amount: number;
        total_payable: number;
        remaining_balance: number;
        tenor_months: number;
        start_deduction_month: string;
        status: string;
        paid_installments: number;
    }[];
    pph21Annuals: {
        id: number;
        tax_year: number;
        employee_name: string | null;
        employee_number: string | null;
        bukti_potong_number: string | null;
        months_worked: number;
        annual_gross_income: number;
        biaya_jabatan: number;
        annual_jht_jp_employee: number;
        ptkp_amount_snapshot: number;
        pkp_rounded: number;
        annual_pph21_due: number;
        pph21_withheld_jan_nov: number;
        pph21_final_period_adjustment: number;
    }[];
    paymentBatches: {
        public_id: string;
        batch_number: string;
        run_code: string | null;
        total_amount: number;
        total_items: number;
        status: string;
        download_url: string | null;
    }[];
    bpjsPrograms: BpjsProgramRow[];
    bpjsRates: BpjsRateRow[];
    bpjsReport: {
        summary: {
            kesehatan_co: number;
            kesehatan_emp: number;
            kesehatan_total: number;
            ketenagakerjaan_co: number;
            ketenagakerjaan_emp: number;
            ketenagakerjaan_total: number;
            grand_total: number;
        };
        rows: BpjsReportRow[];
    };
    complianceStats: {
        terRatesCount: number;
        bpjsRatesCount: number;
        alphaDeductionEnabled: boolean;
        alphaWorkingDaysDivisor: number;
    };
}

type PayTab = 'runs' | 'bpjs' | 'packages' | 'loans' | 'tax_1721' | 'batches';

const PAY_TABS: readonly PayTab[] = ['runs', 'bpjs', 'packages', 'loans', 'tax_1721', 'batches'];

const PAY_TAB_LABELS: Record<PayTab, string> = {
    runs: 'Payroll Runs & Slip',
    bpjs: 'BPJS Tarif & Laporan',
    packages: 'Paket Gaji & Natura',
    loans: 'Pinjaman Karyawan',
    tax_1721: 'PPh 21 & 1721-A1',
    batches: 'Bank Transfer Batch',
};

const formatRp = (val: number) => 'Rp ' + Math.round(val).toLocaleString('id-ID');

export default function PayrollIndex({
    activeTab,
    permissions,
    companies,
    banks,
    activeEmployees,
    salaryComponents,
    activeSalaries,
    payrollPeriods,
    payrollRuns,
    selectedRunPublicId,
    payslips,
    loans,
    pph21Annuals,
    paymentBatches,
    bpjsPrograms,
    bpjsRates,
    bpjsReport,
    complianceStats,
}: PayrollProps) {
    const page = usePage();
    const tab = getTabFromUrl<PayTab>(page.url, PAY_TABS, activeTab ?? 'runs');
    const [expandedSlip, setExpandedSlip] = useState<string | null>(null);

    const now = new Date();
    const defaultCompanyId = companies[0]?.id ? String(companies[0].id) : '';
    const defaultEmpId = activeEmployees[0]?.employment_period_id
        ? String(activeEmployees[0].employment_period_id)
        : '';

    const activeRun = payrollRuns.find((r) => r.public_id === selectedRunPublicId) ?? null;

    const editableComponents = salaryComponents.filter((c) =>
        ['BASIC', 'ALLOW_POS', 'ALLOW_TRANS', 'ALLOW_MEAL', 'NATURA_CAR'].includes(c.code)
    );

    const [pkgAmounts, setPkgAmounts] = useState<Record<number, string>>({});

    const pkgForm = useForm({
        employment_period_id: defaultEmpId,
        effective_from: now.toISOString().slice(0, 10),
        change_reason: 'Penetapan paket gaji',
    });

    const periodForm = useForm({
        company_id: defaultCompanyId,
        period_year: now.getFullYear(),
        period_month: now.getMonth() + 1,
        attendance_start_date: `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`,
        attendance_end_date: now.toISOString().slice(0, 10),
    });

    const runForm = useForm({
        payroll_period_id: payrollPeriods[0]?.id ? String(payrollPeriods[0].id) : '',
        run_code: `REG-${now.getFullYear()}${String(now.getMonth() + 1).padStart(2, '0')}`,
        run_type: 'regular',
        pay_date: now.toISOString().slice(0, 10),
        notes: '',
    });

    const loanForm = useForm({
        employment_period_id: defaultEmpId,
        principal_amount: '6000000',
        interest_rate: '0',
        tenor_months: 6,
        start_deduction_month: `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`,
    });

    const annualTaxForm = useForm({
        employment_period_id: defaultEmpId,
        tax_year: now.getFullYear(),
    });

    const submitSalaryPackage = (e: FormEvent) => {
        e.preventDefault();
        const components = Object.entries(pkgAmounts)
            .filter(([, amt]) => Number(amt) > 0)
            .map(([id, amt]) => ({
                salary_component_id: Number(id),
                amount: Number(amt),
            }));

        router.post(
            '/payroll/salary-packages',
            {
                ...pkgForm.data,
                components,
            },
            {
                preserveScroll: true,
                onSuccess: () => setPkgAmounts({}),
            }
        );
    };

    const bpjsRateForm = useForm({
        bpjs_program_code: 'JP',
        risk_level: '',
        employer_rate_pct: '2',
        employee_rate_pct: '1',
        wage_cap_amount: '',
        wage_floor_amount: '',
        effective_from: now.toISOString().slice(0, 10),
        regulation_ref: '',
    });

    return (
        <AppLayout title="Payroll & PPh 21" subtitle={PAY_TAB_LABELS[tab]}>
            <Head title={`Payroll & PPh 21 - ${PAY_TAB_LABELS[tab]}`} />

            {/* Compliance Banner */}
            <div className="mb-5 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-3 text-xs text-emerald-900">
                <span className="flex items-center gap-2 font-medium">
                    <ShieldCheck className="h-4 w-4 text-emerald-700" />
                    Mesin Pajak & BPJS Aktif: PP 58/2023 ({complianceStats.terRatesCount} Lapisan
                    TER A/B/C) · BPJS 5-Tier JKK ({complianceStats.bpjsRatesCount} Tarif) · UU HPP
                    1721-A1 · Potongan Alpha Otomatis:{' '}
                    <strong>
                        {complianceStats.alphaDeductionEnabled
                            ? `Aktif (1/${complianceStats.alphaWorkingDaysDivisor})`
                            : 'Nonaktif'}
                    </strong>
                </span>
                <span className="font-mono text-[11px] text-emerald-700">
                    Audit Akses Gaji Aktif (access_logs)
                </span>
            </div>

            {/* TAB 1: PAYROLL RUNS & PAYSLIPS */}
            {tab === 'runs' && (
                <div className="space-y-6">
                    {permissions.canManage && (
                        <div className="grid gap-5 lg:grid-cols-2">
                            <form
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    periodForm.post('/payroll/periods', { preserveScroll: true });
                                }}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                    1. Buka Periode Payroll Bulanan
                                </h2>
                                <div className="grid gap-2.5 sm:grid-cols-3">
                                    <select
                                        value={periodForm.data.company_id}
                                        onChange={(e) =>
                                            periodForm.setData('company_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {companies.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.code} — {c.name}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="number"
                                        required
                                        value={periodForm.data.period_year}
                                        onChange={(e) =>
                                            periodForm.setData(
                                                'period_year',
                                                Number(e.target.value)
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="number"
                                        min={1}
                                        max={12}
                                        required
                                        value={periodForm.data.period_month}
                                        onChange={(e) =>
                                            periodForm.setData(
                                                'period_month',
                                                Number(e.target.value)
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        required
                                        value={periodForm.data.attendance_start_date}
                                        onChange={(e) =>
                                            periodForm.setData(
                                                'attendance_start_date',
                                                e.target.value
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        required
                                        value={periodForm.data.attendance_end_date}
                                        onChange={(e) =>
                                            periodForm.setData(
                                                'attendance_end_date',
                                                e.target.value
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                                    >
                                        Buka Periode
                                    </button>
                                </div>
                                {periodForm.errors.period_month && (
                                    <p className="mt-1.5 text-xs text-rose-600">
                                        {periodForm.errors.period_month}
                                    </p>
                                )}
                            </form>

                            <form
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    runForm.post('/payroll/runs', { preserveScroll: true });
                                }}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                    2. Buat Batch Payroll (Multi-Batch: Regular / THR / Bonus)
                                </h2>
                                <div className="grid gap-2.5 sm:grid-cols-2">
                                    <select
                                        required
                                        value={runForm.data.payroll_period_id}
                                        onChange={(e) =>
                                            runForm.setData('payroll_period_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        <option value="">Pilih Periode...</option>
                                        {payrollPeriods.map((pp) => (
                                            <option key={pp.id} value={pp.id}>
                                                {pp.period_year}-{String(pp.period_month).padStart(2, '0')}{' '}
                                                ({pp.company?.code})
                                            </option>
                                        ))}
                                    </select>
                                    <select
                                        value={runForm.data.run_type}
                                        onChange={(e) => runForm.setData('run_type', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        <option value="regular">Regular Bulanan</option>
                                        <option value="thr">THR</option>
                                        <option value="bonus">Bonus</option>
                                        <option value="off_cycle">Off-Cycle</option>
                                        <option value="final_settlement">Final Settlement</option>
                                    </select>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Kode Batch (mis. REG-202612)"
                                        value={runForm.data.run_code}
                                        onChange={(e) => runForm.setData('run_code', e.target.value)}
                                        className="rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                    />
                                    <div className="flex gap-2">
                                        <input
                                            type="date"
                                            required
                                            value={runForm.data.pay_date}
                                            onChange={(e) =>
                                                runForm.setData('pay_date', e.target.value)
                                            }
                                            className="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                        />
                                        <button
                                            type="submit"
                                            className="shrink-0 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white"
                                        >
                                            Buat Run
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    )}

                    {/* Run Selector & Actions */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-xs font-semibold text-slate-600">
                                    Pilih Batch:
                                </span>
                                <select
                                    value={selectedRunPublicId}
                                    onChange={(e) =>
                                        router.get(
                                            '/payroll',
                                            { run: e.target.value },
                                            { preserveState: true, replace: true }
                                        )
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                                >
                                    {payrollRuns.length === 0 && (
                                        <option value="">Belum ada batch</option>
                                    )}
                                    {payrollRuns.map((r) => (
                                        <option key={r.public_id} value={r.public_id}>
                                            {r.run_code} [{r.run_type}] · {r.period_label} ·{' '}
                                            {r.status.toUpperCase()} ({r.payslips_count} slip)
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {activeRun && (
                                <div className="flex flex-wrap items-center gap-2">
                                    {permissions.canManage &&
                                        ['draft', 'calculated'].includes(activeRun.status) && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.post(
                                                        `/payroll/runs/${activeRun.public_id}/calculate`,
                                                        {},
                                                        { preserveScroll: true }
                                                    )
                                                }
                                                className="inline-flex items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-sky-700"
                                            >
                                                <Play className="h-3.5 w-3.5" /> Hitung Payroll
                                            </button>
                                        )}
                                    {permissions.canFinalize &&
                                        activeRun.status === 'calculated' && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.post(
                                                        `/payroll/runs/${activeRun.public_id}/finalize`,
                                                        {},
                                                        { preserveScroll: true }
                                                    )
                                                }
                                                className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                            >
                                                <Lock className="h-3.5 w-3.5" /> Finalisasi & Kunci
                                            </button>
                                        )}
                                    {permissions.canManage && activeRun.status === 'finalized' && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    `/payroll/runs/${activeRun.public_id}/payment-batch`,
                                                    { source_bank_id: banks[0]?.id ?? null },
                                                    { preserveScroll: true }
                                                )
                                            }
                                            className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                                        >
                                            <Landmark className="h-3.5 w-3.5" /> Ekspor Bank Batch
                                            CSV
                                        </button>
                                    )}
                                </div>
                            )}
                        </div>

                        {payslips.length === 0 ? (
                            <p className="py-8 text-center text-xs text-slate-500">
                                Belum ada slip gaji pada batch ini. Pastikan karyawan sudah memiliki
                                Paket Gaji lalu klik &ldquo;Hitung Payroll&rdquo;.
                            </p>
                        ) : (
                            <div className="space-y-3">
                                {payslips.map((slip) => (
                                    <div
                                        key={slip.public_id}
                                        className="rounded-xl border border-slate-200 p-4 text-xs"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-semibold text-slate-900">
                                                        {slip.employee_name}
                                                    </span>
                                                    <span className="font-mono text-slate-500">
                                                        {slip.employee_number}
                                                    </span>
                                                    <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] uppercase text-slate-700">
                                                        {slip.tax_method} · PTKP {slip.ptkp_code} ·
                                                        TER {slip.ter_category} (
                                                        {((slip.ter_rate ?? 0) * 100).toFixed(2)}%)
                                                    </span>
                                                    {slip.is_locked && (
                                                        <span className="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700">
                                                            Terkunci
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="mt-1 text-slate-600">
                                                    Gross Tunai:{' '}
                                                    <strong>{formatRp(slip.gross_earnings)}</strong>{' '}
                                                    · Potongan:{' '}
                                                    <strong className="text-rose-700">
                                                        {formatRp(slip.total_deductions)}
                                                    </strong>{' '}
                                                    (PPh 21: {formatRp(slip.pph21_amount)}) · BPJS
                                                    Perusahaan:{' '}
                                                    {formatRp(slip.total_employer_contributions)}
                                                    {slip.total_non_cash_benefits > 0 &&
                                                        ` · Natura PMK 66: ${formatRp(slip.total_non_cash_benefits)}`}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="text-[11px] text-slate-500">
                                                    Take-Home Pay
                                                </p>
                                                <p className="font-mono text-base font-bold text-emerald-700">
                                                    {formatRp(slip.net_take_home_pay)}
                                                </p>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setExpandedSlip(
                                                            expandedSlip === slip.public_id
                                                                ? null
                                                                : slip.public_id
                                                        )
                                                    }
                                                    className="mt-0.5 text-[11px] font-medium text-sky-700 hover:underline"
                                                >
                                                    {expandedSlip === slip.public_id
                                                        ? 'Tutup Rincian'
                                                        : 'Lihat Rincian Item'}
                                                </button>
                                            </div>
                                        </div>

                                        {expandedSlip === slip.public_id && (
                                            <div className="mt-3 border-t border-slate-100 pt-3">
                                                <table className="w-full text-left text-[11px]">
                                                    <thead>
                                                        <tr className="text-slate-400">
                                                            <th className="pb-1">Kode</th>
                                                            <th className="pb-1">Komponen</th>
                                                            <th className="pb-1">Tipe</th>
                                                            <th className="pb-1 text-right">
                                                                Nominal
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-100">
                                                        {slip.items.map((it) => (
                                                            <tr key={it.id}>
                                                                <td className="py-1 font-mono text-slate-600">
                                                                    {it.item_code}
                                                                </td>
                                                                <td className="py-1 text-slate-800">
                                                                    {it.item_name}
                                                                    {it.is_non_cash && (
                                                                        <span className="ml-1 rounded bg-purple-50 px-1 text-[10px] text-purple-700">
                                                                            Non-Cash Natura
                                                                        </span>
                                                                    )}
                                                                </td>
                                                                <td className="py-1 text-slate-500">
                                                                    {it.item_type}
                                                                </td>
                                                                <td className="py-1 text-right font-mono font-medium">
                                                                    {formatRp(it.amount)}
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* TAB 2: SALARY PACKAGES */}
            {tab === 'packages' && (
                <div className="space-y-6">
                    {permissions.canManage && (
                        <form
                            onSubmit={submitSalaryPackage}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Tetapkan Paket Gaji Effective-Dated (Header + Komponen & Natura PMK
                                66)
                            </h2>
                            <div className="mb-3 grid gap-3 sm:grid-cols-3">
                                <select
                                    required
                                    value={pkgForm.data.employment_period_id}
                                    onChange={(e) =>
                                        pkgForm.setData('employment_period_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Karyawan</option>
                                    {activeEmployees.map((emp) => (
                                        <option
                                            key={emp.employment_period_id}
                                            value={emp.employment_period_id}
                                        >
                                            {emp.employee_number} — {emp.full_name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="date"
                                    required
                                    value={pkgForm.data.effective_from}
                                    onChange={(e) =>
                                        pkgForm.setData('effective_from', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="text"
                                    placeholder="Alasan (Kenaikan tahunan / Promosi)"
                                    value={pkgForm.data.change_reason}
                                    onChange={(e) =>
                                        pkgForm.setData('change_reason', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>
                            <div className="grid gap-3 sm:grid-cols-5">
                                {editableComponents.map((comp) => (
                                    <div key={comp.id}>
                                        <label className="block text-[11px] font-medium text-slate-600">
                                            {comp.name}
                                            {comp.is_non_cash ? ' (Non-Cash)' : ''}
                                        </label>
                                        <input
                                            type="number"
                                            min={0}
                                            placeholder="0"
                                            value={pkgAmounts[comp.id] ?? ''}
                                            onChange={(e) =>
                                                setPkgAmounts((prev) => ({
                                                    ...prev,
                                                    [comp.id]: e.target.value,
                                                }))
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 font-mono text-xs"
                                        />
                                    </div>
                                ))}
                            </div>
                            <button
                                type="submit"
                                className="mt-4 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white"
                            >
                                Simpan Paket Gaji
                            </button>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Paket Gaji Aktif ({activeSalaries.length})
                        </h2>
                        <div className="space-y-2.5 text-xs">
                            {activeSalaries.map((sal) => (
                                <div
                                    key={sal.id}
                                    className="rounded-xl border border-slate-200 p-3.5"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span className="font-semibold text-slate-900">
                                                {sal.employee_name}
                                            </span>{' '}
                                            <span className="font-mono text-slate-500">
                                                ({sal.employee_number})
                                            </span>
                                            <span className="ml-2 text-[11px] text-slate-500">
                                                Efektif {sal.effective_from}
                                            </span>
                                        </div>
                                        <div className="font-mono">
                                            Upah Tetap:{' '}
                                            <strong>{formatRp(sal.total_fixed)}</strong> · Total
                                            Paket:{' '}
                                            <strong className="text-emerald-700">
                                                {formatRp(sal.total_package)}
                                            </strong>
                                        </div>
                                    </div>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        {sal.components.map((c, idx) => (
                                            <span
                                                key={idx}
                                                className="rounded bg-slate-100 px-2 py-0.5 text-[11px] text-slate-700"
                                            >
                                                {c.name}: {formatRp(c.amount)}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: LOANS */}
            {tab === 'loans' && (
                <div className="space-y-6">
                    {permissions.canManageLoans && (
                        <form
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                loanForm.post('/payroll/loans', { preserveScroll: true });
                            }}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Catat Pinjaman Karyawan (Potong Otomatis via Payroll Bulanan)
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-5">
                                <select
                                    required
                                    value={loanForm.data.employment_period_id}
                                    onChange={(e) =>
                                        loanForm.setData('employment_period_id', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Karyawan</option>
                                    {activeEmployees.map((emp) => (
                                        <option
                                            key={emp.employment_period_id}
                                            value={emp.employment_period_id}
                                        >
                                            {emp.employee_number} — {emp.full_name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="number"
                                    min={100000}
                                    required
                                    placeholder="Pokok Pinjaman (Rp)"
                                    value={loanForm.data.principal_amount}
                                    onChange={(e) =>
                                        loanForm.setData('principal_amount', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                />
                                <input
                                    type="number"
                                    min={1}
                                    max={60}
                                    required
                                    placeholder="Tenor (bulan)"
                                    value={loanForm.data.tenor_months}
                                    onChange={(e) =>
                                        loanForm.setData('tenor_months', Number(e.target.value))
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="date"
                                    required
                                    value={loanForm.data.start_deduction_month}
                                    onChange={(e) =>
                                        loanForm.setData('start_deduction_month', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <button
                                    type="submit"
                                    className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                                >
                                    Buat Pinjaman
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Daftar Pinjaman Karyawan ({loans.length})
                        </h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2">No. Pinjaman</th>
                                        <th className="pb-2">Karyawan</th>
                                        <th className="pb-2 text-right">Total Pinjaman</th>
                                        <th className="pb-2 text-right">Sisa Saldo</th>
                                        <th className="pb-2 text-center">Cicilan</th>
                                        <th className="pb-2 text-right">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {loans.map((l) => (
                                        <tr key={l.id}>
                                            <td className="py-2.5 font-mono font-semibold">
                                                {l.loan_number}
                                            </td>
                                            <td className="py-2.5">
                                                {l.employee_name} ({l.employee_number})
                                            </td>
                                            <td className="py-2.5 text-right font-mono">
                                                {formatRp(l.total_payable)}
                                            </td>
                                            <td className="py-2.5 text-right font-mono font-semibold text-amber-700">
                                                {formatRp(l.remaining_balance)}
                                            </td>
                                            <td className="py-2.5 text-center font-mono">
                                                {l.paid_installments}/{l.tenor_months}
                                            </td>
                                            <td className="py-2.5 text-right uppercase">
                                                {l.status}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 4: PPH 21 ANNUAL 1721-A1 */}
            {tab === 'tax_1721' && (
                <div className="space-y-6">
                    {permissions.canManage && (
                        <form
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                annualTaxForm.post('/payroll/annual-tax', { preserveScroll: true });
                            }}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Hitung Ulang Masa Pajak Terakhir (Bukti Potong 1721-A1 — UU HPP)
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <select
                                    required
                                    value={annualTaxForm.data.employment_period_id}
                                    onChange={(e) =>
                                        annualTaxForm.setData(
                                            'employment_period_id',
                                            e.target.value
                                        )
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Pilih Karyawan</option>
                                    {activeEmployees.map((emp) => (
                                        <option
                                            key={emp.employment_period_id}
                                            value={emp.employment_period_id}
                                        >
                                            {emp.employee_number} — {emp.full_name}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="number"
                                    required
                                    value={annualTaxForm.data.tax_year}
                                    onChange={(e) =>
                                        annualTaxForm.setData('tax_year', Number(e.target.value))
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <button
                                    type="submit"
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white"
                                >
                                    Generate 1721-A1
                                </button>
                            </div>
                        </form>
                    )}

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Rekap Bukti Potong 1721-A1 ({pph21Annuals.length})
                        </h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2">No. Bukti Potong</th>
                                        <th className="pb-2">Karyawan</th>
                                        <th className="pb-2 text-right">Bruto Setahun</th>
                                        <th className="pb-2 text-right">PKP Dibulatkan</th>
                                        <th className="pb-2 text-right">PPh 21 Terutang</th>
                                        <th className="pb-2 text-right">Penyesuaian Des</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {pph21Annuals.map((a) => (
                                        <tr key={a.id}>
                                            <td className="py-2.5 font-mono font-semibold">
                                                {a.bukti_potong_number}
                                            </td>
                                            <td className="py-2.5">
                                                {a.employee_name} ({a.months_worked} bln)
                                            </td>
                                            <td className="py-2.5 text-right font-mono">
                                                {formatRp(a.annual_gross_income)}
                                            </td>
                                            <td className="py-2.5 text-right font-mono">
                                                {formatRp(a.pkp_rounded)}
                                            </td>
                                            <td className="py-2.5 text-right font-mono font-semibold">
                                                {formatRp(a.annual_pph21_due)}
                                            </td>
                                            <td className="py-2.5 text-right font-mono font-semibold text-sky-700">
                                                {formatRp(a.pph21_final_period_adjustment)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 5: PAYMENT BATCHES */}
            {tab === 'batches' && (
                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <h2 className="mb-3 text-sm font-semibold text-slate-900">
                        Payment Batches — Bank Transfer Massal ({paymentBatches.length})
                    </h2>
                    {paymentBatches.length === 0 ? (
                        <p className="py-8 text-center text-xs text-slate-500">
                            Belum ada payment batch. Finalisasi payroll run lalu klik &ldquo;Ekspor
                            Bank Batch CSV&rdquo;.
                        </p>
                    ) : (
                        <div className="space-y-2.5 text-xs">
                            {paymentBatches.map((pb) => (
                                <div
                                    key={pb.public_id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3.5"
                                >
                                    <div>
                                        <p className="font-mono font-semibold text-slate-900">
                                            {pb.batch_number} ({pb.run_code})
                                        </p>
                                        <p className="text-slate-500">
                                            {pb.total_items} karyawan · Total:{' '}
                                            <strong className="text-emerald-700">
                                                {formatRp(pb.total_amount)}
                                            </strong>{' '}
                                            · Status: {pb.status}
                                        </p>
                                    </div>
                                    {pb.download_url && (
                                        <a
                                            href={pb.download_url}
                                            className="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-1.5 font-semibold text-white hover:bg-slate-800"
                                        >
                                            <Download className="h-3.5 w-3.5" /> Unduh CSV Bank
                                        </a>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {/* TAB 6: BPJS KESEHATAN & KETENAGAKERJAAN (TARIF, CAP & LAPORAN SETORAN) */}
            {tab === 'bpjs' && (
                <div className="space-y-6">
                    {/* Run Selector + Summary Cards */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-sm font-semibold text-slate-900">
                                    Rekap Laporan Setoran BPJS Bulanan
                                </h2>
                                <p className="text-xs text-slate-500">
                                    Perhitungan otomatis dari tarif efektif `bpjs_rates` + tingkat risiko JKK
                                    cabang/perusahaan, mengikuti status aktif kepesertaan `employee_bpjs`.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    value={selectedRunPublicId}
                                    onChange={(e) =>
                                        router.get(
                                            '/payroll',
                                            { run: e.target.value, tab: 'bpjs' },
                                            { preserveScroll: true }
                                        )
                                    }
                                    className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                >
                                    {payrollRuns.length === 0 && <option value="">Belum ada Payroll Run</option>}
                                    {payrollRuns.map((r) => (
                                        <option key={r.public_id} value={r.public_id}>
                                            {r.run_code} — {r.period_label} ({r.status})
                                        </option>
                                    ))}
                                </select>
                                {activeRun && (
                                    <>
                                        <a
                                            href={`/payroll/runs/${activeRun.public_id}/bpjs-export?agency=kesehatan`}
                                            className="inline-flex items-center gap-1 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                                        >
                                            <Download className="h-3.5 w-3.5" /> CSV e-Dabu (JKN)
                                        </a>
                                        <a
                                            href={`/payroll/runs/${activeRun.public_id}/bpjs-export?agency=ketenagakerjaan`}
                                            className="inline-flex items-center gap-1 rounded-lg border border-sky-300 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-800 hover:bg-sky-100"
                                        >
                                            <Download className="h-3.5 w-3.5" /> CSV SIPP (TK)
                                        </a>
                                        <a
                                            href={`/payroll/runs/${activeRun.public_id}/bpjs-export?agency=all`}
                                            className="inline-flex items-center gap-1 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                                        >
                                            <Download className="h-3.5 w-3.5" /> CSV Gabungan
                                        </a>
                                    </>
                                )}
                            </div>
                        </div>

                        <div className="mt-4 grid gap-4 sm:grid-cols-3">
                            <div className="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
                                <p className="text-xs font-semibold text-emerald-800">
                                    BPJS Kesehatan (JKN — e-Dabu)
                                </p>
                                <p className="mt-1 text-xl font-bold text-emerald-950">
                                    {formatRp(bpjsReport.summary.kesehatan_total)}
                                </p>
                                <p className="mt-1 text-[11px] text-emerald-700">
                                    Perusahaan: {formatRp(bpjsReport.summary.kesehatan_co)} · Karyawan:{' '}
                                    {formatRp(bpjsReport.summary.kesehatan_emp)}
                                </p>
                            </div>
                            <div className="rounded-xl border border-sky-200 bg-sky-50/60 p-4">
                                <p className="text-xs font-semibold text-sky-800">
                                    BPJS Ketenagakerjaan (JHT, JP, JKK, JKM — SIPP)
                                </p>
                                <p className="mt-1 text-xl font-bold text-sky-950">
                                    {formatRp(bpjsReport.summary.ketenagakerjaan_total)}
                                </p>
                                <p className="mt-1 text-[11px] text-sky-700">
                                    Perusahaan: {formatRp(bpjsReport.summary.ketenagakerjaan_co)} · Karyawan:{' '}
                                    {formatRp(bpjsReport.summary.ketenagakerjaan_emp)}
                                </p>
                            </div>
                            <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
                                <p className="text-xs font-semibold text-slate-700">
                                    Total Gabungan Setoran BPJS
                                </p>
                                <p className="mt-1 text-xl font-bold text-slate-900">
                                    {formatRp(bpjsReport.summary.grand_total)}
                                </p>
                                <p className="mt-1 text-[11px] text-slate-500">
                                    {bpjsReport.rows.length} karyawan pada run{' '}
                                    <strong>{activeRun?.run_code ?? '-'}</strong>
                                </p>
                            </div>
                        </div>

                        {/* Per-employee BPJS table */}
                        <div className="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                            <table className="min-w-full divide-y divide-slate-200 text-xs">
                                <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-3 py-2.5">Karyawan</th>
                                        <th className="px-3 py-2.5 text-right">JKN (Co / Emp)</th>
                                        <th className="px-3 py-2.5 text-right">JHT (Co / Emp)</th>
                                        <th className="px-3 py-2.5 text-right">JP (Co / Emp)</th>
                                        <th className="px-3 py-2.5 text-right">JKK / JKM (Co)</th>
                                        <th className="px-3 py-2.5 text-right">Total Co</th>
                                        <th className="px-3 py-2.5 text-right">Total Emp</th>
                                        <th className="px-3 py-2.5 text-right">Total Setor</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {bpjsReport.rows.length === 0 && (
                                        <tr>
                                            <td colSpan={8} className="px-4 py-6 text-center text-slate-400">
                                                Belum ada data slip gaji pada run ini. Jalankan &ldquo;Hitung / Simulasi
                                                Payroll&rdquo; di tab Payroll Runs untuk melihat rekap BPJS.
                                            </td>
                                        </tr>
                                    )}
                                    {bpjsReport.rows.map((r) => (
                                        <tr key={r.employee_number}>
                                            <td className="px-3 py-2.5">
                                                <p className="font-medium text-slate-900">{r.employee_name}</p>
                                                <p className="font-mono text-[11px] text-slate-500">
                                                    {r.employee_number}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono">
                                                {formatRp(r.jkn_co)} / {formatRp(r.jkn_emp)}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono">
                                                {formatRp(r.jht_co)} / {formatRp(r.jht_emp)}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono">
                                                {formatRp(r.jp_co)} / {formatRp(r.jp_emp)}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono">
                                                {formatRp(r.jkk_co)} / {formatRp(r.jkm_co)}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono text-sky-700">
                                                {formatRp(r.total_co)}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono text-rose-700">
                                                {formatRp(r.total_emp)}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-mono font-bold text-slate-900">
                                                {formatRp(r.grand_total)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {/* Add / Update Effective-Dated BPJS Rate & Wage Cap */}
                    {permissions.canManage && (
                        <form
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                bpjsRateForm.post('/payroll/bpjs-rates', {
                                    preserveScroll: true,
                                    onSuccess: () => bpjsRateForm.reset('wage_cap_amount', 'wage_floor_amount', 'regulation_ref'),
                                });
                            }}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h3 className="text-sm font-semibold text-slate-900">
                                Tambah / Perbarui Tarif & Batas Upah (Wage Cap) BPJS
                            </h3>
                            <p className="mt-0.5 text-xs text-slate-500">
                                Gunakan form ini saat pemerintah memperbarui batas upah tahunan (misal cap JP tiap
                                Maret) atau penyesuaian regulasi. Tarif lama yang masih terbuka akan otomatis ditutup
                                H-1 dari tanggal berlaku baru.
                            </p>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Program BPJS</label>
                                    <select
                                        value={bpjsRateForm.data.bpjs_program_code}
                                        onChange={(e) => bpjsRateForm.setData('bpjs_program_code', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {bpjsPrograms.map((p) => (
                                            <option key={p.code} value={p.code}>
                                                {p.code} — {p.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Tier Risiko (Khusus JKK 1–5)
                                    </label>
                                    <select
                                        disabled={bpjsRateForm.data.bpjs_program_code !== 'JKK'}
                                        value={bpjsRateForm.data.risk_level}
                                        onChange={(e) => bpjsRateForm.setData('risk_level', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs disabled:bg-slate-100"
                                    >
                                        <option value="">Tidak berlaku (non-JKK)</option>
                                        <option value="1">Tier 1 (Sangat Rendah — 0.24%)</option>
                                        <option value="2">Tier 2 (Rendah — 0.54%)</option>
                                        <option value="3">Tier 3 (Sedang — 0.89%)</option>
                                        <option value="4">Tier 4 (Tinggi — 1.27%)</option>
                                        <option value="5">Tier 5 (Sangat Tinggi — 1.74%)</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Tarif Perusahaan (%)
                                    </label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        value={bpjsRateForm.data.employer_rate_pct}
                                        onChange={(e) => bpjsRateForm.setData('employer_rate_pct', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Tarif Karyawan (%)
                                    </label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        value={bpjsRateForm.data.employee_rate_pct}
                                        onChange={(e) => bpjsRateForm.setData('employee_rate_pct', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Batas Atas Upah / Cap (IDR)
                                    </label>
                                    <input
                                        type="number"
                                        min="0"
                                        placeholder="Mis. 12000000 (JKN) / 10547400 (JP)"
                                        value={bpjsRateForm.data.wage_cap_amount}
                                        onChange={(e) => bpjsRateForm.setData('wage_cap_amount', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-slate-600">Berlaku Mulai</label>
                                    <input
                                        type="date"
                                        required
                                        value={bpjsRateForm.data.effective_from}
                                        onChange={(e) => bpjsRateForm.setData('effective_from', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="text-xs font-medium text-slate-600">
                                        Referensi Regulasi (Opsional)
                                    </label>
                                    <input
                                        type="text"
                                        placeholder="Mis. Surat Edaran BPJS TK Cap JP 2026"
                                        value={bpjsRateForm.data.regulation_ref}
                                        onChange={(e) => bpjsRateForm.setData('regulation_ref', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                            </div>
                            <div className="mt-4 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={bpjsRateForm.processing}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                >
                                    Simpan Tarif BPJS Baru
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Master BPJS Rates Reference Table */}
                    <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
                        <div className="border-b border-slate-200 px-5 py-3.5">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Master Tarif Efektif BPJS ({bpjsRates.length} Baris)
                            </h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-slate-200 text-xs">
                                <thead className="bg-slate-50 text-left font-semibold text-slate-600">
                                    <tr>
                                        <th className="px-4 py-2.5">Program</th>
                                        <th className="px-4 py-2.5">Tier JKK</th>
                                        <th className="px-4 py-2.5 text-right">Perusahaan</th>
                                        <th className="px-4 py-2.5 text-right">Karyawan</th>
                                        <th className="px-4 py-2.5 text-right">Wage Cap</th>
                                        <th className="px-4 py-2.5">Masa Berlaku</th>
                                        <th className="px-4 py-2.5">Regulasi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {bpjsRates.map((r) => (
                                        <tr key={r.id}>
                                            <td className="px-4 py-2.5 font-mono font-semibold text-slate-900">
                                                {r.bpjs_program_code}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                {r.risk_level ? `Tier ${r.risk_level}` : '—'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-mono">
                                                {(r.employer_rate * 100).toFixed(2)}%
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-mono">
                                                {(r.employee_rate * 100).toFixed(2)}%
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-mono">
                                                {r.wage_cap_amount ? formatRp(r.wage_cap_amount) : 'Tanpa Cap'}
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-600">
                                                {r.effective_from} s/d {r.effective_to ?? 'Aktif'}
                                            </td>
                                            <td className="px-4 py-2.5 text-slate-500">
                                                {r.regulation_ref ?? '—'}
                                            </td>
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
