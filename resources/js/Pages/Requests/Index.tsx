import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    CalendarCheck2,
    CheckCircle2,
    Clock,
    Download,
    Inbox,
    Plane,
    Receipt,
    XCircle,
} from 'lucide-react';
import { type FormEvent } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { getTabFromUrl } from '@/lib/urlTab';

interface RequestCard {
    public_id: string;
    request_number: string;
    request_type_code: string;
    status_code: string | null;
    status_label: string | null;
    employee_name: string | null;
    employee_number: string | null;
    submitted_at: string | null;
    summary: Record<string, any> | null;
    approvals: {
        id: number;
        step_order: number;
        decision: string;
        approver_email: string | null;
        comment: string | null;
    }[];
}

interface RequestsProps {
    permissions: {
        canApprove: boolean;
        canManageLeave: boolean;
        canManageOvertime: boolean;
        canManageReimb: boolean;
        canOverrideShortLeave: boolean;
    };
    myActivePeriodId: number | null;
    filters: { type: string; status: string };
    requests: RequestCard[];
    activeEmployees: {
        employment_period_id: number;
        company_id: number;
        employee_number: string;
        full_name: string;
    }[];
    leaveTypes: {
        id: number;
        code: string;
        label_id: string;
        partial_allowed: boolean;
        annual_entitlement_minutes: number;
        soft_limit_monthly_minutes: number | null;
        hard_limit_monthly_minutes: number | null;
    }[];
    leaveBalances: {
        id: number;
        employee_name: string | null;
        employee_number: string | null;
        leave_type_code: string | null;
        leave_type_label: string | null;
        period_year: number;
        expires_at: string | null;
        entitled_minutes: number;
        carried_over_minutes: number;
        reserved_minutes: number;
        used_minutes: number;
        balance_minutes: number;
    }[];
    overtimeRules: {
        id: number;
        hour_from: number;
        hour_to: number;
        multiplier: number;
        work_system?: { code: string };
        day_type?: { code: string; label_id: string };
    }[];
    overtimeRecords: {
        id: number;
        employee_name: string | null;
        employee_number: string | null;
        work_date: string;
        day_type_label: string | null;
        payable_minutes: number;
        hourly_wage_snapshot: number;
        calculated_amount: number;
        is_paid: boolean;
    }[];
    reimbursementTypes: {
        id: number;
        code: string;
        label_id: string;
        has_annual_limit: boolean;
        payout_method: string;
    }[];
    reimbursementBalances: {
        id: number;
        employee_name: string | null;
        employee_number: string | null;
        type_label: string | null;
        period_year: number;
        limit_amount: number;
        reserved_amount: number;
        used_amount: number;
        remaining_amount: number;
    }[];
    businessTrips: {
        id: number;
        employee_name: string | null;
        destination: string;
        trip_zone: string;
        start_date: string;
        end_date: string;
        per_diem_snapshot_total: number;
        cash_advance_amount: number;
        status: string;
    }[];
    shifts: { id: number; company_id: number; code: string; name: string }[];
    missingClockOuts: {
        id: number;
        employment_period_id: number;
        employee_name: string | null;
        employee_number: string | null;
        work_date: string | null;
        shift_code: string | null;
        clock_in_local: string | null;
    }[];
}

type HubTab = 'inbox' | 'correction' | 'leave' | 'overtime' | 'reimbursement' | 'others';

const REQUEST_TABS: readonly HubTab[] = [
    'inbox',
    'correction',
    'leave',
    'overtime',
    'reimbursement',
    'others',
];

const REQUEST_TAB_LABELS: Record<HubTab, string> = {
    inbox: 'Inbox Pengajuan',
    correction: 'Koreksi Absensi (Lupa Absen)',
    leave: 'Cuti & Cuti Jam (FIFO)',
    overtime: 'Lembur PP 35/2021',
    reimbursement: 'Reimbursement',
    others: 'WFH, Shift & Dinas',
};

const statusBadge: Record<string, string> = {
    PENDING: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    APPROVED: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    REJECTED: 'bg-rose-50 text-rose-700 ring-rose-600/20',
    CANCELLED: 'bg-slate-100 text-slate-600 ring-slate-500/20',
};

const formatRp = (val: number) => 'Rp ' + Math.round(val).toLocaleString('id-ID');

