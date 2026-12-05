import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Calendar,
    CalendarDays,
    Camera,
    CheckCircle2,
    ChevronDown,
    Clock,
    Compass,
    Loader2,
    LogIn,
    LogOut,
    MapPin,
    Moon,
    RefreshCw,
    Sliders,
    Trash2,
    UserCheck,
} from 'lucide-react';
import { type FormEvent, useCallback, useEffect, useMemo, useState } from 'react';
import AttendanceMap, { type MapOfficeLocation } from '@/Components/AttendanceMap';
import SelfieCameraModal from '@/Components/SelfieCameraModal';
import AppLayout from '@/Layouts/AppLayout';
import { getTabFromUrl } from '@/lib/urlTab';
import type { SharedPageProps } from '@/types';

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

interface TodayStatusItem {
    attendance_id: number;
    status: 'clocked_in' | 'clocked_out';
    clock_in_local: string | null;
    clock_out_local: string | null;
    attendance_type_label: string | null;
    is_offsite_in: boolean;
    approval_status: string;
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
        clock_in_local?: string | null;
        clock_in_utc: string | null;
    }[];
    todayStatuses: Record<string, TodayStatusItem>;
    officeLocations: MapOfficeLocation[];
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

const ATT_TAB_LABELS: Record<AttTab, string> = {
    clock: 'Absensi Web & Rekap',
    shifts: 'Pola Kerja & Shift',
    emp_shifts: 'Shift Karyawan',
    rosters: 'Roster Harian',
    holidays: 'Hari Libur',
};

const approvalColors: Record<string, string> = {
    auto_approved: 'bg-emerald-50 text-emerald-700',
    approved: 'bg-emerald-50 text-emerald-700',
    pending: 'bg-amber-50 text-amber-800',
    rejected: 'bg-rose-50 text-rose-700',
};

