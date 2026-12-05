<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceFlag;
use App\Models\BusinessTrip;
use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\Holiday;
use App\Models\LeaveRequestDay;
use App\Models\Notification;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Models\User;
use App\Models\WorkSystem;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * Core domain logic for Modul 5:
 * - Server-side Haversine GPS distance validation against office_locations
 * - Priority shift resolution: shift_rosters ALWAYS overrides employee_shifts
 * - Branch timezone work_date computation (including overnight shifts)
 * - Late, early-out, break-adjusted worked_minutes & anomaly flag generation
 */
final class AttendanceService
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    public function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $radLat1 = deg2rad($lat1);
        $radLat2 = deg2rad($lat2);
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLng = deg2rad($lng2 - $lng1);

        $a = sin($deltaLat / 2) ** 2
            + cos($radLat1) * cos($radLat2) * sin($deltaLng / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return (int) round(self::EARTH_RADIUS_METERS * $c);
    }

    /**
     * Find the nearest active office location for a branch and check geofence radius.
     *
     * @return array{office: ?OfficeLocation, distance_meters: ?int, is_within_radius: bool}
     */
    public function matchNearestOffice(int $branchId, float $lat, float $lng): array
    {
        $offices = OfficeLocation::query()
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->get();

        if ($offices->isEmpty()) {
            return [
                'office' => null,
                'distance_meters' => null,
                'is_within_radius' => false,
            ];
        }

        $nearest = null;
        $minDistance = PHP_INT_MAX;

        foreach ($offices as $office) {
            $dist = $this->haversineMeters($lat, $lng, (float) $office->latitude, (float) $office->longitude);
            if ($dist < $minDistance) {
                $minDistance = $dist;
                $nearest = $office;
            }
        }

        return [
            'office' => $nearest,
            'distance_meters' => $minDistance,
            'is_within_radius' => $nearest !== null && $minDistance <= (int) $nearest->radius_meters,
        ];
    }

    /**
     * Resolve effective shift for a given employment_period and work_date.
     * Priority rule (spec Section 4.5): shift_rosters ALWAYS overrides employee_shifts.
     *
     * @return array{shift: ?Shift, work_system: ?WorkSystem, is_day_off: bool, source: string}
     */
    public function resolveScheduleForDate(EmploymentPeriod $period, string $workDate): array
    {
        $roster = ShiftRoster::query()
            ->with('shift')
            ->where('employment_period_id', $period->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if ($roster !== null) {
            return [
                'shift' => $roster->is_day_off ? null : $roster->shift,
                'work_system' => null,
                'is_day_off' => (bool) $roster->is_day_off,
                'source' => 'shift_roster',
            ];
        }

        $empShift = EmployeeShift::query()
            ->with(['shift', 'workSystem'])
            ->where('employment_period_id', $period->id)
            ->whereDate('effective_from', '<=', $workDate)
            ->where(function ($q) use ($workDate): void {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $workDate);
            })
            ->orderByDesc('effective_from')
            ->first();

        if ($empShift !== null) {
            $isoDay = Carbon::parse($workDate)->dayOfWeekIso;
            $isDayOff = $empShift->workSystem !== null
                ? ! $empShift->workSystem->isWorkingDayIso($isoDay)
                : false;

            return [
                'shift' => $empShift->shift,
                'work_system' => $empShift->workSystem,
                'is_day_off' => $isDayOff,
                'source' => 'employee_shift',
            ];
        }

        // Fallback to first active company shift if employee_shift not yet assigned
        $defaultShift = Shift::query()
            ->where('company_id', $period->company_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        return [
            'shift' => $defaultShift,
            'work_system' => null,
            'is_day_off' => false,
            'source' => $defaultShift ? 'company_default' : 'none',
        ];
    }

    /**
     * Compute late_minutes, early_out_minutes, and break-adjusted worked_minutes.
     * Supports overnight shifts (end_time < start_time, is_overnight = 1) and branch time zones.
     *
     * @return array{late_minutes: int, early_out_minutes: int, worked_minutes: int}
     */
    public function calculateMetrics(
        Shift $shift,
        string $workDate,
        string $branchTimeZone,
        ?Carbon $clockInUtc,
        ?Carbon $clockOutUtc,
    ): array {
        $tz = $branchTimeZone ?: 'Asia/Jakarta';
        $shiftStartLocal = Carbon::parse("{$workDate} {$shift->start_time}", $tz);
        $shiftEndLocal = Carbon::parse("{$workDate} {$shift->end_time}", $tz);

        if ($shift->is_overnight || $shiftEndLocal->lte($shiftStartLocal)) {
            $shiftEndLocal->addDay();
        }

        $lateMinutes = 0;
        $earlyOutMinutes = 0;
        $workedMinutes = 0;

        if ($clockInUtc !== null && ! $shift->is_flexible) {
            $clockInLocal = $clockInUtc->copy()->setTimezone($tz);
            $graceDeadline = $shiftStartLocal->copy()->addMinutes((int) $shift->grace_minutes);
            if ($clockInLocal->gt($graceDeadline)) {
                $lateMinutes = (int) $shiftStartLocal->diffInMinutes($clockInLocal);
            }
        }

        if ($clockOutUtc !== null && ! $shift->is_flexible) {
            $clockOutLocal = $clockOutUtc->copy()->setTimezone($tz);
            if ($clockOutLocal->lt($shiftEndLocal)) {
                $earlyOutMinutes = (int) $clockOutLocal->diffInMinutes($shiftEndLocal);
            }
        }

        if ($clockInUtc !== null && $clockOutUtc !== null && $clockOutUtc->gte($clockInUtc)) {
            $grossMinutes = (int) $clockInUtc->diffInMinutes($clockOutUtc);
            $breakDeduction = 0;

            if ($shift->break_start_time && $shift->break_end_time) {
                $breakStartLocal = Carbon::parse("{$workDate} {$shift->break_start_time}", $tz);
                $breakEndLocal = Carbon::parse("{$workDate} {$shift->break_end_time}", $tz);

                if ($shift->is_overnight && $breakStartLocal->lt($shiftStartLocal)) {
                    $breakStartLocal->addDay();
                }
                if ($breakEndLocal->lte($breakStartLocal)) {
                    $breakEndLocal->addDay();
                }

                $inLocal = $clockInUtc->copy()->setTimezone($tz);
                $outLocal = $clockOutUtc->copy()->setTimezone($tz);

                $overlapStart = $inLocal->gt($breakStartLocal) ? $inLocal : $breakStartLocal;
                $overlapEnd = $outLocal->lt($breakEndLocal) ? $outLocal : $breakEndLocal;

                if ($overlapEnd->gt($overlapStart)) {
                    $breakDeduction = (int) $overlapStart->diffInMinutes($overlapEnd);
                }
            }

            $workedMinutes = max(0, $grossMinutes - $breakDeduction);
        }

        return [
            'late_minutes' => $lateMinutes,
            'early_out_minutes' => $earlyOutMinutes,
            'worked_minutes' => $workedMinutes,
        ];
    }

    /**
     * Synchronize automatic anomaly flags (LATE, EARLY_OUT, OUT_OF_RADIUS) on an attendance record.
     */
    public function syncAnomalyFlags(
        Attendance $attendance,
        string $attendanceTypeCode,
        bool $isAuthorizedRemote = false
    ): void {
        if ($attendance->late_minutes > 0) {
            $this->upsertOpenFlag(
                $attendance,
                AttendanceFlag::FLAG_LATE,
                'warning',
                "Terlambat {$attendance->late_minutes} menit"
            );
        }

        if ($attendance->early_out_minutes > 0) {
            $this->upsertOpenFlag(
                $attendance,
                AttendanceFlag::FLAG_EARLY_OUT,
                'warning',
                "Pulang lebih awal {$attendance->early_out_minutes} menit"
            );
        }

        $shouldFlagOutOfRadius = ($attendance->is_offsite_in || $attendance->is_offsite_out)
            && ! $isAuthorizedRemote
            && $attendanceTypeCode !== 'OFFSITE';

        if ($shouldFlagOutOfRadius) {
            $distText = [];
            if ($attendance->is_offsite_in) {
                $distText[] = 'Masuk: '.($attendance->distance_in_meters !== null ? "{$attendance->distance_in_meters}m" : 'di luar radius');
            }
            if ($attendance->is_offsite_out) {
                $distText[] = 'Pulang: '.($attendance->distance_out_meters !== null ? "{$attendance->distance_out_meters}m" : 'di luar radius');
            }
            $reasonPrefix = $attendanceTypeCode === 'WFH'
                ? 'WFH tanpa pengajuan disetujui / di luar radius geofence kantor'
                : ($attendanceTypeCode === 'BUSINESS_TRIP'
                    ? 'Perjalanan dinas tanpa penugasan aktif / di luar radius geofence kantor'
                    : 'Di luar radius geofence kantor');
            $this->upsertOpenFlag(
                $attendance,
                AttendanceFlag::FLAG_OUT_OF_RADIUS,
                'warning',
                $reasonPrefix.' ('.implode(', ', $distText).')'
            );
        }
    }

    /**
     * Automatically detect overdue open attendance sessions (clock_in without clock_out)
     * past their shift end + 4-hour grace window, attach MISSING_CLOCK_OUT flag,
     * and notify the employee in-app once per attendance record.
     */
    public function flagMissingClockOuts(): int
    {
        $openRows = Attendance::query()
            ->with([
                'shift',
                'employmentPeriod.activeAssignment.branch:id,time_zone',
                'employmentPeriod.employee:id,full_name',
            ])
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->get();

        $flaggedCount = 0;
        $utcNow = Carbon::now('UTC');

        foreach ($openRows as $att) {
            $tz = $att->employmentPeriod?->activeAssignment?->branch?->time_zone ?: 'Asia/Jakarta';
            $workDate = $att->work_date?->toDateString();
            if (! $workDate) {
                continue;
            }

            $isOverdue = false;
            if ($att->shift) {
                $shiftStartLocal = Carbon::parse("{$workDate} {$att->shift->start_time}", $tz);
                $shiftEndLocal = Carbon::parse("{$workDate} {$att->shift->end_time}", $tz);
                if ($att->shift->is_overnight || $shiftEndLocal->lte($shiftStartLocal)) {
                    $shiftEndLocal->addDay();
                }
                $deadlineUtc = $shiftEndLocal->copy()->addHours(4)->setTimezone('UTC');
                $isOverdue = $utcNow->gt($deadlineUtc);
            } else {
                $isOverdue = $workDate < $utcNow->copy()->setTimezone($tz)->toDateString();
            }

            if (! $isOverdue) {
                continue;
            }

            $alreadyFlagged = AttendanceFlag::query()
                ->where('attendance_id', $att->id)
                ->where('flag_code', AttendanceFlag::FLAG_MISSING_CLOCK_OUT)
                ->exists();

            if ($alreadyFlagged) {
                continue;
            }

            $shiftLabel = $att->shift?->code ?? 'SHIFT';
            AttendanceFlag::query()->create([
                'attendance_id' => $att->id,
                'flag_code' => AttendanceFlag::FLAG_MISSING_CLOCK_OUT,
                'severity' => 'warning',
                'details' => "Belum clock-out untuk {$workDate} ({$shiftLabel}). Harap ajukan Koreksi Absensi atau hubungi HR.",
                'is_resolved' => false,
                'created_at' => now(),
            ]);
            $flaggedCount++;

            // Notify employee in-app if they have a user account
            $employeeId = $att->employmentPeriod?->employee_id;
            if ($employeeId) {
                $empUser = User::query()
                    ->where('employee_id', $employeeId)
                    ->where('status', User::STATUS_ACTIVE)
                    ->first();

                if ($empUser) {
                    Notification::query()->create([
                        'user_id' => $empUser->id,
                        'channel' => 'in_app',
                        'category' => 'attendance_missing_clockout',
                        'title' => "Lupa Clock-Out ({$workDate})",
                        'body' => "Sesi absensi tanggal {$workDate} ({$shiftLabel}) belum memiliki jam pulang. Silakan ajukan Koreksi Absensi di menu Cuti & Pengajuan.",
                        'action_url' => '/requests?tab=correction',
                        'created_at' => now(),
                    ]);
                }
            }
        }

        return $flaggedCount;
    }

    /**
     * Auto-resolve any open MISSING_CLOCK_OUT flags once clock_out_at is populated.
     */
    public function resolveMissingClockOutFlags(Attendance $attendance, int $actorUserId, string $note): void
    {
        if ($attendance->clock_out_at === null) {
            return;
        }

        AttendanceFlag::query()
            ->where('attendance_id', $attendance->id)
            ->where('flag_code', AttendanceFlag::FLAG_MISSING_CLOCK_OUT)
            ->where('is_resolved', false)
            ->update([
                'is_resolved' => true,
                'resolved_by' => $actorUserId,
                'resolved_at' => now(),
                'resolution_note' => mb_substr($note, 0, 255),
            ]);
    }

    /**
     * Calculate working days, attended days, excused days (leave / business trip),
     * and Alpha (unexcused absent) days within a payroll attendance cutoff.
     * Future dates beyond $asOfCutoffDate (defaults to branch today) are NEVER counted as Alpha.
     *
     * @return array{
     *   scheduled_working_days: int,
     *   elapsed_working_days: int,
     *   attended_days: int,
     *   approved_leave_days: int,
     *   business_trip_days: int,
     *   alpha_days: int,
     *   alpha_dates: list<string>
     * }
     */
    public function calculateAttendanceSummaryForPeriod(
        EmploymentPeriod $period,
        string $startDate,
        string $endDate,
        ?string $asOfCutoffDate = null,
    ): array {
        $assignment = $period->activeAssignment()->with('branch')->first();
        $branchId = $assignment?->branch_id;
        $tz = $assignment?->branch?->time_zone ?: 'Asia/Jakarta';

        $todayLocal = $asOfCutoffDate ?? Carbon::now($tz)->toDateString();
        $hireDate = $period->hire_date?->toDateString() ?? $startDate;
        $termDate = $period->termination_date?->toDateString();

        $effectiveStart = max($startDate, $hireDate);
        $effectiveScheduleEnd = $termDate ? min($endDate, $termDate) : $endDate;
        $effectiveElapsedEnd = min($effectiveScheduleEnd, $todayLocal);

        if ($effectiveScheduleEnd < $effectiveStart) {
            return [
                'scheduled_working_days' => 0,
                'elapsed_working_days' => 0,
                'attended_days' => 0,
                'approved_leave_days' => 0,
                'business_trip_days' => 0,
                'alpha_days' => 0,
                'alpha_dates' => [],
            ];
        }

        // Preload holidays in range (company-wide or branch-specific)
        $holidaySet = Holiday::query()
            ->where('company_id', $period->company_id)
            ->whereBetween('holiday_date', [$effectiveStart, $effectiveScheduleEnd])
            ->where(function ($q) use ($branchId): void {
                $q->whereNull('branch_id');
                if ($branchId) {
                    $q->orWhere('branch_id', $branchId);
                }
            })
            ->pluck('holiday_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip()
            ->all();

        // Preload shift rosters in range
        $rostersByDate = ShiftRoster::query()
            ->where('employment_period_id', $period->id)
            ->whereBetween('work_date', [$effectiveStart, $effectiveScheduleEnd])
            ->get()
            ->keyBy(fn (ShiftRoster $r) => $r->work_date->toDateString());

        // Preload active work system (fallback to Mon-Fri 5-day week)
        $empShift = EmployeeShift::query()
            ->with('workSystem')
            ->where('employment_period_id', $period->id)
            ->whereDate('effective_from', '<=', $effectiveScheduleEnd)
            ->where(function ($q) use ($effectiveStart): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $effectiveStart);
            })
            ->orderByDesc('effective_from')
            ->first();
        $workSystem = $empShift?->workSystem;

        // Preload attended dates (any record with clock_in_at)
        $attendedSet = Attendance::query()
            ->where('employment_period_id', $period->id)
            ->whereBetween('work_date', [$effectiveStart, $effectiveScheduleEnd])
            ->whereNotNull('clock_in_at')
            ->pluck('work_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip()
            ->all();

        // Preload approved leave dates (excluding rejected/cancelled)
        $approvedLeaveSet = LeaveRequestDay::query()
            ->whereBetween('work_date', [$effectiveStart, $effectiveScheduleEnd])
            ->whereHas('leaveRequest.parentRequest', function ($q) use ($period): void {
                $q->where('employment_period_id', $period->id)
                    ->whereHas('status', fn ($sq) => $sq->where('code', 'APPROVED'));
            })
            ->pluck('work_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip()
            ->all();

        // Preload approved/active business trips overlapping range
        $trips = BusinessTrip::query()
            ->where('employment_period_id', $period->id)
            ->whereIn('status', ['scheduled', 'ongoing', 'completed', 'approved'])
            ->whereDate('start_date', '<=', $effectiveScheduleEnd)
            ->whereDate('end_date', '>=', $effectiveStart)
            ->get(['start_date', 'end_date']);

        $tripDateSet = [];
        foreach ($trips as $trip) {
            foreach (CarbonPeriod::create($trip->start_date, $trip->end_date) as $td) {
                $tripDateSet[$td->toDateString()] = true;
            }
        }

        $scheduledWorkingDays = 0;
        $elapsedWorkingDays = 0;
        $attendedDays = 0;
        $approvedLeaveDays = 0;
        $businessTripDays = 0;
        $alphaDates = [];

        foreach (CarbonPeriod::create($effectiveStart, $effectiveScheduleEnd) as $day) {
            $dateStr = $day->toDateString();

            // Determine whether this date is a scheduled working day
            if (isset($holidaySet[$dateStr])) {
                continue;
            }

            if ($rostersByDate->has($dateStr)) {
                if ((bool) $rostersByDate->get($dateStr)->is_day_off) {
                    continue;
                }
            } elseif ($workSystem !== null) {
                if (! $workSystem->isWorkingDayIso($day->dayOfWeekIso)) {
                    continue;
                }
            } else {
                // Default 5-day work week (Monday=1..Friday=5)
                if ($day->dayOfWeekIso > 5) {
                    continue;
                }
            }

            $scheduledWorkingDays++;

            if ($dateStr > $effectiveElapsedEnd) {
                continue;
            }

            $elapsedWorkingDays++;

            if (isset($attendedSet[$dateStr])) {
                $attendedDays++;
            } elseif (isset($approvedLeaveSet[$dateStr])) {
                $approvedLeaveDays++;
            } elseif (isset($tripDateSet[$dateStr])) {
                $businessTripDays++;
            } else {
                $alphaDates[] = $dateStr;
            }
        }

        return [
            'scheduled_working_days' => $scheduledWorkingDays,
            'elapsed_working_days' => $elapsedWorkingDays,
            'attended_days' => $attendedDays,
            'approved_leave_days' => $approvedLeaveDays,
            'business_trip_days' => $businessTripDays,
            'alpha_days' => count($alphaDates),
            'alpha_dates' => $alphaDates,
        ];
    }

    private function upsertOpenFlag(Attendance $attendance, string $flagCode, string $severity, string $details): void
    {
        $existing = AttendanceFlag::query()
            ->where('attendance_id', $attendance->id)
            ->where('flag_code', $flagCode)
            ->where('is_resolved', false)
            ->first();

        if ($existing !== null) {
            $existing->details = $details;
            $existing->save();

            return;
        }

        AttendanceFlag::query()->create([
            'attendance_id' => $attendance->id,
            'flag_code' => $flagCode,
            'severity' => $severity,
            'details' => $details,
            'is_resolved' => false,
            'created_at' => now(),
        ]);
    }
}