export default function RequestsIndex({
    permissions,
    myActivePeriodId,
    filters,
    requests,
    activeEmployees,
    leaveTypes,
    leaveBalances,
    overtimeRules,
    overtimeRecords,
    reimbursementTypes,
    reimbursementBalances,
    businessTrips,
    shifts,
    missingClockOuts,
}: RequestsProps) {
    const page = usePage();
    const tab = getTabFromUrl<HubTab>(page.url, REQUEST_TABS, 'inbox');

    const defaultPeriodId = myActivePeriodId
        ? String(myActivePeriodId)
        : activeEmployees[0]?.employment_period_id
          ? String(activeEmployees[0].employment_period_id)
          : '';
    const today = new Date().toISOString().slice(0, 10);

    const correctionForm = useForm({
        employment_period_id: defaultPeriodId,
        work_date: today,
        correction_mode: 'both' as 'missing_in' | 'missing_out' | 'both',
        requested_clock_in_time: '08:00',
        requested_clock_out_time: '17:00',
        reason: '',
    });

    const leaveForm = useForm({
        employment_period_id: defaultPeriodId,
        leave_type_id: leaveTypes[0]?.id ? String(leaveTypes[0].id) : '',
        start_date: today,
        end_date: today,
        is_partial_day: false,
        start_time: '10:00',
        end_time: '15:00',
        reason: '',
        override_reason: '',
    });

    const allocLeaveForm = useForm({
        employment_period_id: defaultPeriodId,
        leave_type_id: leaveTypes[0]?.id ? String(leaveTypes[0].id) : '',
        period_year: new Date().getFullYear(),
        entitled_minutes: 5760,
        carried_over_minutes: 0,
        valid_from: `${new Date().getFullYear()}-01-01`,
        expires_at: `${new Date().getFullYear()}-12-31`,
        notes: '',
    });

    const overtimeForm = useForm({
        employment_period_id: defaultPeriodId,
        work_date: today,
        start_time: '17:30',
        end_time: '20:30',
        reason: '',
    });

    const reimbForm = useForm<{
        employment_period_id: string;
        reimbursement_type_id: string;
        business_trip_id: string;
        description: string;
        items: {
            expense_date: string;
            merchant_name: string;
            description: string;
            claimed_amount: string;
            receipt: File | null;
        }[];
    }>({
        employment_period_id: defaultPeriodId,
        reimbursement_type_id: reimbursementTypes[0]?.id ? String(reimbursementTypes[0].id) : '',
        business_trip_id: '',
        description: '',
        items: [
            {
                expense_date: today,
                merchant_name: '',
                description: '',
                claimed_amount: '',
                receipt: null,
            },
        ],
    });

    const wfhForm = useForm({
        employment_period_id: defaultPeriodId,
        start_date: today,
        end_date: today,
        work_location_note: 'Rumah',
        reason: '',
    });

    const shiftChangeForm = useForm({
        employment_period_id: defaultPeriodId,
        work_date: today,
        to_shift_id: shifts[0]?.id ? String(shifts[0].id) : '',
        reason: '',
    });

    const tripForm = useForm({
        employment_period_id: defaultPeriodId,
        trip_zone: 'domestic',
        destination: '',
        purpose: '',
        start_date: today,
        end_date: today,
        requested_cash_advance: '0',
    });

    const selectedLeaveType = leaveTypes.find((lt) => String(lt.id) === leaveForm.data.leave_type_id);

    const handleDecide = (publicId: string, decision: 'approved' | 'rejected') => {
        router.patch(
            `/requests/${publicId}/decide`,
            { decision },
            { preserveScroll: true }
        );
    };

    return (
        <AppLayout title="Cuti & Pengajuan" subtitle={REQUEST_TAB_LABELS[tab]}>
            <Head title={`Cuti & Pengajuan - ${REQUEST_TAB_LABELS[tab]}`} />

            {/* TAB 1: UNIFIED REQUEST INBOX & APPROVALS */}
            {tab === 'inbox' && (
                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-sm font-semibold text-slate-900">
                            Daftar Pengajuan Terpadu
                        </h2>
                        <div className="flex flex-wrap gap-2">
                            <select
                                value={filters.type}
                                onChange={(e) =>
                                    router.get(
                                        '/requests',
                                        { type: e.target.value, status: filters.status },
                                        { preserveState: true, replace: true }
                                    )
                                }
                                className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                            >
                                <option value="ALL">Semua Tipe</option>
                                <option value="ATTENDANCE_CORRECTION">Koreksi Absensi</option>
                                <option value="LEAVE">Cuti / Cuti Jam</option>
                                <option value="OVERTIME">Lembur</option>
                                <option value="REIMBURSEMENT">Reimbursement</option>
                                <option value="WFH">WFH</option>
                                <option value="SHIFT_CHANGE">Tukar Shift</option>
                                <option value="BUSINESS_TRIP">Perjalanan Dinas</option>
                            </select>
                            <select
                                value={filters.status}
                                onChange={(e) =>
                                    router.get(
                                        '/requests',
                                        { type: filters.type, status: e.target.value },
                                        { preserveState: true, replace: true }
                                    )
                                }
                                className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                            >
                                <option value="ALL">Semua Status</option>
                                <option value="PENDING">Menunggu</option>
                                <option value="APPROVED">Disetujui</option>
                                <option value="REJECTED">Ditolak</option>
                            </select>
                        </div>
                    </div>

                    {requests.length === 0 ? (
                        <p className="py-10 text-center text-xs text-slate-500">
                            Belum ada pengajuan. Pilih tab Cuti, Lembur, Reimbursement, atau WFH
                            untuk membuat pengajuan baru.
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {requests.map((r) => (
                                <div
                                    key={r.public_id}
                                    className="rounded-xl border border-slate-200 p-4 text-xs"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-mono font-semibold text-slate-900">
                                                    {r.request_number}
                                                </span>
                                                <span className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-slate-700">
                                                    {r.request_type_code}
                                                </span>
                                                {r.status_code && (
                                                    <span
                                                        className={`rounded px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset ${
                                                            statusBadge[r.status_code] ??
                                                            'bg-slate-100 text-slate-700'
                                                        }`}
                                                    >
                                                        {r.status_label}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="mt-1 font-medium text-slate-800">
                                                {r.employee_name} ({r.employee_number})
                                            </p>

                                            {r.request_type_code === 'LEAVE' && r.summary && (
                                                <p className="mt-1 text-slate-600">
                                                    {r.summary.leave_type} · {r.summary.dates} ·{' '}
                                                    <strong>{r.summary.total_minutes} menit</strong>
                                                    {r.summary.is_partial_day ? ' (Cuti Jam)' : ''}{' '}
                                                    · {r.summary.reason}
                                                </p>
                                            )}
                                            {r.request_type_code === 'OVERTIME' && r.summary && (
                                                <p className="mt-1 text-slate-600">
                                                    Tanggal {r.summary.work_date} ·{' '}
                                                    <strong>
                                                        {r.summary.planned_minutes} menit
                                                    </strong>{' '}
                                                    · {r.summary.reason}
                                                </p>
                                            )}
                                            {r.request_type_code === 'ATTENDANCE_CORRECTION' &&
                                                r.summary && (
                                                    <p className="mt-1 text-slate-600">
                                                        Tanggal {r.summary.work_date} ·{' '}
                                                        {r.summary.requested_clock_in && (
                                                            <span>
                                                                Masuk:{' '}
                                                                <strong>
                                                                    {r.summary.requested_clock_in}
                                                                </strong>{' '}
                                                            </span>
                                                        )}
                                                        {r.summary.requested_clock_out && (
                                                            <span>
                                                                Pulang:{' '}
                                                                <strong>
                                                                    {r.summary.requested_clock_out}
                                                                </strong>{' '}
                                                            </span>
                                                        )}
                                                        · {r.summary.reason}
                                                    </p>
                                                )}
                                            {r.request_type_code === 'REIMBURSEMENT' &&
                                                r.summary && (
                                                    <div className="mt-1 text-slate-600">
                                                        <p>
                                                            {r.summary.type} · Klaim:{' '}
                                                            <strong>
                                                                {formatRp(r.summary.claimed_amount)}
                                                            </strong>{' '}
                                                            ({r.summary.payout_status})
                                                        </p>
                                                        {Array.isArray(r.summary.items) &&
                                                            r.summary.items.map((it: any) => (
                                                                <p
                                                                    key={it.id}
                                                                    className="mt-0.5 text-[11px] text-slate-500"
                                                                >
                                                                    • {it.expense_date}:{' '}
                                                                    {it.description} (
                                                                    {formatRp(it.claimed_amount)})
                                                                    {it.receipt_url && (
                                                                        <a
                                                                            href={it.receipt_url}
                                                                            className="ml-1.5 inline-flex items-center gap-0.5 text-sky-700 hover:underline"
                                                                        >
                                                                            <Download className="h-3 w-3" />{' '}
                                                                            Struk
                                                                        </a>
                                                                    )}
                                                                </p>
                                                            ))}
                                                    </div>
                                                )}
                                            {r.request_type_code === 'WFH' && r.summary && (
                                                <p className="mt-1 text-slate-600">
                                                    WFH {r.summary.dates} ({r.summary.location}) ·{' '}
                                                    {r.summary.reason}
                                                </p>
                                            )}
                                            {r.request_type_code === 'SHIFT_CHANGE' &&
                                                r.summary && (
                                                    <p className="mt-1 text-slate-600">
                                                        {r.summary.work_date} →{' '}
                                                        <strong>{r.summary.to_shift}</strong> ·{' '}
                                                        {r.summary.reason}
                                                    </p>
                                                )}
                                            {r.request_type_code === 'BUSINESS_TRIP' &&
                                                r.summary && (
                                                    <p className="mt-1 text-slate-600">
                                                        {r.summary.destination} ({r.summary.zone}) ·{' '}
                                                        {r.summary.dates} · Est. Per Diem{' '}
                                                        <strong>
                                                            {formatRp(r.summary.estimated_per_diem)}
                                                        </strong>
                                                    </p>
                                                )}
                                        </div>

                                        {permissions.canApprove && r.status_code === 'PENDING' && (
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        handleDecide(r.public_id, 'approved')
                                                    }
                                                    className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                                >
                                                    <CheckCircle2 className="h-3.5 w-3.5" /> Setujui
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        handleDecide(r.public_id, 'rejected')
                                                    }
                                                    className="inline-flex items-center gap-1 rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-700"
                                                >
                                                    <XCircle className="h-3.5 w-3.5" /> Tolak
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {/* TAB 2: LEAVE & HOURLY LEAVE FIFO */}
            {tab === 'leave' && (
                <div className="space-y-6">
                    <div className="grid gap-6 lg:grid-cols-2">
                        <form
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                leaveForm.post('/requests/leave', {
                                    preserveScroll: true,
                                    onSuccess: () => leaveForm.reset('reason', 'override_reason'),
                                });
                            }}
                            className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                        >
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Ajukan Cuti / Cuti Jam (Potong Jam Istirahat Otomatis)
                            </h2>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {permissions.canManageLeave && (
                                    <select
                                        required
                                        value={leaveForm.data.employment_period_id}
                                        onChange={(e) =>
                                            leaveForm.setData(
                                                'employment_period_id',
                                                e.target.value
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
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
                                )}
                                <select
                                    value={leaveForm.data.leave_type_id}
                                    onChange={(e) => {
                                        const lt = leaveTypes.find(
                                            (x) => String(x.id) === e.target.value
                                        );
                                        leaveForm.setData('leave_type_id', e.target.value);
                                        leaveForm.setData(
                                            'is_partial_day',
                                            Boolean(lt?.partial_allowed)
                                        );
                                    }}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
                                >
                                    {leaveTypes.map((lt) => (
                                        <option key={lt.id} value={lt.id}>
                                            {lt.label_id} ({lt.code})
                                            {lt.partial_allowed ? ' — Per Jam' : ''}
                                        </option>
                                    ))}
                                </select>
                                <input
                                    type="date"
                                    required
                                    value={leaveForm.data.start_date}
                                    onChange={(e) => {
                                        leaveForm.setData('start_date', e.target.value);
                                        if (leaveForm.data.is_partial_day) {
                                            leaveForm.setData('end_date', e.target.value);
                                        }
                                    }}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                                <input
                                    type="date"
                                    required
                                    disabled={leaveForm.data.is_partial_day}
                                    value={leaveForm.data.end_date}
                                    onChange={(e) => leaveForm.setData('end_date', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs disabled:bg-slate-100"
                                />
                                {selectedLeaveType?.partial_allowed && (
                                    <>
                                        <input
                                            type="time"
                                            required
                                            value={leaveForm.data.start_time}
                                            onChange={(e) =>
                                                leaveForm.setData('start_time', e.target.value)
                                            }
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                        <input
                                            type="time"
                                            required
                                            value={leaveForm.data.end_time}
                                            onChange={(e) =>
                                                leaveForm.setData('end_time', e.target.value)
                                            }
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                    </>
                                )}
                                <input
                                    type="text"
                                    required
                                    placeholder="Alasan cuti..."
                                    value={leaveForm.data.reason}
                                    onChange={(e) => leaveForm.setData('reason', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
                                />
                                {permissions.canOverrideShortLeave &&
                                    selectedLeaveType?.partial_allowed && (
                                        <input
                                            type="text"
                                            placeholder="Alasan override (hanya jika melebihi hard limit bulanan)"
                                            value={leaveForm.data.override_reason}
                                            onChange={(e) =>
                                                leaveForm.setData('override_reason', e.target.value)
                                            }
                                            className="rounded-lg border border-amber-300 bg-amber-50/40 px-3 py-2 text-xs sm:col-span-2"
                                        />
                                    )}
                            </div>
                            {(leaveForm.errors.leave_type_id ||
                                leaveForm.errors.override_reason ||
                                leaveForm.errors.end_time) && (
                                <p className="mt-2 text-xs text-rose-600">
                                    {leaveForm.errors.leave_type_id ??
                                        leaveForm.errors.override_reason ??
                                        leaveForm.errors.end_time}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={leaveForm.processing}
                                className="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white"
                            >
                                Kirim Pengajuan Cuti
                            </button>
                        </form>

                        {permissions.canManageLeave && (
                            <form
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    allocLeaveForm.post('/requests/leave-balances', {
                                        preserveScroll: true,
                                    });
                                }}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                            >
                                <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                    Alokasi / Carry-Over Bucket Saldo Cuti (Menit)
                                </h2>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <select
                                        required
                                        value={allocLeaveForm.data.employment_period_id}
                                        onChange={(e) =>
                                            allocLeaveForm.setData(
                                                'employment_period_id',
                                                e.target.value
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs sm:col-span-2"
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
                                    <select
                                        value={allocLeaveForm.data.leave_type_id}
                                        onChange={(e) =>
                                            allocLeaveForm.setData('leave_type_id', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        {leaveTypes
                                            .filter((lt) => !lt.partial_allowed)
                                            .map((lt) => (
                                                <option key={lt.id} value={lt.id}>
                                                    {lt.label_id}
                                                </option>
                                            ))}
                                    </select>
                                    <input
                                        type="number"
                                        required
                                        value={allocLeaveForm.data.period_year}
                                        onChange={(e) =>
                                            allocLeaveForm.setData(
                                                'period_year',
                                                Number(e.target.value)
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="number"
                                        required
                                        placeholder="Hak Menit (5760 = 12 hari)"
                                        value={allocLeaveForm.data.entitled_minutes}
                                        onChange={(e) =>
                                            allocLeaveForm.setData(
                                                'entitled_minutes',
                                                Number(e.target.value)
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="number"
                                        placeholder="Carry-Over Menit"
                                        value={allocLeaveForm.data.carried_over_minutes}
                                        onChange={(e) =>
                                            allocLeaveForm.setData(
                                                'carried_over_minutes',
                                                Number(e.target.value)
                                            )
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        required
                                        value={allocLeaveForm.data.valid_from}
                                        onChange={(e) =>
                                            allocLeaveForm.setData('valid_from', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                    <input
                                        type="date"
                                        value={allocLeaveForm.data.expires_at}
                                        onChange={(e) =>
                                            allocLeaveForm.setData('expires_at', e.target.value)
                                        }
                                        className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    className="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white"
                                >
                                    Simpan Alokasi Saldo
                                </button>
                            </form>
                        )}
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Bucket Saldo Cuti Aktif — Ledger FIFO ({leaveBalances.length})
                        </h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Karyawan</th>
                                        <th className="pb-2 font-medium">Jenis / Tahun</th>
                                        <th className="pb-2 font-medium">Kedaluwarsa</th>
                                        <th className="pb-2 text-right font-medium">Hak + CO</th>
                                        <th className="pb-2 text-right font-medium">Reserved</th>
                                        <th className="pb-2 text-right font-medium">Used</th>
                                        <th className="pb-2 text-right font-medium">Sisa Saldo</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {leaveBalances.map((lb) => (
                                        <tr key={lb.id}>
                                            <td className="py-2.5 font-medium text-slate-900">
                                                {lb.employee_name} ({lb.employee_number})
                                            </td>
                                            <td className="py-2.5">
                                                {lb.leave_type_label} · {lb.period_year}
                                            </td>
                                            <td className="py-2.5 font-mono text-slate-600">
                                                {lb.expires_at ?? '—'}
                                            </td>
                                            <td className="py-2.5 text-right font-mono">
                                                {lb.entitled_minutes + lb.carried_over_minutes} mnt
                                            </td>
                                            <td className="py-2.5 text-right font-mono text-amber-700">
                                                {lb.reserved_minutes} mnt
                                            </td>
                                            <td className="py-2.5 text-right font-mono text-slate-600">
                                                {lb.used_minutes} mnt
                                            </td>
                                            <td className="py-2.5 text-right font-mono font-semibold text-emerald-700">
                                                {lb.balance_minutes} mnt (
                                                {(lb.balance_minutes / 480).toFixed(1)} hr)
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: OVERTIME PP 35/2021 */}
            {tab === 'overtime' && (
                <div className="space-y-6">
                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            overtimeForm.post('/requests/overtime', {
                                preserveScroll: true,
                                onSuccess: () => overtimeForm.reset('reason'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Ajukan Lembur (Otomatis Hitung Pengali PP 35/2021 saat Disetujui)
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-6">
                            {permissions.canManageOvertime && (
                                <select
                                    required
                                    value={overtimeForm.data.employment_period_id}
                                    onChange={(e) =>
                                        overtimeForm.setData('employment_period_id', e.target.value)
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
                            )}
                            <input
                                type="date"
                                required
                                value={overtimeForm.data.work_date}
                                onChange={(e) => overtimeForm.setData('work_date', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <input
                                type="time"
                                required
                                value={overtimeForm.data.start_time}
                                onChange={(e) => overtimeForm.setData('start_time', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <input
                                type="time"
                                required
                                value={overtimeForm.data.end_time}
                                onChange={(e) => overtimeForm.setData('end_time', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <input
                                type="text"
                                required
                                placeholder="Tugas lembur..."
                                value={overtimeForm.data.reason}
                                onChange={(e) => overtimeForm.setData('reason', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <button
                                type="submit"
                                className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                            >
                                Ajukan Lembur
                            </button>
                        </div>
                    </form>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Realisasi Lembur ({overtimeRecords.length})
                            </h2>
                            <div className="space-y-2 text-xs">
                                {overtimeRecords.map((ot) => (
                                    <div
                                        key={ot.id}
                                        className="flex items-center justify-between rounded-xl border border-slate-200 p-3"
                                    >
                                        <div>
                                            <p className="font-semibold text-slate-900">
                                                {ot.employee_name} ({ot.work_date})
                                            </p>
                                            <p className="text-slate-500">
                                                {ot.day_type_label} · {ot.payable_minutes} mnt ·
                                                Upah/jam: {formatRp(ot.hourly_wage_snapshot)}
                                            </p>
                                        </div>
                                        <span className="font-mono font-semibold text-emerald-700">
                                            {formatRp(ot.calculated_amount)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <h2 className="mb-3 text-sm font-semibold text-slate-900">
                                Matriks Pengali PP 35/2021 ({overtimeRules.length} Aturan)
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-slate-200 text-slate-500">
                                            <th className="pb-2 font-medium">Pola</th>
                                            <th className="pb-2 font-medium">Hari</th>
                                            <th className="pb-2 font-medium">Jam Ke-</th>
                                            <th className="pb-2 text-right font-medium">Pengali</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {overtimeRules.map((rule) => (
                                            <tr key={rule.id}>
                                                <td className="py-2 font-mono">
                                                    {rule.work_system?.code}
                                                </td>
                                                <td className="py-2">{rule.day_type?.label_id}</td>
                                                <td className="py-2 font-mono">
                                                    {rule.hour_from} – {rule.hour_to}
                                                </td>
                                                <td className="py-2 text-right font-mono font-semibold">
                                                    {rule.multiplier}x
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 4: REIMBURSEMENT */}
            {tab === 'reimbursement' && (
                <div className="space-y-6">
                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            reimbForm.post('/requests/reimbursement', {
                                forceFormData: true,
                                preserveScroll: true,
                                onSuccess: () =>
                                    reimbForm.reset('description', 'business_trip_id'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Ajukan Klaim Reimbursement (Struk Privat + Plafon Tahunan)
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-4">
                            {permissions.canManageReimb && (
                                <select
                                    required
                                    value={reimbForm.data.employment_period_id}
                                    onChange={(e) =>
                                        reimbForm.setData('employment_period_id', e.target.value)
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
                            )}
                            <select
                                value={reimbForm.data.reimbursement_type_id}
                                onChange={(e) =>
                                    reimbForm.setData('reimbursement_type_id', e.target.value)
                                }
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                {reimbursementTypes.map((rt) => (
                                    <option key={rt.id} value={rt.id}>
                                        {rt.label_id} ({rt.payout_method})
                                    </option>
                                ))}
                            </select>
                            <select
                                value={reimbForm.data.business_trip_id}
                                onChange={(e) =>
                                    reimbForm.setData('business_trip_id', e.target.value)
                                }
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                <option value="">Tautkan Dinas (Opsional)</option>
                                {businessTrips.map((bt) => (
                                    <option key={bt.id} value={bt.id}>
                                        {bt.destination} ({bt.start_date})
                                    </option>
                                ))}
                            </select>
                            <input
                                type="text"
                                placeholder="Catatan klaim..."
                                value={reimbForm.data.description}
                                onChange={(e) => reimbForm.setData('description', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                        </div>

                        <div className="mt-3 space-y-2">
                            {reimbForm.data.items.map((item, idx) => (
                                <div key={idx} className="grid gap-2 sm:grid-cols-5">
                                    <input
                                        type="date"
                                        required
                                        value={item.expense_date}
                                        onChange={(e) => {
                                            const copy = [...reimbForm.data.items];
                                            copy[idx].expense_date = e.target.value;
                                            reimbForm.setData('items', copy);
                                        }}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <input
                                        type="text"
                                        placeholder="Merchant / Klinik"
                                        value={item.merchant_name}
                                        onChange={(e) => {
                                            const copy = [...reimbForm.data.items];
                                            copy[idx].merchant_name = e.target.value;
                                            reimbForm.setData('items', copy);
                                        }}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <input
                                        type="text"
                                        required
                                        placeholder="Deskripsi pengeluaran"
                                        value={item.description}
                                        onChange={(e) => {
                                            const copy = [...reimbForm.data.items];
                                            copy[idx].description = e.target.value;
                                            reimbForm.setData('items', copy);
                                        }}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                                    />
                                    <input
                                        type="number"
                                        min={1}
                                        required
                                        placeholder="Nominal (Rp)"
                                        value={item.claimed_amount}
                                        onChange={(e) => {
                                            const copy = [...reimbForm.data.items];
                                            copy[idx].claimed_amount = e.target.value;
                                            reimbForm.setData('items', copy);
                                        }}
                                        className="rounded-lg border border-slate-300 px-2.5 py-2 font-mono text-xs"
                                    />
                                    <input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png,.webp"
                                        onChange={(e) => {
                                            const copy = [...reimbForm.data.items];
                                            copy[idx].receipt = e.target.files?.[0] ?? null;
                                            reimbForm.setData('items', copy);
                                        }}
                                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                    />
                                </div>
                            ))}
                        </div>

                        {reimbForm.errors.items && (
                            <p className="mt-2 text-xs text-rose-600">{reimbForm.errors.items}</p>
                        )}

                        <button
                            type="submit"
                            disabled={reimbForm.processing}
                            className="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white"
                        >
                            Kirim Klaim Reimbursement
                        </button>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Plafon & Saldo Reimbursement ({reimbursementBalances.length})
                        </h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Karyawan</th>
                                        <th className="pb-2 font-medium">Jenis / Tahun</th>
                                        <th className="pb-2 text-right font-medium">Plafon</th>
                                        <th className="pb-2 text-right font-medium">Reserved</th>
                                        <th className="pb-2 text-right font-medium">Terpakai</th>
                                        <th className="pb-2 text-right font-medium">Sisa</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {reimbursementBalances.map((rb) => (
                                        <tr key={rb.id}>
                                            <td className="py-2.5 font-medium text-slate-900">
                                                {rb.employee_name}
                                            </td>
                                            <td className="py-2.5">
                                                {rb.type_label} ({rb.period_year})
                                            </td>
                                            <td className="py-2.5 text-right font-mono">
                                                {formatRp(rb.limit_amount)}
                                            </td>
                                            <td className="py-2.5 text-right font-mono text-amber-700">
                                                {formatRp(rb.reserved_amount)}
                                            </td>
                                            <td className="py-2.5 text-right font-mono">
                                                {formatRp(rb.used_amount)}
                                            </td>
                                            <td className="py-2.5 text-right font-mono font-semibold text-emerald-700">
                                                {formatRp(rb.remaining_amount)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 5: WFH, SHIFT CHANGE & BUSINESS TRIPS */}
            {tab === 'others' && (
                <div className="grid gap-6 lg:grid-cols-3">
                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            wfhForm.post('/requests/wfh', {
                                preserveScroll: true,
                                onSuccess: () => wfhForm.reset('reason'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-2.5"
                    >
                        <h2 className="text-sm font-semibold text-slate-900">Pengajuan WFH</h2>
                        {permissions.canApprove && (
                            <select
                                required
                                value={wfhForm.data.employment_period_id}
                                onChange={(e) =>
                                    wfhForm.setData('employment_period_id', e.target.value)
                                }
                                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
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
                        )}
                        <div className="grid grid-cols-2 gap-2">
                            <input
                                type="date"
                                required
                                value={wfhForm.data.start_date}
                                onChange={(e) => wfhForm.setData('start_date', e.target.value)}
                                className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                            />
                            <input
                                type="date"
                                required
                                value={wfhForm.data.end_date}
                                onChange={(e) => wfhForm.setData('end_date', e.target.value)}
                                className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                            />
                        </div>
                        <input
                            type="text"
                            placeholder="Lokasi kerja (mis. Rumah)"
                            value={wfhForm.data.work_location_note}
                            onChange={(e) => wfhForm.setData('work_location_note', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <input
                            type="text"
                            required
                            placeholder="Alasan WFH..."
                            value={wfhForm.data.reason}
                            onChange={(e) => wfhForm.setData('reason', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <button
                            type="submit"
                            className="w-full rounded-lg bg-slate-900 py-2 text-xs font-semibold text-white"
                        >
                            Kirim WFH
                        </button>
                    </form>

                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            shiftChangeForm.post('/requests/shift-change', {
                                preserveScroll: true,
                                onSuccess: () => shiftChangeForm.reset('reason'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-2.5"
                    >
                        <h2 className="text-sm font-semibold text-slate-900">
                            Pengajuan Tukar / Ubah Shift
                        </h2>
                        {permissions.canApprove && (
                            <select
                                required
                                value={shiftChangeForm.data.employment_period_id}
                                onChange={(e) =>
                                    shiftChangeForm.setData('employment_period_id', e.target.value)
                                }
                                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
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
                        )}
                        <input
                            type="date"
                            required
                            value={shiftChangeForm.data.work_date}
                            onChange={(e) => shiftChangeForm.setData('work_date', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <select
                            value={shiftChangeForm.data.to_shift_id}
                            onChange={(e) => shiftChangeForm.setData('to_shift_id', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        >
                            {shifts.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.code} — {s.name}
                                </option>
                            ))}
                        </select>
                        <input
                            type="text"
                            required
                            placeholder="Alasan perubahan shift..."
                            value={shiftChangeForm.data.reason}
                            onChange={(e) => shiftChangeForm.setData('reason', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <button
                            type="submit"
                            className="w-full rounded-lg bg-slate-900 py-2 text-xs font-semibold text-white"
                        >
                            Kirim Ubah Shift
                        </button>
                    </form>

                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            tripForm.post('/requests/business-trip', {
                                preserveScroll: true,
                                onSuccess: () => tripForm.reset('destination', 'purpose'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-2.5"
                    >
                        <h2 className="text-sm font-semibold text-slate-900">
                            Perjalanan Dinas (Per Diem + Uang Muka)
                        </h2>
                        {permissions.canApprove && (
                            <select
                                required
                                value={tripForm.data.employment_period_id}
                                onChange={(e) =>
                                    tripForm.setData('employment_period_id', e.target.value)
                                }
                                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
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
                        )}
                        <select
                            value={tripForm.data.trip_zone}
                            onChange={(e) => tripForm.setData('trip_zone', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        >
                            <option value="domestic">Domestik</option>
                            <option value="international">Internasional</option>
                        </select>
                        <input
                            type="text"
                            required
                            placeholder="Kota / Negara Tujuan"
                            value={tripForm.data.destination}
                            onChange={(e) => tripForm.setData('destination', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <div className="grid grid-cols-2 gap-2">
                            <input
                                type="date"
                                required
                                value={tripForm.data.start_date}
                                onChange={(e) => tripForm.setData('start_date', e.target.value)}
                                className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                            />
                            <input
                                type="date"
                                required
                                value={tripForm.data.end_date}
                                onChange={(e) => tripForm.setData('end_date', e.target.value)}
                                className="rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                            />
                        </div>
                        <input
                            type="text"
                            required
                            placeholder="Tujuan dinas..."
                            value={tripForm.data.purpose}
                            onChange={(e) => tripForm.setData('purpose', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                        />
                        <button
                            type="submit"
                            className="w-full rounded-lg bg-slate-900 py-2 text-xs font-semibold text-white"
                        >
                            Kirim Perjalanan Dinas
                        </button>
                    </form>
                </div>
            )}

            {/* TAB: ATTENDANCE CORRECTION (LUPA CLOCK IN / CLOCK OUT) */}
            {tab === 'correction' && (
                <div className="space-y-6">
                    {missingClockOuts.length > 0 && (
                        <div className="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 shadow-xs">
                            <h2 className="mb-2.5 flex items-center gap-1.5 text-xs font-semibold text-amber-900">
                                <Clock className="h-4 w-4 text-amber-600" /> Sesi Belum Clock-Out
                                Terdeteksi ({missingClockOuts.length})
                            </h2>
                            <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                                {missingClockOuts.map((m) => (
                                    <div
                                        key={m.id}
                                        className="flex items-center justify-between gap-2 rounded-xl border border-amber-200 bg-white p-3 text-xs"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-slate-900">
                                                {m.employee_name} ({m.employee_number})
                                            </p>
                                            <p className="text-[11px] text-slate-500">
                                                {m.work_date} · {m.shift_code} · Masuk{' '}
                                                {m.clock_in_local ?? '—'}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                correctionForm.setData({
                                                    employment_period_id: String(
                                                        m.employment_period_id
                                                    ),
                                                    work_date: m.work_date ?? today,
                                                    correction_mode: 'missing_out',
                                                    requested_clock_in_time:
                                                        m.clock_in_local ?? '08:00',
                                                    requested_clock_out_time: '17:00',
                                                    reason: 'Lupa melakukan clock-out saat pulang kerja.',
                                                });
                                            }}
                                            className="shrink-0 rounded-lg bg-amber-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-amber-700"
                                        >
                                            Lengkapi Pulang
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            correctionForm.post('/requests/attendance-correction', {
                                preserveScroll: true,
                                onSuccess: () => correctionForm.reset('reason'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="mb-1 text-sm font-semibold text-slate-900">
                            Ajukan Koreksi Absensi (Lupa Clock-In / Lupa Clock-Out)
                        </h2>
                        <p className="mb-4 text-xs text-slate-500">
                            Setelah disetujui atasan/HR, sistem otomatis membuat atau memperbarui
                            catatan absensi, menyelesaikan flag MISSING_CLOCK_OUT, dan membebaskan
                            tanggal tersebut dari potongan Alpha payroll.
                        </p>

                        <div className="grid gap-3 sm:grid-cols-3">
                            {permissions.canApprove && (
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Karyawan
                                    </label>
                                    <select
                                        required
                                        value={correctionForm.data.employment_period_id}
                                        onChange={(e) =>
                                            correctionForm.setData(
                                                'employment_period_id',
                                                e.target.value
                                            )
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    >
                                        <option value="">Pilih Karyawan...</option>
                                        {activeEmployees.map((emp) => (
                                            <option
                                                key={emp.employment_period_id}
                                                value={emp.employment_period_id}
                                            >
                                                {emp.employee_number} — {emp.full_name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Jenis Koreksi
                                </label>
                                <select
                                    value={correctionForm.data.correction_mode}
                                    onChange={(e) =>
                                        correctionForm.setData(
                                            'correction_mode',
                                            e.target.value as 'missing_in' | 'missing_out' | 'both'
                                        )
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="both">
                                        Lupa Clock In & Clock Out (Tanggal Kosong)
                                    </option>
                                    <option value="missing_out">Lupa Clock Out Saja</option>
                                    <option value="missing_in">Lupa Clock In Saja</option>
                                </select>
                            </div>

                            <div>
                                <label className="text-xs font-medium text-slate-600">
                                    Tanggal Kerja
                                </label>
                                <input
                                    type="date"
                                    required
                                    max={today}
                                    value={correctionForm.data.work_date}
                                    onChange={(e) =>
                                        correctionForm.setData('work_date', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>

                            {(correctionForm.data.correction_mode === 'missing_in' ||
                                correctionForm.data.correction_mode === 'both') && (
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Jam Masuk Aktual
                                    </label>
                                    <input
                                        type="time"
                                        required
                                        value={correctionForm.data.requested_clock_in_time}
                                        onChange={(e) =>
                                            correctionForm.setData(
                                                'requested_clock_in_time',
                                                e.target.value
                                            )
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                            )}

                            {(correctionForm.data.correction_mode === 'missing_out' ||
                                correctionForm.data.correction_mode === 'both') && (
                                <div>
                                    <label className="text-xs font-medium text-slate-600">
                                        Jam Pulang Aktual
                                    </label>
                                    <input
                                        type="time"
                                        required
                                        value={correctionForm.data.requested_clock_out_time}
                                        onChange={(e) =>
                                            correctionForm.setData(
                                                'requested_clock_out_time',
                                                e.target.value
                                            )
                                        }
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                    />
                                </div>
                            )}

                            <div className="sm:col-span-3">
                                <label className="text-xs font-medium text-slate-600">
                                    Alasan Koreksi (Wajib)
                                </label>
                                <input
                                    type="text"
                                    required
                                    placeholder="Contoh: Lupa melakukan clock-in saat tiba di kantor / HP habis baterai saat pulang..."
                                    value={correctionForm.data.reason}
                                    onChange={(e) =>
                                        correctionForm.setData('reason', e.target.value)
                                    }
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                />
                            </div>
                        </div>

                        {(correctionForm.errors.work_date ||
                            correctionForm.errors.requested_clock_in_time ||
                            correctionForm.errors.requested_clock_out_time ||
                            correctionForm.errors.reason) && (
                            <p className="mt-2.5 text-xs font-medium text-rose-600">
                                {correctionForm.errors.work_date ??
                                    correctionForm.errors.requested_clock_in_time ??
                                    correctionForm.errors.requested_clock_out_time ??
                                    correctionForm.errors.reason}
                            </p>
                        )}

                        <div className="mt-4">
                            <button
                                type="submit"
                                disabled={correctionForm.processing}
                                className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                            >
                                {correctionForm.processing
                                    ? 'Mengirim...'
                                    : 'Kirim Pengajuan Koreksi Absensi'}
                            </button>
                        </div>
                    </form>

                    {/* Riwayat Pengajuan Koreksi Absensi */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 className="mb-3 text-sm font-semibold text-slate-900">
                            Riwayat Pengajuan Koreksi Absensi
                        </h3>
                        {requests.filter((r) => r.request_type_code === 'ATTENDANCE_CORRECTION')
                            .length === 0 ? (
                            <p className="py-6 text-center text-xs text-slate-500">
                                Belum ada pengajuan koreksi absensi.
                            </p>
                        ) : (
                            <div className="space-y-2.5">
                                {requests
                                    .filter((r) => r.request_type_code === 'ATTENDANCE_CORRECTION')
                                    .map((r) => (
                                        <div
                                            key={r.public_id}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 text-xs"
                                        >
                                            <div>
                                                <div className="flex items-center gap-2">
                                                    <span className="font-mono font-semibold text-slate-900">
                                                        {r.request_number}
                                                    </span>
                                                    {r.status_code && (
                                                        <span
                                                            className={`rounded px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset ${
                                                                statusBadge[r.status_code] ??
                                                                'bg-slate-100 text-slate-700'
                                                            }`}
                                                        >
                                                            {r.status_label}
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="mt-0.5 text-slate-700">
                                                    {r.employee_name} · Tanggal{' '}
                                                    <strong>{r.summary?.work_date}</strong>
                                                    {r.summary?.requested_clock_in
                                                        ? ` · Masuk ${r.summary.requested_clock_in}`
                                                        : ''}
                                                    {r.summary?.requested_clock_out
                                                        ? ` · Pulang ${r.summary.requested_clock_out}`
                                                        : ''}
                                                </p>
                                                <p className="text-[11px] text-slate-500">
                                                    {r.summary?.reason}
                                                </p>
                                            </div>
                                            {permissions.canApprove &&
                                                r.status_code === 'PENDING' && (
                                                    <div className="flex gap-1.5">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                handleDecide(
                                                                    r.public_id,
                                                                    'approved'
                                                                )
                                                            }
                                                            className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700"
                                                        >
                                                            <CheckCircle2 className="h-3.5 w-3.5" />
                                                            Setujui
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                handleDecide(
                                                                    r.public_id,
                                                                    'rejected'
                                                                )
                                                            }
                                                            className="inline-flex items-center gap-1 rounded-lg bg-rose-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-rose-700"
                                                        >
                                                            <XCircle className="h-3.5 w-3.5" />
                                                            Tolak
                                                        </button>
                                                    </div>
                                                )}
                                        </div>
                                    ))}
                            </div>
                        )}
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
