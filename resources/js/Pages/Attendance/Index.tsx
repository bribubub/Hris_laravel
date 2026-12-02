import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Calendar,
    CalendarDays,
    Camera,
    CheckCircle2,
    Clock,
    Compass,
    LogIn,
    LogOut,
    Moon,
    Sliders,
    Trash2,
    UserCheck,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

interface AttendanceFlagItem {
    id: number;
    flag_code: string;
    severity: string;
    details: string | null;
    is_resolved: boolean;
    resolution_note: string | null;
}

interface AttendanceRow {
    id: number;
    employment_period_id: number;
    employee_name: string | null;
    employee_number: string | null;
    company_name: string | null;
    branch_time_zone: string;
    work_date: string | null;
    shift_code: string | null;
    shift_name: string | null;
    attendance_type_code: string | null;
    attendance_type_label: string | null;
    clock_in_local: string | null;
    clock_out_local: string | null;
    matched_office_in: string | null;
    distance_in_meters: number | null;
    matched_office_out: string | null;
    distance_out_meters: number | null;
    is_offsite_in: boolean;
    is_offsite_out: boolean;
    selfie_in_url: string | null;
    selfie_out_url: string | null;
    late_minutes: number;
    early_out_minutes: number;
    worked_minutes: number;
    approval_status: string;
    notes: string | null;
    flags: AttendanceFlagItem[];
    adjustments_count: number;
}

interface AttendanceProps {
    canManage: boolean;
    canClock: boolean;
    myActivePeriodId: number | null;
    filters: { date: string };
    attendances: AttendanceRow[];
    openAttendances: {
        id: number;
        employment_period_id: number;
        employee_name: string | null;
        employee_number: string | null;
        work_date: string | null;
        shift_name: string | null;
        clock_in_utc: string | null;
    }[];
    activeEmployees: {
        employment_period_id: number;
        company_id: number;
        branch_id: number;
        branch_time_zone: string;
        employee_number: string;
        full_name: string;
    }[];
    attendanceTypes: { id: number; code: string; label_id: string }[];
    companies: { id: number; code: string; name: string }[];
    branches: { id: number; company_id: number; code: string; name: string }[];
    workSystems: {
        id: number;
        company_id: number;
        code: string;
        name: string;
        weekly_working_minutes: number;
        is_mon: boolean;
        is_tue: boolean;
        is_wed: boolean;
        is_thu: boolean;
        is_fri: boolean;
        is_sat: boolean;
        is_sun: boolean;
        company?: { name: string };
    }[];
    shifts: {
        id: number;
        company_id: number;
        code: string;
        name: string;
        start_time: string;
        end_time: string;
        break_start_time: string | null;
        break_end_time: string | null;
        working_minutes: number;
        grace_minutes: number;
        is_overnight: boolean;
        is_flexible: boolean;
        company?: { name: string };
    }[];
    employeeShifts: {
        id: number;
        employment_period_id: number;
        employee_name: string | null;
        employee_number: string | null;
        work_system_name: string | null;
        shift_code: string | null;
        shift_name: string | null;
        effective_from: string | null;
    }[];
    shiftRosters: {
        id: number;
        employee_name: string | null;
        employee_number: string | null;
        work_date: string | null;
        is_day_off: boolean;
        shift_name: string | null;
        notes: string | null;
    }[];
    holidays: {
        id: number;
        company_name: string | null;
        branch_name: string | null;
        holiday_date: string | null;
        name: string;
        is_national: boolean;
        is_mass_leave: boolean;
    }[];
}

type AttTab = 'clock' | 'shifts' | 'emp_shifts' | 'rosters' | 'holidays';

const approvalColors: Record<string, string> = {
    auto_approved: 'bg-emerald-50 text-emerald-700',
    approved: 'bg-emerald-50 text-emerald-700',
    pending: 'bg-amber-50 text-amber-800',
    rejected: 'bg-rose-50 text-rose-700',
};

