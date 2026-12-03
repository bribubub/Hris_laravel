<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceFlag;
use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Models\WorkSystem;
use Carbon\Carbon;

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