function haversineMeters(lat1: number, lng1: number, lat2: number, lng2: number): number {
    const R = 6371000;
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLng = ((lng2 - lng1) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((lat1 * Math.PI) / 180) *
            Math.cos((lat2 * Math.PI) / 180) *
            Math.sin(dLng / 2) *
            Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
    return Math.round(R * c);
}

function formatDistance(meters: number | null): string {
    if (meters === null) {
        return '—';
    }
    return meters >= 1000 ? `${(meters / 1000).toFixed(2)} km` : `${meters} m`;
}

interface PendingCameraAction {
    action: 'clock_in' | 'clock_out';
    attendanceId?: number;
    latitude: number;
    longitude: number;
    distanceLabel: string | null;
}

export default function AttendanceIndex({
    canManage,
    canClock,
    myActivePeriodId,
    filters,
    attendances,
    openAttendances,
    todayStatuses,
    officeLocations,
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
    const page = usePage<SharedPageProps>();
    const allowedTabs: AttTab[] = canManage
        ? ['clock', 'shifts', 'emp_shifts', 'rosters', 'holidays']
        : ['clock'];
    const tab = getTabFromUrl<AttTab>(page.url, allowedTabs, 'clock');

    const [gpsStatus, setGpsStatus] = useState<string>('');
    const [actionLoading, setActionLoading] = useState(false);
    const [actionError, setActionError] = useState<string | null>(null);
    const [dateFilter, setDateFilter] = useState(filters.date);
    const [adjustingId, setAdjustingId] = useState<number | null>(null);
    const [showAdvanced, setShowAdvanced] = useState(false);
    const [useManualCoords, setUseManualCoords] = useState(false);
    const [nowClock, setNowClock] = useState<Date>(() => new Date());

    const [userCoords, setUserCoords] = useState<{
        latitude: number;
        longitude: number;
        accuracy?: number | null;
        source: 'gps' | 'ip' | 'manual';
    } | null>(null);

    const [cameraAction, setCameraAction] = useState<PendingCameraAction | null>(null);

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
        latitude: officeLocations[0] ? String(officeLocations[0].latitude) : '-6.2250138',
        longitude: officeLocations[0] ? String(officeLocations[0].longitude) : '106.8095679',
        selfie: null,
        notes: '',
    });

    // Live ticking clock on clock tab
    useEffect(() => {
        if (tab !== 'clock') {
            return;
        }
        const interval = window.setInterval(() => setNowClock(new Date()), 1000);
        return () => window.clearInterval(interval);
    }, [tab]);

    const selectedEmployee = useMemo(
        () =>
            activeEmployees.find(
                (emp) => String(emp.employment_period_id) === clockForm.data.employment_period_id
            ) ?? null,
        [activeEmployees, clockForm.data.employment_period_id]
    );

    const relevantOffices = useMemo(() => {
        if (selectedEmployee) {
            const branchOffices = officeLocations.filter(
                (o) => o.branch_id === selectedEmployee.branch_id
            );
            if (branchOffices.length > 0) {
                return branchOffices;
            }
        }
        return officeLocations;
    }, [officeLocations, selectedEmployee]);

    const activeCoords = useMemo(() => {
        if (useManualCoords) {
            const lat = Number.parseFloat(clockForm.data.latitude);
            const lng = Number.parseFloat(clockForm.data.longitude);
            if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
                return { latitude: lat, longitude: lng, accuracy: null, source: 'manual' as const };
            }
        }
        return userCoords;
    }, [useManualCoords, clockForm.data.latitude, clockForm.data.longitude, userCoords]);

    const geofenceEval = useMemo(() => {
        if (!activeCoords || relevantOffices.length === 0) {
            return {
                nearestOffice: relevantOffices[0] ?? null,
                distanceMeters: null as number | null,
                isWithinRadius: null as boolean | null,
            };
        }

        let nearest = relevantOffices[0];
        let minDist = Number.POSITIVE_INFINITY;
        for (const office of relevantOffices) {
            const dist = haversineMeters(
                activeCoords.latitude,
                activeCoords.longitude,
                office.latitude,
                office.longitude
            );
            if (dist < minDist) {
                minDist = dist;
                nearest = office;
            }
        }

        return {
            nearestOffice: nearest,
            distanceMeters: minDist,
            isWithinRadius: minDist <= nearest.radius_meters,
        };
    }, [activeCoords, relevantOffices]);

    const selectedTodayStatus = clockForm.data.employment_period_id
        ? (todayStatuses[clockForm.data.employment_period_id] ?? null)
        : null;

    const selectedOpenAttendance = useMemo(
        () =>
            openAttendances.find(
                (oa) => String(oa.employment_period_id) === clockForm.data.employment_period_id
            ) ?? null,
        [openAttendances, clockForm.data.employment_period_id]
    );

    const evaluatePointAgainstOffices = useCallback(
        (lat: number, lng: number, branchId?: number | null) => {
            const pool =
                branchId != null
                    ? officeLocations.filter((o) => o.branch_id === branchId)
                    : relevantOffices;
            const list = pool.length > 0 ? pool : relevantOffices;

            if (list.length === 0) {
                return { office: null, distance: null as number | null, isWithinRadius: false };
            }

            let nearest = list[0];
            let minDist = Number.POSITIVE_INFINITY;
            for (const office of list) {
                const d = haversineMeters(lat, lng, office.latitude, office.longitude);
                if (d < minDist) {
                    minDist = d;
                    nearest = office;
                }
            }
            return {
                office: nearest,
                distance: minDist,
                isWithinRadius: minDist <= nearest.radius_meters,
            };
        },
        [officeLocations, relevantOffices]
    );

    const fetchIpLocation = useCallback(async () => {
        const endpoints = [
            async () => {
                const res = await fetch('https://get.geojs.io/v1/ip/geo.json');
                if (!res.ok) return null;
                const d = await res.json();
                const lat = Number.parseFloat(d.latitude);
                const lng = Number.parseFloat(d.longitude);
                return !Number.isNaN(lat) && !Number.isNaN(lng)
                    ? { latitude: lat, longitude: lng }
                    : null;
            },
            async () => {
                const res = await fetch('https://ipwho.is/');
                if (!res.ok) return null;
                const d = await res.json();
                if (d.success === false) return null;
                const lat = Number(d.latitude);
                const lng = Number(d.longitude);
                return !Number.isNaN(lat) && !Number.isNaN(lng)
                    ? { latitude: lat, longitude: lng }
                    : null;
            },
        ];

        for (const fn of endpoints) {
            try {
                const coords = await fn();
                if (coords) {
                    return coords;
                }
            } catch {
                // try next provider
            }
        }
        return null;
    }, []);

    const acquireCoordinates = useCallback(
        async (silent = false): Promise<{ latitude: number; longitude: number; source: 'gps' | 'ip' | 'manual' } | null> => {
            if (useManualCoords) {
                const lat = Number.parseFloat(clockForm.data.latitude);
                const lng = Number.parseFloat(clockForm.data.longitude);
                if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
                    return { latitude: lat, longitude: lng, source: 'manual' };
                }
            }

            if (navigator.geolocation) {
                if (!silent) {
                    setGpsStatus('Mencari lokasi GPS perangkat...');
                }
                try {
                    const pos = await new Promise<GeolocationPosition>((resolve, reject) => {
                        navigator.geolocation.getCurrentPosition(resolve, reject, {
                            enableHighAccuracy: true,
                            timeout: 8000,
                            maximumAge: 15000,
                        });
                    });
                    const lat = Number(pos.coords.latitude.toFixed(7));
                    const lng = Number(pos.coords.longitude.toFixed(7));
                    setUserCoords({
                        latitude: lat,
                        longitude: lng,
                        accuracy: pos.coords.accuracy,
                        source: 'gps',
                    });
                    clockForm.setData((prev) => ({
                        ...prev,
                        latitude: lat.toFixed(7),
                        longitude: lng.toFixed(7),
                    }));
                    setGpsStatus(`GPS akurat (±${Math.round(pos.coords.accuracy)} m)`);
                    return { latitude: lat, longitude: lng, source: 'gps' };
                } catch {
                    // Fallback to IP Geolocation (like FINAL HRIS)
                }
            }

            if (!silent) {
                setGpsStatus('GPS tidak tersedia. Mencoba lokasi via IP...');
            }
            const ipLoc = await fetchIpLocation();
            if (ipLoc) {
                const lat = Number(ipLoc.latitude.toFixed(7));
                const lng = Number(ipLoc.longitude.toFixed(7));
                setUserCoords({
                    latitude: lat,
                    longitude: lng,
                    accuracy: null,
                    source: 'ip',
                });
                clockForm.setData((prev) => ({
                    ...prev,
                    latitude: lat.toFixed(7),
                    longitude: lng.toFixed(7),
                }));
                setGpsStatus('Lokasi terdeteksi melalui IP-Geolocation');
                return { latitude: lat, longitude: lng, source: 'ip' };
            }

            if (!silent) {
                setGpsStatus('Lokasi gagal dideteksi otomatis.');
            }
            return null;
        },
        [useManualCoords, clockForm.data.latitude, clockForm.data.longitude, fetchIpLocation]
    );

    // Passive initial GPS acquisition on mount so map immediately shows user pin
    useEffect(() => {
        if (tab === 'clock' && canClock) {
            void acquireCoordinates(true);
        }
    }, [tab, canClock]);

    const adjustForm = useForm({
        clock_in_time: '08:00',
        clock_out_time: '17:00',
        reason: '',
    });

    const [showManualHr, setShowManualHr] = useState(false);
    const manualHrForm = useForm({
        employment_period_id: activeEmployees[0]?.employment_period_id
            ? String(activeEmployees[0].employment_period_id)
            : '',
        work_date: new Date().toISOString().slice(0, 10),
        attendance_type_id: attendanceTypes[0]?.id ? String(attendanceTypes[0].id) : '',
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

    const detectGps = async () => {
        setActionError(null);
        setUseManualCoords(false);
        setActionLoading(true);
        await acquireCoordinates(false);
        setActionLoading(false);
    };

    const executeClockInPost = (latitude: number, longitude: number, selfie: File | null) => {
        setActionLoading(true);
        setActionError(null);
        router.post(
            '/attendance/clock-in',
            {
                employment_period_id: clockForm.data.employment_period_id,
                attendance_type_id: clockForm.data.attendance_type_id,
                latitude: latitude.toFixed(7),
                longitude: longitude.toFixed(7),
                selfie,
                notes: clockForm.data.notes,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    clockForm.reset('selfie', 'notes');
                    setGpsStatus('Clock-In berhasil dicatat.');
                },
                onError: (errors) => {
                    const msg =
                        errors.selfie ??
                        errors.employment_period_id ??
                        errors.attendance_type_id ??
                        errors.latitude ??
                        'Gagal mencatat clock-in.';
                    setActionError(msg);
                    // If server insists selfie is required (boundary edge case), open camera modal automatically
                    if (errors.selfie && !selfie) {
                        setCameraAction({
                            action: 'clock_in',
                            latitude,
                            longitude,
                            distanceLabel: 'Di luar radius server',
                        });
                    }
                },
                onFinish: () => setActionLoading(false),
            }
        );
    };

    const executeClockOutPost = (
        attendanceId: number,
        latitude: number,
        longitude: number,
        selfie: File | null
    ) => {
        setActionLoading(true);
        setActionError(null);
        router.post(
            `/attendance/${attendanceId}/clock-out`,
            {
                latitude: latitude.toFixed(7),
                longitude: longitude.toFixed(7),
                selfie,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    clockForm.reset('selfie');
                    setGpsStatus('Clock-Out berhasil dicatat.');
                },
                onError: (errors) => {
                    const msg = errors.selfie ?? errors.latitude ?? 'Gagal mencatat clock-out.';
                    setActionError(msg);
                    if (errors.selfie && !selfie) {
                        setCameraAction({
                            action: 'clock_out',
                            attendanceId,
                            latitude,
                            longitude,
                            distanceLabel: 'Di luar radius server',
                        });
                    }
                },
                onFinish: () => setActionLoading(false),
            }
        );
    };

    const handleSmartClockAction = async (
        action: 'clock_in' | 'clock_out',
        overrideAttendanceId?: number,
        overrideBranchId?: number | null
    ) => {
        setActionError(null);

        if (action === 'clock_in' && canManage && !clockForm.data.employment_period_id) {
            setActionError('Silakan pilih karyawan aktif terlebih dahulu.');
            return;
        }

        const targetAttendanceId = overrideAttendanceId ?? selectedOpenAttendance?.id;
        if (action === 'clock_out' && !targetAttendanceId) {
            setActionError('Belum ada sesi clock-in aktif untuk dilakukan clock-out.');
            return;
        }

        setActionLoading(true);
        const coords = await acquireCoordinates(false);

        if (!coords) {
            setActionLoading(false);
            const proceed = window.confirm(
                'Lokasi gagal dideteksi otomatis. Lanjut absensi sebagai Luar Kantor dengan swafoto?'
            );
            if (!proceed) {
                return;
            }
            const fallbackLat = Number.parseFloat(clockForm.data.latitude) || 0;
            const fallbackLng = Number.parseFloat(clockForm.data.longitude) || 0;
            setCameraAction({
                action,
                attendanceId: targetAttendanceId,
                latitude: fallbackLat,
                longitude: fallbackLng,
                distanceLabel: 'GPS tidak terdeteksi',
            });
            return;
        }

        const evalResult = evaluatePointAgainstOffices(
            coords.latitude,
            coords.longitude,
            overrideBranchId ?? selectedEmployee?.branch_id
        );

        if (evalResult.isWithinRadius) {
            setGpsStatus(
                `Lokasi: Di Dalam Radius ${evalResult.office?.name ?? 'Kantor'} (${formatDistance(evalResult.distance)}). Memproses...`
            );
            if (action === 'clock_in') {
                executeClockInPost(coords.latitude, coords.longitude, null);
            } else if (targetAttendanceId) {
                executeClockOutPost(targetAttendanceId, coords.latitude, coords.longitude, null);
            }
        } else {
            setActionLoading(false);
            setGpsStatus(
                `Di luar radius kantor (${formatDistance(evalResult.distance)}). Membuka kamera swafoto...`
            );
            setCameraAction({
                action,
                attendanceId: targetAttendanceId,
                latitude: coords.latitude,
                longitude: coords.longitude,
                distanceLabel: formatDistance(evalResult.distance),
            });
        }
    };

    const handleCameraCapture = (file: File) => {
        if (!cameraAction) {
            return;
        }
        const pending = cameraAction;
        setCameraAction(null);

        if (pending.action === 'clock_in') {
            executeClockInPost(pending.latitude, pending.longitude, file);
        } else if (pending.attendanceId) {
            executeClockOutPost(pending.attendanceId, pending.latitude, pending.longitude, file);
        }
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

    const greetingName =
        selectedEmployee?.full_name ??
        page.props.auth.user?.employee_name ??
        page.props.auth.user?.email ??
        'Karyawan';

    const todayStatusText = selectedTodayStatus
        ? selectedTodayStatus.status === 'clocked_out'
            ? `Sudah Clock Out (${selectedTodayStatus.clock_out_local ?? '—'})`
            : `Sudah Clock In (${selectedTodayStatus.clock_in_local ?? '—'})`
        : 'Belum Absen Hari Ini';

    const todayStatusBadgeCls = selectedTodayStatus
        ? selectedTodayStatus.status === 'clocked_out'
            ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20'
            : 'bg-amber-50 text-amber-800 ring-amber-600/20'
        : 'bg-slate-100 text-slate-700 ring-slate-500/20';

    return (
        <AppLayout title="Absensi & Shift" subtitle={ATT_TAB_LABELS[tab]}>
            <Head title={`Absensi & Shift - ${ATT_TAB_LABELS[tab]}`} />

            {/* Live Front-Camera Selfie Modal (auto-opened when outside geofence radius) */}
            <SelfieCameraModal
                open={cameraAction !== null}
                actionLabel={cameraAction?.action === 'clock_out' ? 'Clock Out' : 'Clock In'}
                distanceLabel={cameraAction?.distanceLabel ?? null}
                onCapture={handleCameraCapture}
                onClose={() => {
                    setCameraAction(null);
                    setGpsStatus('Swafoto dibatalkan.');
                }}
            />

            {/* TAB 1: CLOCK-IN/OUT & DAILY LOG */}
            {tab === 'clock' && (
                <div className="space-y-6">
                    {canClock && (
                        <div className="grid gap-6 lg:grid-cols-12">
                            {/* Left: Live Geofence Map (inspired by FINAL HRIS) */}
                            <div className="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs lg:col-span-7">
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                                    <div className="flex items-center gap-2">
                                        <MapPin className="h-4 w-4 text-orange-500" />
                                        <div>
                                            <p className="text-xs font-semibold text-slate-900">
                                                Peta Lokasi & Radius Geofence Kantor
                                            </p>
                                            <p className="text-[11px] text-slate-500">
                                                {geofenceEval.nearestOffice
                                                    ? `${geofenceEval.nearestOffice.name} (Radius ${geofenceEval.nearestOffice.radius_meters} m)`
                                                    : 'Belum ada titik geofence kantor terdaftar'}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {geofenceEval.isWithinRadius !== null && (
                                            <span
                                                className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset ${
                                                    geofenceEval.isWithinRadius
                                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20'
                                                        : 'bg-amber-50 text-amber-800 ring-amber-600/20'
                                                }`}
                                            >
                                                {geofenceEval.isWithinRadius
                                                    ? `Di Kantor · ${formatDistance(geofenceEval.distanceMeters)}`
                                                    : `Luar Radius · ${formatDistance(geofenceEval.distanceMeters)}`}
                                            </span>
                                        )}
                                        <button
                                            type="button"
                                            disabled={actionLoading}
                                            onClick={() => void detectGps()}
                                            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                            title="Deteksi ulang GPS perangkat"
                                        >
                                            <RefreshCw
                                                className={`h-3.5 w-3.5 ${actionLoading ? 'animate-spin' : ''}`}
                                            />
                                            GPS
                                        </button>
                                    </div>
                                </div>

                                <div className="relative flex-1 p-3">
                                    <AttendanceMap
                                        offices={relevantOffices}
                                        userLocation={activeCoords}
                                        isWithinRadius={geofenceEval.isWithinRadius}
                                        nearestDistanceMeters={geofenceEval.distanceMeters}
                                    />
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/70 px-4 py-2.5 text-[11px] text-slate-600">
                                    <span className="flex items-center gap-1.5">
                                        <Compass className="h-3.5 w-3.5 text-sky-600" />
                                        {activeCoords
                                            ? `${activeCoords.latitude.toFixed(6)}, ${activeCoords.longitude.toFixed(6)} (${
                                                  activeCoords.source === 'gps'
                                                      ? 'GPS'
                                                      : activeCoords.source === 'ip'
                                                        ? 'IP Fallback'
                                                        : 'Manual'
                                              })`
                                            : 'Menunggu deteksi lokasi...'}
                                    </span>
                                    <span>
                                        {geofenceEval.isWithinRadius === false
                                            ? 'Kamera swafoto akan terbuka otomatis saat absen'
                                            : 'Dalam radius: absensi langsung tanpa swafoto'}
                                    </span>
                                </div>
                            </div>

                            {/* Right: Smart Clock-In / Clock-Out Control Card (inspired by FINAL HRIS) */}
                            <div className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:col-span-5">
                                <div className="space-y-4">
                                    {/* Greeting + Live Clock */}
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <p className="text-xs font-medium text-slate-500">
                                                {nowClock.toLocaleDateString('id-ID', {
                                                    weekday: 'long',
                                                    day: 'numeric',
                                                    month: 'long',
                                                    year: 'numeric',
                                                })}
                                            </p>
                                            <h2 className="mt-0.5 text-lg font-bold tracking-tight text-slate-900">
                                                Hi, {greetingName}!
                                            </h2>
                                        </div>
                                        <div className="rounded-xl bg-slate-900 px-3 py-1.5 text-right font-mono text-sm font-bold text-white">
                                            {nowClock.toLocaleTimeString('id-ID', {
                                                hour: '2-digit',
                                                minute: '2-digit',
                                                second: '2-digit',
                                            })}
                                        </div>
                                    </div>

                                    {/* Today Status Banner */}
                                    <div className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5">
                                        <span className="text-xs font-medium text-slate-600">
                                            Status Hari Ini
                                        </span>
                                        <span
                                            className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ${todayStatusBadgeCls}`}
                                        >
                                            {todayStatusText}
                                        </span>
                                    </div>

                                    {/* Employee (Admin) & Attendance Type */}
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {canManage && (
                                            <div className="sm:col-span-2">
                                                <label className="text-xs font-medium text-slate-600">
                                                    Karyawan Aktif
                                                </label>
                                                <select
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

                                        <div className="sm:col-span-2">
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
                                    </div>

                                    {/* Primary Action Buttons (Clock In & Clock Out — FINAL HRIS style) */}
                                    <div className="space-y-2.5 pt-1">
                                        <button
                                            type="button"
                                            disabled={actionLoading}
                                            onClick={() => void handleSmartClockAction('clock_in')}
                                            className="flex w-full items-center justify-center gap-2 rounded-xl bg-orange-500 px-4 py-3 text-sm font-semibold text-white shadow-xs transition hover:bg-orange-600 disabled:cursor-not-allowed disabled:opacity-60"
                                        >
                                            {actionLoading ? (
                                                <Loader2 className="h-4 w-4 animate-spin" />
                                            ) : (
                                                <LogIn className="h-4 w-4" />
                                            )}
                                            {actionLoading ? 'Memproses Lokasi...' : 'Clock In'}
                                        </button>

                                        <button
                                            type="button"
                                            disabled={actionLoading || !selectedOpenAttendance}
                                            onClick={() => void handleSmartClockAction('clock_out')}
                                            className="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-orange-500 bg-white px-4 py-2.5 text-sm font-semibold text-orange-600 transition hover:bg-orange-50 disabled:cursor-not-allowed disabled:border-slate-200 disabled:text-slate-400 disabled:hover:bg-white"
                                        >
                                            <LogOut className="h-4 w-4" />
                                            Clock Out
                                            {selectedOpenAttendance?.clock_in_local
                                                ? ` (Masuk ${selectedOpenAttendance.clock_in_local})`
                                                : ''}
                                        </button>
                                    </div>

                                    {/* Live Status & Error Feedback */}
                                    {gpsStatus && (
                                        <p className="text-center text-xs text-slate-600">
                                            {gpsStatus}
                                        </p>
                                    )}

                                    {actionError && (
                                        <div className="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700">
                                            {actionError}
                                        </div>
                                    )}
                                </div>

                                {/* Collapsible Notes & Manual Coordinate Override */}
                                <div className="mt-4 border-t border-slate-100 pt-3">
                                    <button
                                        type="button"
                                        onClick={() => setShowAdvanced((v) => !v)}
                                        className="flex w-full items-center justify-between text-xs font-medium text-slate-500 hover:text-slate-800"
                                    >
                                        <span>Catatan & Koordinat Manual (Opsional)</span>
                                        <ChevronDown
                                            className={`h-4 w-4 transition-transform ${showAdvanced ? 'rotate-180' : ''}`}
                                        />
                                    </button>

                                    {showAdvanced && (
                                        <div className="mt-3 space-y-2.5">
                                            <input
                                                type="text"
                                                placeholder="Catatan tambahan (opsional)..."
                                                value={clockForm.data.notes}
                                                onChange={(e) =>
                                                    clockForm.setData('notes', e.target.value)
                                                }
                                                className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                                            />
                                            <label className="flex items-center gap-2 text-xs text-slate-600">
                                                <input
                                                    type="checkbox"
                                                    checked={useManualCoords}
                                                    onChange={(e) =>
                                                        setUseManualCoords(e.target.checked)
                                                    }
                                                />
                                                Gunakan koordinat manual (tanpa auto-GPS)
                                            </label>
                                            {useManualCoords && (
                                                <div className="grid grid-cols-2 gap-2">
                                                    <input
                                                        type="number"
                                                        step="0.0000001"
                                                        placeholder="Latitude"
                                                        value={clockForm.data.latitude}
                                                        onChange={(e) =>
                                                            clockForm.setData(
                                                                'latitude',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs"
                                                    />
                                                    <input
                                                        type="number"
                                                        step="0.0000001"
                                                        placeholder="Longitude"
                                                        value={clockForm.data.longitude}
                                                        onChange={(e) =>
                                                            clockForm.setData(
                                                                'longitude',
                                                                e.target.value
                                                            )
                                                        }
                                                        className="rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs"
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Open Clock-Out Sessions Strip (shown when there are active sessions) */}
                    {canClock && openAttendances.length > 0 && (
                        <div className="rounded-2xl border border-amber-200 bg-amber-50/40 p-4 shadow-xs">
                            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h2 className="flex items-center gap-1.5 text-xs font-semibold text-amber-900">
                                    <LogOut className="h-4 w-4 text-amber-600" /> Sesi Aktif Menunggu
                                    Clock-Out ({openAttendances.length})
                                </h2>
                                <Link
                                    href="/requests?tab=correction"
                                    className="text-xs font-medium text-amber-800 underline hover:text-amber-950"
                                >
                                    Lupa Clock-In / Clock-Out? Ajukan Koreksi Absensi →
                                </Link>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {openAttendances.map((oa) => {
                                    const emp = activeEmployees.find(
                                        (e) => e.employment_period_id === oa.employment_period_id
                                    );
                                    return (
                                        <div
                                            key={oa.id}
                                            className="flex items-center justify-between gap-3 rounded-xl border border-amber-200 bg-white p-3 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-semibold text-slate-900">
                                                    {oa.employee_name} ({oa.employee_number})
                                                </p>
                                                <p className="text-[11px] text-slate-500">
                                                    {oa.work_date} · {oa.shift_name}
                                                    {oa.clock_in_local
                                                        ? ` · Masuk ${oa.clock_in_local}`
                                                        : ''}
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                disabled={actionLoading}
                                                onClick={() =>
                                                    void handleSmartClockAction(
                                                        'clock_out',
                                                        oa.id,
                                                        emp?.branch_id ?? null
                                                    )
                                                }
                                                className="shrink-0 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                                            >
                                                Clock Out
                                            </button>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* HR Manual Past-Date Attendance Entry */}
                    {canManage && (
                        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                            <button
                                type="button"
                                onClick={() => setShowManualHr((v) => !v)}
                                className="flex w-full items-center justify-between text-left"
                            >
                                <div>
                                    <p className="text-xs font-semibold text-slate-900">
                                        Input Kehadiran Manual HR (Tanggal Lampau / Lupa Clock-In)
                                    </p>
                                    <p className="text-[11px] text-slate-500">
                                        Khusus HR: catat kehadiran manual untuk tanggal kosong
                                        dengan jejak audit lengkap di attendance_adjustments &
                                        audit_logs.
                                    </p>
                                </div>
                                <ChevronDown
                                    className={`h-4 w-4 text-slate-500 transition-transform ${showManualHr ? 'rotate-180' : ''}`}
                                />
                            </button>

                            {showManualHr && (
                                <form
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        manualHrForm.post('/attendance/manual', {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                manualHrForm.reset('reason');
                                                setShowManualHr(false);
                                            },
                                        });
                                    }}
                                    className="mt-4 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-3"
                                >
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Karyawan Aktif
                                        </label>
                                        <select
                                            required
                                            value={manualHrForm.data.employment_period_id}
                                            onChange={(e) =>
                                                manualHrForm.setData(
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
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Tanggal Kerja
                                        </label>
                                        <input
                                            type="date"
                                            required
                                            max={new Date().toISOString().slice(0, 10)}
                                            value={manualHrForm.data.work_date}
                                            onChange={(e) =>
                                                manualHrForm.setData('work_date', e.target.value)
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Tipe Kehadiran
                                        </label>
                                        <select
                                            value={manualHrForm.data.attendance_type_id}
                                            onChange={(e) =>
                                                manualHrForm.setData(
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
                                            Jam Masuk
                                        </label>
                                        <input
                                            type="time"
                                            required
                                            value={manualHrForm.data.clock_in_time}
                                            onChange={(e) =>
                                                manualHrForm.setData(
                                                    'clock_in_time',
                                                    e.target.value
                                                )
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Jam Pulang (Opsional)
                                        </label>
                                        <input
                                            type="time"
                                            value={manualHrForm.data.clock_out_time}
                                            onChange={(e) =>
                                                manualHrForm.setData(
                                                    'clock_out_time',
                                                    e.target.value
                                                )
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label className="text-xs font-medium text-slate-600">
                                            Alasan Input Manual (Wajib)
                                        </label>
                                        <input
                                            type="text"
                                            required
                                            placeholder="Contoh: Karyawan hadir, lupa clock-in..."
                                            value={manualHrForm.data.reason}
                                            onChange={(e) =>
                                                manualHrForm.setData('reason', e.target.value)
                                            }
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                        />
                                    </div>
                                    {(manualHrForm.errors.work_date ||
                                        manualHrForm.errors.clock_out_time ||
                                        manualHrForm.errors.reason) && (
                                        <p className="text-xs font-medium text-rose-600 sm:col-span-3">
                                            {manualHrForm.errors.work_date ??
                                                manualHrForm.errors.clock_out_time ??
                                                manualHrForm.errors.reason}
                                        </p>
                                    )}
                                    <div className="sm:col-span-3">
                                        <button
                                            type="submit"
                                            disabled={manualHrForm.processing}
                                            className="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                                        >
                                            {manualHrForm.processing
                                                ? 'Menyimpan...'
                                                : 'Simpan Kehadiran Manual'}
                                        </button>
                                    </div>
                                </form>
                            )}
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