export default function AttendanceIndex({
    canManage,
    canClock,
    myActivePeriodId,
    filters,
    attendances,
    openAttendances,
    activeEmployees,
    attendanceTypes,
    companies,
    branches,
    workSystems,
    shifts,
    employeeShifts,
    shiftRosters,
    holidays,
}: AttendanceProps) {
    const [tab, setTab] = useState<AttTab>('clock');
    const [gpsStatus, setGpsStatus] = useState<string>('');
    const [dateFilter, setDateFilter] = useState(filters.date);
    const [adjustingId, setAdjustingId] = useState<number | null>(null);

    const defaultCompanyId = companies[0]?.id ? String(companies[0].id) : '';

    const clockForm = useForm<{
        employment_period_id: string;
        attendance_type_id: string;
        latitude: string;
        longitude: string;
        selfie: File | null;
        notes: string;
    }>({
        employment_period_id: myActivePeriodId
            ? String(myActivePeriodId)
            : activeEmployees[0]?.employment_period_id
              ? String(activeEmployees[0].employment_period_id)
              : '',
        attendance_type_id: attendanceTypes[0]?.id ? String(attendanceTypes[0].id) : '',
        latitude: '-6.2250138',
        longitude: '106.8095679',
        selfie: null,
        notes: '',
    });

    const adjustForm = useForm({
        clock_in_time: '08:00',
        clock_out_time: '17:00',
        reason: '',
    });

    const shiftForm = useForm({
        company_id: defaultCompanyId,
        code: '',
        name: '',
        start_time: '08:00',
        end_time: '17:00',
        break_start_time: '12:00',
        break_end_time: '13:00',
        working_minutes: 480,
        grace_minutes: 15,
        is_overnight: false,
        is_flexible: false,
    });

    const empShiftForm = useForm({
        employment_period_id: activeEmployees[0]?.employment_period_id
            ? String(activeEmployees[0].employment_period_id)
            : '',
        work_system_id: workSystems[0]?.id ? String(workSystems[0].id) : '',
        shift_id: shifts[0]?.id ? String(shifts[0].id) : '',
        effective_from: new Date().toISOString().slice(0, 10),
    });

    const rosterForm = useForm({
        employment_period_id: activeEmployees[0]?.employment_period_id
            ? String(activeEmployees[0].employment_period_id)
            : '',
        work_date: new Date().toISOString().slice(0, 10),
        is_day_off: false,
        shift_id: shifts[0]?.id ? String(shifts[0].id) : '',
        notes: '',
    });

    const holidayForm = useForm({
        company_id: defaultCompanyId,
        branch_id: '',
        holiday_date: '',
        name: '',
        is_national: true,
        is_mass_leave: false,
    });

    const detectGps = () => {
        if (!navigator.geolocation) {
            setGpsStatus('Browser tidak mendukung Geolocation.');
            return;
        }
        setGpsStatus('Mengambil koordinat GPS...');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                clockForm.setData('latitude', pos.coords.latitude.toFixed(7));
                clockForm.setData('longitude', pos.coords.longitude.toFixed(7));
                setGpsStatus(`GPS akurat (±${Math.round(pos.coords.accuracy)}m)`);
            },
            () => {
                setGpsStatus('Izin lokasi ditolak / tidak tersedia. Gunakan input koordinat.');
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    };

    const submitClockIn = (e: FormEvent) => {
        e.preventDefault();
        clockForm.post('/attendance/clock-in', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => clockForm.reset('selfie', 'notes'),
        });
    };

    const triggerClockOut = (attendanceId: number) => {
        router.post(
            `/attendance/${attendanceId}/clock-out`,
            {
                latitude: clockForm.data.latitude,
                longitude: clockForm.data.longitude,
                selfie: clockForm.data.selfie,
            },
            { forceFormData: true, preserveScroll: true }
        );
    };

    const submitAdjust = (e: FormEvent, attendanceId: number) => {
        e.preventDefault();
        adjustForm.patch(`/attendance/${attendanceId}/adjust`, {
            preserveScroll: true,
            onSuccess: () => {
                adjustForm.reset('reason');
                setAdjustingId(null);
            },
        });
    };

    const tabs: { key: AttTab; label: string; visible: boolean; icon: typeof Clock }[] = [
        { key: 'clock', label: 'Absensi Web & Rekap', visible: true, icon: Clock },
        { key: 'shifts', label: 'Pola Kerja & Shift', visible: canManage, icon: Sliders },
        { key: 'emp_shifts', label: 'Shift Karyawan', visible: canManage, icon: UserCheck },
        { key: 'rosters', label: 'Roster Harian', visible: canManage, icon: CalendarDays },
        { key: 'holidays', label: 'Hari Libur', visible: canManage, icon: Calendar },
    ];

    return (
        <AppLayout title="Absensi, Shift & Hari Libur (Modul 5)">
            <Head title="Absensi & Shift" />

            <div className="mb-6 flex flex-wrap gap-2">
                {tabs
                    .filter((t) => t.visible)
                    .map((t) => {
                        const Icon = t.icon;
                        const active = tab === t.key;
                        return (
                            <button
                                key={t.key}
                                type="button"
                                onClick={() => setTab(t.key)}
                                className={`inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-medium transition ${
                                    active
                                        ? 'border-slate-900 bg-slate-900 text-white'
                                        : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                                }`}
                            >
                                <Icon className="h-3.5 w-3.5" />
                                {t.label}
                            </button>
                        );
                    })}
            </div>

            {/* TAB 1: CLOCK-IN/OUT & DAILY LOG */}
            {tab === 'clock' && (
                <div className="space-y-6">
                    {canClock && (
                        <div className="grid gap-6 lg:grid-cols-3">
                            <form
                                onSubmit={submitClockIn}
                                className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:col-span-2"
                            >
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                        <LogIn className="h-4 w-4 text-emerald-600" /> Absensi Web
                                        (Validasi GPS Server + Swafoto Privat)
                                    </h2>
                                    <button
                                        type="button"
                                        onClick={detectGps}
                                        className="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        <Compass className="h-3.5 w-3.5" /> Ambil GPS Perangkat
                                    </button>
                                </div>

                                {gpsStatus && (
                                    <p className="mb-3 text-xs text-sky-700">{gpsStatus}</p>
                                )}

                                <div className="grid gap-3 sm:grid-cols-3">
                                    {canManage && (
                                        <div>
                                            <label className="text-xs font-medium text-slate-600">
                                                Karyawan Aktif
                                            </label>
                                            <select
                                                required
                                                value={clockForm.data.employment_period_id}
                                                onChange={(e) =>
                                                    clockForm.setData(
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
                                            Tipe Kehadiran
                                        </label>
                                        <select
                                            value={clockForm.data.attendance_type_id}
                                            onChange={(e) =>
                                                clockForm.setData(
                                                    'attendance_type_id',
                                                    e.target.value
                                                )
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        >
                                            {attendanceTypes.map((at) => (
                                                <option key={at.id} value={at.id}>
                                                    {at.label_id}
                                                </option>
                                            ))}
                                        </select>
                                    </div>

                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Swafoto (Wajib jika di luar radius)
                                        </label>
                                        <input
                                            type="file"
                                            accept="image/*"
                                            capture="user"
                                            onChange={(e) =>
                                                clockForm.setData(
                                                    'selfie',
                                                    e.target.files?.[0] ?? null
                                                )
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                                        />
                                    </div>

                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Latitude
                                        </label>
                                        <input
                                            type="number"
                                            step="0.0000001"
                                            required
                                            value={clockForm.data.latitude}
                                            onChange={(e) =>
                                                clockForm.setData('latitude', e.target.value)
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                        />
                                    </div>

                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Longitude
                                        </label>
                                        <input
                                            type="number"
                                            step="0.0000001"
                                            required
                                            value={clockForm.data.longitude}
                                            onChange={(e) =>
                                                clockForm.setData('longitude', e.target.value)
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                                        />
                                    </div>

                                    <div className="flex items-end">
                                        <button
                                            type="submit"
                                            disabled={clockForm.processing}
                                            className="w-full rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                                        >
                                            {clockForm.processing ? 'Memproses...' : 'Clock-In Sekarang'}
                                        </button>
                                    </div>
                                </div>

                                {(clockForm.errors.employment_period_id ||
                                    clockForm.errors.selfie) && (
                                    <p className="mt-2.5 text-xs font-medium text-rose-600">
                                        {clockForm.errors.employment_period_id ??
                                            clockForm.errors.selfie}
                                    </p>
                                )}
                            </form>

                            {/* Open Clock-Out Sessions */}
                            <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                                <h2 className="mb-3 flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                                    <LogOut className="h-4 w-4 text-amber-600" /> Sesi Aktif (Belum
                                    Clock-Out)
                                </h2>
                                {openAttendances.length === 0 ? (
                                    <p className="text-xs text-slate-500">
                                        Tidak ada sesi absensi aktif yang menunggu clock-out.
                                    </p>
                                ) : (
                                    <div className="space-y-2.5">
                                        {openAttendances.map((oa) => (
                                            <div
                                                key={oa.id}
                                                className="rounded-xl border border-amber-200 bg-amber-50/50 p-3 text-xs"
                                            >
                                                <p className="font-semibold text-slate-900">
                                                    {oa.employee_name} ({oa.employee_number})
                                                </p>
                                                <p className="text-[11px] text-slate-600">
                                                    {oa.work_date} · {oa.shift_name}
                                                </p>
                                                <button
                                                    type="button"
                                                    onClick={() => triggerClockOut(oa.id)}
                                                    className="mt-2 w-full rounded-lg bg-slate-900 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                                                >
                                                    Clock-Out Sekarang
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Attendance Log Table */}
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-sm font-semibold text-slate-900">
                                Rekap Kehadiran ({attendances.length})
                            </h2>
                            <div className="flex items-center gap-2">
                                <input
                                    type="date"
                                    value={dateFilter === 'ALL' ? '' : dateFilter}
                                    onChange={(e) => {
                                        setDateFilter(e.target.value);
                                        router.get(
                                            '/attendance',
                                            { date: e.target.value || 'ALL' },
                                            { preserveState: true, replace: true }
                                        );
                                    }}
                                    className="rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                />
                                <button
                                    type="button"
                                    onClick={() => {
                                        setDateFilter('ALL');
                                        router.get(
                                            '/attendance',
                                            { date: 'ALL' },
                                            { preserveState: true, replace: true }
                                        );
                                    }}
                                    className="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    Semua Tanggal
                                </button>
                            </div>
                        </div>

                        {attendances.length === 0 ? (
                            <p className="py-8 text-center text-xs text-slate-500">
                                Belum ada data absensi untuk tanggal yang dipilih.
                            </p>
                        ) : (
                            <div className="space-y-3">
                                {attendances.map((a) => (
                                    <div
                                        key={a.id}
                                        className="rounded-xl border border-slate-200 p-4 text-xs"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-semibold text-slate-900">
                                                        {a.employee_name}
                                                    </span>
                                                    <span className="font-mono text-slate-500">
                                                        {a.employee_number}
                                                    </span>
                                                    <span className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-700">
                                                        {a.work_date} · {a.shift_code}
                                                    </span>
                                                    <span
                                                        className={`rounded px-1.5 py-0.5 text-[10px] font-medium ${
                                                            approvalColors[a.approval_status] ??
                                                            'bg-slate-100 text-slate-700'
                                                        }`}
                                                    >
                                                        {a.approval_status}
                                                    </span>
                                                </div>
                                                <p className="mt-1 text-slate-600">
                                                    Masuk:{' '}
                                                    <strong className="font-mono">
                                                        {a.clock_in_local ?? '—'}
                                                    </strong>{' '}
                                                    · Pulang:{' '}
                                                    <strong className="font-mono">
                                                        {a.clock_out_local ?? '—'}
                                                    </strong>{' '}
                                                    ({a.branch_time_zone}) · Kerja Bersih:{' '}
                                                    <strong>{a.worked_minutes} mnt</strong>
                                                    {a.late_minutes > 0 && (
                                                        <span className="ml-2 text-rose-600">
                                                            Terlambat {a.late_minutes} mnt
                                                        </span>
                                                    )}
                                                </p>
                                                <p className="mt-0.5 text-[11px] text-slate-500">
                                                    GPS Masuk: {a.matched_office_in ?? 'Off-site'}{' '}
                                                    {a.distance_in_meters !== null
                                                        ? `(${a.distance_in_meters}m)`
                                                        : ''}
                                                    {a.selfie_in_url && (
                                                        <a
                                                            href={a.selfie_in_url}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="ml-2 inline-flex items-center gap-0.5 text-sky-700 hover:underline"
                                                        >
                                                            <Camera className="h-3 w-3" /> Swafoto
                                                            Masuk
                                                        </a>
                                                    )}
                                                </p>
                                            </div>

                                            {canManage && (
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {a.approval_status === 'pending' && (
                                                        <>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    router.patch(
                                                                        `/attendance/${a.id}/approve`,
                                                                        { decision: 'approved' },
                                                                        { preserveScroll: true }
                                                                    )
                                                                }
                                                                className="rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-medium text-white"
                                                            >
                                                                Setujui
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    router.patch(
                                                                        `/attendance/${a.id}/approve`,
                                                                        { decision: 'rejected' },
                                                                        { preserveScroll: true }
                                                                    )
                                                                }
                                                                className="rounded-lg bg-rose-600 px-2.5 py-1 text-[11px] font-medium text-white"
                                                            >
                                                                Tolak
                                                            </button>
                                                        </>
                                                    )}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setAdjustingId(
                                                                adjustingId === a.id ? null : a.id
                                                            )
                                                        }
                                                        className="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50"
                                                    >
                                                        Koreksi Jam
                                                    </button>
                                                </div>
                                            )}
                                        </div>

                                        {/* Anomaly Flags */}
                                        {a.flags.length > 0 && (
                                            <div className="mt-2.5 flex flex-wrap gap-2">
                                                {a.flags.map((flag) => (
                                                    <div
                                                        key={flag.id}
                                                        className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] ${
                                                            flag.is_resolved
                                                                ? 'bg-slate-100 text-slate-500 line-through'
                                                                : 'bg-amber-50 text-amber-900 ring-1 ring-amber-300'
                                                        }`}
                                                    >
                                                        <AlertTriangle className="h-3 w-3" />
                                                        <span className="font-mono font-semibold">
                                                            {flag.flag_code}
                                                        </span>
                                                        <span>{flag.details}</span>
                                                        {canManage && !flag.is_resolved && (
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    router.patch(
                                                                        `/attendance/flags/${flag.id}/resolve`,
                                                                        {
                                                                            resolution_note:
                                                                                'Diverifikasi HR',
                                                                        },
                                                                        { preserveScroll: true }
                                                                    )
                                                                }
                                                                className="ml-1 inline-flex items-center gap-0.5 rounded bg-emerald-600 px-1.5 py-0.5 text-[10px] text-white"
                                                            >
                                                                <CheckCircle2 className="h-2.5 w-2.5" />{' '}
                                                                Resolve
                                                            </button>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        )}

                                        {/* Inline HR Adjustment Form */}
                                        {adjustingId === a.id && canManage && (
                                            <form
                                                onSubmit={(e) => submitAdjust(e, a.id)}
                                                className="mt-3 grid gap-2 rounded-xl bg-slate-50 p-3 sm:grid-cols-4"
                                            >
                                                <input
                                                    type="time"
                                                    required
                                                    value={adjustForm.data.clock_in_time}
                                                    onChange={(e) =>
                                                        adjustForm.setData(
                                                            'clock_in_time',
                                                            e.target.value
                                                        )
                                                    }
                                                    className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                                />
                                                <input
                                                    type="time"
                                                    value={adjustForm.data.clock_out_time}
                                                    onChange={(e) =>
                                                        adjustForm.setData(
                                                            'clock_out_time',
                                                            e.target.value
                                                        )
                                                    }
                                                    className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                                />
                                                <input
                                                    type="text"
                                                    required
                                                    placeholder="Alasan penyesuaian..."
                                                    value={adjustForm.data.reason}
                                                    onChange={(e) =>
                                                        adjustForm.setData('reason', e.target.value)
                                                    }
                                                    className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                                />
                                                <button
                                                    type="submit"
                                                    className="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white"
                                                >
                                                    Simpan Koreksi
                                                </button>
                                            </form>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* TAB 2: WORK SYSTEMS & SHIFTS */}
            {tab === 'shifts' && canManage && (
                <div className="space-y-6">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Pola Hari Kerja ({workSystems.length})
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {workSystems.map((ws) => (
                                <div
                                    key={ws.id}
                                    className="rounded-xl border border-slate-200 p-3.5 text-xs"
                                >
                                    <p className="font-semibold text-slate-900">
                                        {ws.code} — {ws.name}
                                    </p>
                                    <p className="mt-1 text-slate-500">
                                        {ws.weekly_working_minutes} menit/minggu ·{' '}
                                        {['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']
                                            .filter(
                                                (_, idx) =>
                                                    [
                                                        ws.is_mon,
                                                        ws.is_tue,
                                                        ws.is_wed,
                                                        ws.is_thu,
                                                        ws.is_fri,
                                                        ws.is_sat,
                                                        ws.is_sun,
                                                    ][idx]
                                            )
                                            .join(', ')}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            shiftForm.post('/attendance/shifts', {
                                preserveScroll: true,
                                onSuccess: () => shiftForm.reset('code', 'name'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Tambah Shift Baru (Mendukung Jam Istirahat & Lintas Tengah Malam)
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-5">
                            <select
                                value={shiftForm.data.company_id}
                                onChange={(e) => shiftForm.setData('company_id', e.target.value)}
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
                                placeholder="Kode (mis. SHIFT-B)"
                                value={shiftForm.data.code}
                                onChange={(e) => shiftForm.setData('code', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <input
                                type="text"
                                required
                                placeholder="Nama Shift"
                                value={shiftForm.data.name}
                                onChange={(e) => shiftForm.setData('name', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <div className="grid grid-cols-2 gap-1.5">
                                <input
                                    type="time"
                                    required
                                    value={shiftForm.data.start_time}
                                    onChange={(e) =>
                                        shiftForm.setData('start_time', e.target.value)
                                    }
                                    className="rounded-lg border border-slate-300 px-2 py-2 text-xs"
                                />
                                <input
                                    type="time"
                                    required
                                    value={shiftForm.data.end_time}
                                    onChange={(e) => shiftForm.setData('end_time', e.target.value)}
                                    className="rounded-lg border border-slate-300 px-2 py-2 text-xs"
                                />
                            </div>
                            <button
                                type="submit"
                                className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                            >
                                Simpan Shift
                            </button>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-4 text-xs text-slate-700">
                            <label className="flex items-center gap-1.5">
                                <input
                                    type="checkbox"
                                    checked={shiftForm.data.is_overnight}
                                    onChange={(e) =>
                                        shiftForm.setData('is_overnight', e.target.checked)
                                    }
                                />
                                Shift Lintas Tengah Malam (Overnight)
                            </label>
                            <label className="flex items-center gap-1.5">
                                <input
                                    type="checkbox"
                                    checked={shiftForm.data.is_flexible}
                                    onChange={(e) =>
                                        shiftForm.setData('is_flexible', e.target.checked)
                                    }
                                />
                                Shift Fleksibel
                            </label>
                        </div>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Daftar Shift ({shifts.length})
                        </h2>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-slate-200 text-slate-500">
                                        <th className="pb-2 font-medium">Kode</th>
                                        <th className="pb-2 font-medium">Nama Shift</th>
                                        <th className="pb-2 font-medium">Jam Kerja</th>
                                        <th className="pb-2 font-medium">Istirahat</th>
                                        <th className="pb-2 font-medium">Durasi / Toleransi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {shifts.map((s) => (
                                        <tr key={s.id}>
                                            <td className="py-2.5 font-mono font-semibold text-slate-800">
                                                {s.code}
                                            </td>
                                            <td className="py-2.5 font-medium text-slate-900">
                                                {s.name}{' '}
                                                {s.is_overnight && (
                                                    <Moon className="inline h-3.5 w-3.5 text-indigo-600" />
                                                )}
                                            </td>
                                            <td className="py-2.5 font-mono text-slate-700">
                                                {s.start_time.slice(0, 5)} –{' '}
                                                {s.end_time.slice(0, 5)}
                                            </td>
                                            <td className="py-2.5 font-mono text-slate-500">
                                                {s.break_start_time && s.break_end_time
                                                    ? `${s.break_start_time.slice(0, 5)} – ${s.break_end_time.slice(0, 5)}`
                                                    : '—'}
                                            </td>
                                            <td className="py-2.5 text-slate-600">
                                                {s.working_minutes} mnt · Grace {s.grace_minutes}{' '}
                                                mnt
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 3: EMPLOYEE SHIFTS */}
            {tab === 'emp_shifts' && canManage && (
                <div className="space-y-5">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            empShiftForm.post('/attendance/employee-shifts', {
                                preserveScroll: true,
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Tetapkan Shift Rutin Karyawan (Effective-Dated)
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-5">
                            <select
                                required
                                value={empShiftForm.data.employment_period_id}
                                onChange={(e) =>
                                    empShiftForm.setData('employment_period_id', e.target.value)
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
                            <select
                                required
                                value={empShiftForm.data.work_system_id}
                                onChange={(e) =>
                                    empShiftForm.setData('work_system_id', e.target.value)
                                }
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                {workSystems.map((ws) => (
                                    <option key={ws.id} value={ws.id}>
                                        {ws.code} — {ws.name}
                                    </option>
                                ))}
                            </select>
                            <select
                                required
                                value={empShiftForm.data.shift_id}
                                onChange={(e) => empShiftForm.setData('shift_id', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                {shifts.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} — {s.name}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="date"
                                required
                                value={empShiftForm.data.effective_from}
                                onChange={(e) =>
                                    empShiftForm.setData('effective_from', e.target.value)
                                }
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <button
                                type="submit"
                                className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                            >
                                Tetapkan Shift
                            </button>
                        </div>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Penugasan Shift Aktif ({employeeShifts.length})
                        </h2>
                        <div className="space-y-2 text-xs">
                            {employeeShifts.map((es) => (
                                <div
                                    key={es.id}
                                    className="flex flex-wrap items-center justify-between rounded-xl border border-slate-200 p-3"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {es.employee_name} ({es.employee_number})
                                        </p>
                                        <p className="text-slate-500">
                                            {es.shift_code} — {es.shift_name} · {es.work_system_name}
                                        </p>
                                    </div>
                                    <span className="font-mono text-slate-600">
                                        Efektif sejak {es.effective_from}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 4: SHIFT ROSTERS */}
            {tab === 'rosters' && canManage && (
                <div className="space-y-5">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            rosterForm.post('/attendance/rosters', {
                                preserveScroll: true,
                                onSuccess: () => rosterForm.reset('notes'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="mb-1 text-sm font-semibold text-slate-900">
                            Jadwal Rotasi Harian (Shift Roster)
                        </h2>
                        <p className="mb-3 text-xs text-slate-500">
                            Aturan prioritas: Roster harian selalu menimpa jadwal rutin
                            (employee_shifts).
                        </p>
                        <div className="grid gap-3 sm:grid-cols-5">
                            <select
                                required
                                value={rosterForm.data.employment_period_id}
                                onChange={(e) =>
                                    rosterForm.setData('employment_period_id', e.target.value)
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
                                value={rosterForm.data.work_date}
                                onChange={(e) => rosterForm.setData('work_date', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <select
                                disabled={rosterForm.data.is_day_off}
                                value={rosterForm.data.shift_id}
                                onChange={(e) => rosterForm.setData('shift_id', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs disabled:bg-slate-100"
                            >
                                {shifts.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} — {s.name}
                                    </option>
                                ))}
                            </select>
                            <label className="flex items-center gap-2 text-xs text-slate-700">
                                <input
                                    type="checkbox"
                                    checked={rosterForm.data.is_day_off}
                                    onChange={(e) =>
                                        rosterForm.setData('is_day_off', e.target.checked)
                                    }
                                />
                                Tandai Day Off
                            </label>
                            <button
                                type="submit"
                                className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                            >
                                Simpan Roster
                            </button>
                        </div>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Daftar Roster Harian ({shiftRosters.length})
                        </h2>
                        <div className="space-y-2 text-xs">
                            {shiftRosters.map((r) => (
                                <div
                                    key={r.id}
                                    className="flex items-center justify-between rounded-xl border border-slate-200 p-3"
                                >
                                    <div>
                                        <span className="font-mono font-semibold text-slate-800">
                                            {r.work_date}
                                        </span>{' '}
                                        — <strong>{r.employee_name}</strong> ({r.employee_number}) ·{' '}
                                        {r.is_day_off ? (
                                            <span className="rounded bg-amber-50 px-1.5 py-0.5 font-medium text-amber-800">
                                                DAY OFF
                                            </span>
                                        ) : (
                                            <span>{r.shift_name}</span>
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.delete(`/attendance/rosters/${r.id}`, {
                                                preserveScroll: true,
                                            })
                                        }
                                        className="text-slate-400 hover:text-rose-600"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 5: HOLIDAYS */}
            {tab === 'holidays' && canManage && (
                <div className="space-y-5">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            holidayForm.post('/attendance/holidays', {
                                preserveScroll: true,
                                onSuccess: () => holidayForm.reset('holiday_date', 'name'),
                            });
                        }}
                        className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
                    >
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Tambah Hari Libur Nasional / Regional Cabang / Cuti Bersama
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-5">
                            <select
                                value={holidayForm.data.company_id}
                                onChange={(e) => holidayForm.setData('company_id', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                {companies.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                            <select
                                value={holidayForm.data.branch_id}
                                onChange={(e) => holidayForm.setData('branch_id', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            >
                                <option value="">Semua Cabang (Nasional)</option>
                                {branches.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        Regional: {b.name}
                                    </option>
                                ))}
                            </select>
                            <input
                                type="date"
                                required
                                value={holidayForm.data.holiday_date}
                                onChange={(e) =>
                                    holidayForm.setData('holiday_date', e.target.value)
                                }
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <input
                                type="text"
                                required
                                placeholder="Nama Hari Libur"
                                value={holidayForm.data.name}
                                onChange={(e) => holidayForm.setData('name', e.target.value)}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-xs"
                            />
                            <button
                                type="submit"
                                className="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white"
                            >
                                Simpan Libur
                            </button>
                        </div>
                        <label className="mt-2.5 flex items-center gap-2 text-xs text-slate-600">
                            <input
                                type="checkbox"
                                checked={holidayForm.data.is_mass_leave}
                                onChange={(e) =>
                                    holidayForm.setData('is_mass_leave', e.target.checked)
                                }
                            />
                            Cuti Bersama (is_mass_leave)
                        </label>
                    </form>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h2 className="mb-3 text-sm font-semibold text-slate-900">
                            Kalender Hari Libur ({holidays.length})
                        </h2>
                        <div className="space-y-2 text-xs">
                            {holidays.map((h) => (
                                <div
                                    key={h.id}
                                    className="flex items-center justify-between rounded-xl border border-slate-200 p-3"
                                >
                                    <div>
                                        <span className="font-mono font-semibold text-slate-800">
                                            {h.holiday_date}
                                        </span>{' '}
                                        — <strong>{h.name}</strong>{' '}
                                        <span className="text-slate-500">
                                            ({h.branch_name ?? 'Seluruh Cabang'})
                                        </span>
                                        {h.is_mass_leave && (
                                            <span className="ml-2 rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-medium text-sky-700">
                                                Cuti Bersama
                                            </span>
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.delete(`/attendance/holidays/${h.id}`, {
                                                preserveScroll: true,
                                            })
                                        }
                                        className="text-slate-400 hover:text-rose-600"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
