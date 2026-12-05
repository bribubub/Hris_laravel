<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceFlag;
use App\Models\Branch;
use App\Models\BusinessTrip;
use App\Models\Company;
use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\Holiday;
use App\Models\LookupValue;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Models\WfhRequest;
use App\Models\WorkSystem;
use App\Services\Attendance\AttendanceService;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly PrivateFileService $fileService,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->hasPermission('attendance.manage');
        $canViewAll = $user->hasPermission('attendance.view');
        $dateFilter = (string) $request->query('date', now('Asia/Jakarta')->toDateString());

        // Automatically flag overdue sessions missing clock-out & notify employees
        $this->attendanceService->flagMissingClockOuts();

        // Resolve active periods visible to user
        $activeAssignments = DB::table('v_current_assignments')
            ->orderBy('full_name')
            ->get();

        $myActivePeriodId = $user->employee_id
            ? EmploymentPeriod::query()
                ->where('employee_id', $user->employee_id)
                ->whereNull('termination_date')
                ->orderByDesc('id')
                ->value('id')
            : null;

        $attendancesQuery = Attendance::query()
            ->with([
                'employmentPeriod.employee:id,public_id,full_name',
                'employmentPeriod.company:id,code,name',
                'employmentPeriod.activeAssignment.branch:id,code,name,time_zone',
                'shift:id,code,name,start_time,end_time,is_overnight',
                'attendanceType:id,code,label_id',
                'matchedOfficeIn:id,name,radius_meters',
                'matchedOfficeOut:id,name,radius_meters',
                'selfieInFile:id,public_id,original_name',
                'selfieOutFile:id,public_id,original_name',
                'flags' => fn ($fq) => $fq->orderBy('is_resolved')->orderByDesc('id'),
                'adjustments.adjuster:id,email',
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('clock_in_at');

        if (! $canViewAll && $myActivePeriodId) {
            $attendancesQuery->where('employment_period_id', $myActivePeriodId);
        } elseif (! $canViewAll) {
            $attendancesQuery->whereRaw('1 = 0');
        }

        if ($dateFilter !== '' && $dateFilter !== 'ALL') {
            $attendancesQuery->whereDate('work_date', $dateFilter);
        }

        $attendances = $attendancesQuery->limit(100)->get()->map(function (Attendance $a) {
            $tz = $a->employmentPeriod?->activeAssignment?->branch?->time_zone ?? 'Asia/Jakarta';

            return [
                'id' => $a->id,
                'employment_period_id' => $a->employment_period_id,
                'employee_name' => $a->employmentPeriod?->employee?->full_name,
                'employee_number' => $a->employmentPeriod?->employee_number,
                'company_name' => $a->employmentPeriod?->company?->name,
                'branch_time_zone' => $tz,
                'work_date' => $a->work_date?->toDateString(),
                'shift_code' => $a->shift?->code,
                'shift_name' => $a->shift?->name,
                'attendance_type_code' => $a->attendanceType?->code,
                'attendance_type_label' => $a->attendanceType?->label_id,
                'clock_in_local' => $a->clock_in_at?->copy()->setTimezone($tz)->format('H:i:s'),
                'clock_out_local' => $a->clock_out_at?->copy()->setTimezone($tz)->format('H:i:s'),
                'clock_in_utc' => $a->clock_in_at?->toIso8601String(),
                'clock_out_utc' => $a->clock_out_at?->toIso8601String(),
                'matched_office_in' => $a->matchedOfficeIn?->name,
                'distance_in_meters' => $a->distance_in_meters,
                'matched_office_out' => $a->matchedOfficeOut?->name,
                'distance_out_meters' => $a->distance_out_meters,
                'is_offsite_in' => $a->is_offsite_in,
                'is_offsite_out' => $a->is_offsite_out,
                'selfie_in_url' => $a->selfieInFile ? "/files/{$a->selfieInFile->public_id}/download?inline=1" : null,
                'selfie_out_url' => $a->selfieOutFile ? "/files/{$a->selfieOutFile->public_id}/download?inline=1" : null,
                'late_minutes' => $a->late_minutes,
                'early_out_minutes' => $a->early_out_minutes,
                'worked_minutes' => $a->worked_minutes,
                'approval_status' => $a->approval_status,
                'notes' => $a->notes,
                'flags' => $a->flags->map(fn (AttendanceFlag $f) => [
                    'id' => $f->id,
                    'flag_code' => $f->flag_code,
                    'severity' => $f->severity,
                    'details' => $f->details,
                    'is_resolved' => $f->is_resolved,
                    'resolution_note' => $f->resolution_note,
                ]),
                'adjustments_count' => $a->adjustments->count(),
            ];
        });

        $openAttendances = Attendance::query()
            ->with([
                'employmentPeriod.employee:id,full_name',
                'employmentPeriod.activeAssignment.branch:id,time_zone',
                'shift:id,code,name',
            ])
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->when(! $canManage && $myActivePeriodId, fn ($q) => $q->where('employment_period_id', $myActivePeriodId))
            ->when(! $canManage && ! $myActivePeriodId, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByDesc('clock_in_at')
            ->get()
            ->map(function (Attendance $a) {
                $tz = $a->employmentPeriod?->activeAssignment?->branch?->time_zone ?? 'Asia/Jakarta';

                return [
                    'id' => $a->id,
                    'employment_period_id' => $a->employment_period_id,
                    'employee_name' => $a->employmentPeriod?->employee?->full_name,
                    'employee_number' => $a->employmentPeriod?->employee_number,
                    'work_date' => $a->work_date?->toDateString(),
                    'shift_name' => $a->shift?->name,
                    'clock_in_local' => $a->clock_in_at?->copy()->setTimezone($tz)->format('H:i:s'),
                    'clock_in_utc' => $a->clock_in_at?->toIso8601String(),
                ];
            });

        $todayJakarta = now('Asia/Jakarta')->toDateString();
        $todayStatuses = Attendance::query()
            ->with([
                'employmentPeriod.activeAssignment.branch:id,time_zone',
                'attendanceType:id,code,label_id',
            ])
            ->whereDate('work_date', $todayJakarta)
            ->when(! $canViewAll && $myActivePeriodId, fn ($q) => $q->where('employment_period_id', $myActivePeriodId))
            ->when(! $canViewAll && ! $myActivePeriodId, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByDesc('clock_in_at')
            ->get()
            ->unique('employment_period_id')
            ->mapWithKeys(function (Attendance $a) {
                $tz = $a->employmentPeriod?->activeAssignment?->branch?->time_zone ?? 'Asia/Jakarta';

                return [
                    $a->employment_period_id => [
                        'attendance_id' => $a->id,
                        'status' => $a->clock_out_at ? 'clocked_out' : 'clocked_in',
                        'clock_in_local' => $a->clock_in_at?->copy()->setTimezone($tz)->format('H:i:s'),
                        'clock_out_local' => $a->clock_out_at?->copy()->setTimezone($tz)->format('H:i:s'),
                        'attendance_type_label' => $a->attendanceType?->label_id,
                        'is_offsite_in' => (bool) $a->is_offsite_in,
                        'approval_status' => $a->approval_status,
                    ],
                ];
            });

        $officeLocations = OfficeLocation::query()
            ->with('branch:id,name')
            ->where('is_active', true)
            ->orderBy('branch_id')
            ->orderBy('name')
            ->get()
            ->map(fn (OfficeLocation $o) => [
                'id' => $o->id,
                'branch_id' => $o->branch_id,
                'branch_name' => $o->branch?->name,
                'name' => $o->name,
                'address' => $o->address,
                'latitude' => (float) $o->latitude,
                'longitude' => (float) $o->longitude,
                'radius_meters' => (int) $o->radius_meters,
            ]);

        return Inertia::render('Attendance/Index', [
            'canManage' => $canManage,
            'canClock' => $user->hasPermission('attendance.clock'),
            'myActivePeriodId' => $myActivePeriodId,
            'filters' => ['date' => $dateFilter],
            'attendances' => $attendances,
            'openAttendances' => $openAttendances,
            'todayStatuses' => $todayStatuses,
            'officeLocations' => $officeLocations,
            'activeEmployees' => $activeAssignments->map(fn ($row) => [
                'employment_period_id' => $row->employment_period_id,
                'company_id' => $row->company_id,
                'branch_id' => $row->branch_id,
                'branch_time_zone' => $row->branch_time_zone,
                'employee_number' => $row->employee_number,
                'full_name' => $row->full_name,
            ]),
            'attendanceTypes' => LookupValue::query()
                ->where('category', 'attendance_type')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id', 'code', 'label_id']),
            'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']),
            'workSystems' => WorkSystem::query()->with('company:id,code,name')->orderBy('company_id')->orderBy('code')->get(),
            'shifts' => Shift::query()->with('company:id,code,name')->orderBy('company_id')->orderBy('code')->get(),
            'employeeShifts' => EmployeeShift::query()
                ->with(['employmentPeriod.employee:id,full_name', 'workSystem:id,code,name', 'shift:id,code,name,start_time,end_time'])
                ->whereNull('effective_to')
                ->orderByDesc('effective_from')
                ->get()
                ->map(fn (EmployeeShift $es) => [
                    'id' => $es->id,
                    'employment_period_id' => $es->employment_period_id,
                    'employee_name' => $es->employmentPeriod?->employee?->full_name,
                    'employee_number' => $es->employmentPeriod?->employee_number,
                    'work_system_name' => $es->workSystem?->name,
                    'shift_code' => $es->shift?->code,
                    'shift_name' => $es->shift?->name,
                    'effective_from' => $es->effective_from?->toDateString(),
                ]),
            'shiftRosters' => ShiftRoster::query()
                ->with(['employmentPeriod.employee:id,full_name', 'shift:id,code,name'])
                ->orderByDesc('work_date')
                ->limit(60)
                ->get()
                ->map(fn (ShiftRoster $r) => [
                    'id' => $r->id,
                    'employee_name' => $r->employmentPeriod?->employee?->full_name,
                    'employee_number' => $r->employmentPeriod?->employee_number,
                    'work_date' => $r->work_date?->toDateString(),
                    'is_day_off' => $r->is_day_off,
                    'shift_name' => $r->shift?->name,
                    'notes' => $r->notes,
                ]),
            'holidays' => Holiday::query()
                ->with(['company:id,code,name', 'branch:id,code,name'])
                ->orderBy('holiday_date')
                ->get()
                ->map(fn (Holiday $h) => [
                    'id' => $h->id,
                    'company_name' => $h->company?->name,
                    'branch_name' => $h->branch?->name,
                    'holiday_date' => $h->holiday_date?->toDateString(),
                    'name' => $h->name,
                    'is_national' => $h->is_national,
                    'is_mass_leave' => $h->is_mass_leave,
                ]),
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('attendance.manage');

        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'attendance_type_id' => [
                'required',
                'integer',
                Rule::exists('lookup_values', 'id')
                    ->where('category', 'attendance_type')
                    ->where('is_active', true),
            ],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'selfie' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $period = $this->resolveTargetPeriod($user, $canManage, $validated['employment_period_id'] ?? null);
        $assignment = $period->activeAssignment()->with('branch')->first();
        if ($assignment === null || $assignment->branch === null) {
            throw ValidationException::withMessages([
                'employment_period_id' => 'Karyawan belum memiliki penempatan cabang aktif.',
            ]);
        }

        $branch = $assignment->branch;
        $tz = $branch->time_zone ?: 'Asia/Jakarta';
        $utcNow = Carbon::now('UTC');
        $workDate = $utcNow->copy()->setTimezone($tz)->toDateString();

        $schedule = $this->attendanceService->resolveScheduleForDate($period, $workDate);
        if ($schedule['is_day_off'] && $schedule['source'] === 'shift_roster') {
            throw ValidationException::withMessages([
                'employment_period_id' => "Tanggal {$workDate} terdaftar sebagai hari libur (Day Off) pada Shift Roster.",
            ]);
        }

        $shift = $schedule['shift'];
        if ($shift === null) {
            throw ValidationException::withMessages([
                'employment_period_id' => 'Belum ada shift aktif yang tersedia untuk karyawan ini.',
            ]);
        }

        // Prevent duplicate clock-in for same (employment_period_id, work_date, shift_id)
        $existing = Attendance::query()
            ->where('employment_period_id', $period->id)
            ->whereDate('work_date', $workDate)
            ->where('shift_id', $shift->id)
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'employment_period_id' => "Clock-in untuk tanggal {$workDate} ({$shift->code}) sudah tercatat.",
            ]);
        }

        $attType = LookupValue::query()->findOrFail((int) $validated['attendance_type_id']);
        $gpsMatch = $this->attendanceService->matchNearestOffice(
            (int) $branch->id,
            (float) $validated['latitude'],
            (float) $validated['longitude']
        );

        $isOffsite = ! $gpsMatch['is_within_radius'];

        // Live selfie required for off-site / outside geofence radius
        if ($isOffsite && ! $request->hasFile('selfie')) {
            throw ValidationException::withMessages([
                'selfie' => 'Swafoto (selfie) wajib dilampirkan saat absensi di luar radius geofence kantor.',
            ]);
        }

        $selfieFileId = null;
        if ($request->hasFile('selfie')) {
            $stored = $this->fileService->store(
                file: $request->file('selfie'),
                category: 'attendance_selfie',
                companyId: $period->company_id,
                uploadedBy: $user->id,
                retentionMonths: 12,
            );
            $selfieFileId = $stored->id;
        }

        $metrics = $this->attendanceService->calculateMetrics(
            shift: $shift,
            workDate: $workDate,
            branchTimeZone: $tz,
            clockInUtc: $utcNow,
            clockOutUtc: null,
        );

        $isAuthorizedRemote = $this->hasAuthorizedRemoteWork($period, $attType->code, $workDate);

        $approvalStatus = match (true) {
            $attType->code === 'OFFSITE' => Attendance::STATUS_PENDING,
            $isOffsite && ! $isAuthorizedRemote => Attendance::STATUS_PENDING,
            default => Attendance::STATUS_AUTO_APPROVED,
        };

        $attendance = DB::transaction(function () use (
            $period, $workDate, $shift, $attType, $utcNow, $validated,
            $gpsMatch, $selfieFileId, $isOffsite, $metrics, $approvalStatus, $isAuthorizedRemote
        ): Attendance {
            $row = Attendance::query()->create([
                'employment_period_id' => $period->id,
                'work_date' => $workDate,
                'shift_id' => $shift->id,
                'attendance_type_id' => $attType->id,
                'clock_in_at' => $utcNow,
                'clock_in_lat' => round((float) $validated['latitude'], 7),
                'clock_in_lng' => round((float) $validated['longitude'], 7),
                'matched_office_in_id' => $gpsMatch['office']?->id,
                'distance_in_meters' => $gpsMatch['distance_meters'],
                'selfie_in_file_id' => $selfieFileId,
                'is_offsite_in' => $isOffsite,
                'late_minutes' => $metrics['late_minutes'],
                'early_out_minutes' => 0,
                'worked_minutes' => 0,
                'approval_status' => $approvalStatus,
                'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            ]);

            $this->attendanceService->syncAnomalyFlags($row, $attType->code, $isAuthorizedRemote);

            return $row;
        });

        $this->securityLogger->logAudit(
            actorUserId: $user->id,
            action: 'clock_in',
            entityTable: 'attendances',
            entityId: $attendance->id,
            newValues: [
                'work_date' => $workDate,
                'shift_id' => $shift->id,
                'distance_in_meters' => $gpsMatch['distance_meters'],
                'is_offsite_in' => $isOffsite,
                'late_minutes' => $metrics['late_minutes'],
            ],
            companyId: $period->company_id,
            request: $request,
        );

        return back()->with('success', "Clock-in berhasil dicatat ({$workDate} · {$shift->code}).");
    }

    public function clockOut(Request $request, Attendance $attendance): RedirectResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('attendance.manage');

        $attendance->load(['employmentPeriod.activeAssignment.branch', 'shift', 'attendanceType']);
        $period = $attendance->employmentPeriod;

        if (! $canManage && (int) $period->employee_id !== (int) $user->employee_id) {
            abort(403, 'Anda tidak berwenang melakukan clock-out untuk karyawan lain.');
        }

        if ($attendance->clock_out_at !== null) {
            return back()->with('error', 'Absensi ini sudah memiliki catatan clock-out.');
        }

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'selfie' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $branch = $period->activeAssignment?->branch;
        $tz = $branch?->time_zone ?: 'Asia/Jakarta';
        $utcNow = Carbon::now('UTC');

        $gpsMatch = $branch
            ? $this->attendanceService->matchNearestOffice((int) $branch->id, (float) $validated['latitude'], (float) $validated['longitude'])
            : ['office' => null, 'distance_meters' => null, 'is_within_radius' => false];

        $isOffsiteOut = ! $gpsMatch['is_within_radius'];

        if ($isOffsiteOut && ! $request->hasFile('selfie')) {
            throw ValidationException::withMessages([
                'selfie' => 'Swafoto wajib dilampirkan saat clock-out di luar radius kantor.',
            ]);
        }

        $selfieOutId = null;
        if ($request->hasFile('selfie')) {
            $stored = $this->fileService->store(
                file: $request->file('selfie'),
                category: 'attendance_selfie',
                companyId: $period->company_id,
                uploadedBy: $user->id,
                retentionMonths: 12,
            );
            $selfieOutId = $stored->id;
        }

        $metrics = $this->attendanceService->calculateMetrics(
            shift: $attendance->shift,
            workDate: $attendance->work_date->toDateString(),
            branchTimeZone: $tz,
            clockInUtc: $attendance->clock_in_at,
            clockOutUtc: $utcNow,
        );

        $attTypeCode = $attendance->attendanceType?->code ?? 'OFFICE';
        $isAuthorizedRemote = $this->hasAuthorizedRemoteWork(
            $period,
            $attTypeCode,
            $attendance->work_date->toDateString()
        );

        DB::transaction(function () use ($attendance, $utcNow, $validated, $gpsMatch, $selfieOutId, $isOffsiteOut, $metrics, $attTypeCode, $isAuthorizedRemote, $user): void {
            $attendance->fill([
                'clock_out_at' => $utcNow,
                'clock_out_lat' => round((float) $validated['latitude'], 7),
                'clock_out_lng' => round((float) $validated['longitude'], 7),
                'matched_office_out_id' => $gpsMatch['office']?->id,
                'distance_out_meters' => $gpsMatch['distance_meters'],
                'selfie_out_file_id' => $selfieOutId,
                'is_offsite_out' => $isOffsiteOut,
                'early_out_minutes' => $metrics['early_out_minutes'],
                'worked_minutes' => $metrics['worked_minutes'],
            ]);
            if ($isOffsiteOut && ! $isAuthorizedRemote) {
                $attendance->approval_status = Attendance::STATUS_PENDING;
            }
            $attendance->save();

            $this->attendanceService->resolveMissingClockOutFlags($attendance, $user->id, 'Clock-out dilengkapi');
            $this->attendanceService->syncAnomalyFlags($attendance, $attTypeCode, $isAuthorizedRemote);
        });

        $this->securityLogger->logAudit(
            actorUserId: $user->id,
            action: 'clock_out',
            entityTable: 'attendances',
            entityId: $attendance->id,
            newValues: [
                'worked_minutes' => $metrics['worked_minutes'],
                'early_out_minutes' => $metrics['early_out_minutes'],
                'distance_out_meters' => $gpsMatch['distance_meters'],
            ],
            companyId: $period->company_id,
            request: $request,
        );

        return back()->with('success', "Clock-out berhasil dicatat (Durasi kerja bersih: {$metrics['worked_minutes']} menit).");
    }

    public function adjust(Request $request, Attendance $attendance): RedirectResponse
    {
        $attendance->load(['employmentPeriod.activeAssignment.branch', 'shift', 'attendanceType']);
        $tz = $attendance->employmentPeriod?->activeAssignment?->branch?->time_zone ?: 'Asia/Jakarta';
        $workDate = $attendance->work_date->toDateString();

        $validated = $request->validate([
            'clock_in_time' => ['required', 'date_format:H:i'],
            'clock_out_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $newInUtc = Carbon::parse("{$workDate} {$validated['clock_in_time']}:00", $tz)->setTimezone('UTC');
        $newOutUtc = null;
        if (! empty($validated['clock_out_time'])) {
            $outLocal = Carbon::parse("{$workDate} {$validated['clock_out_time']}:00", $tz);
            if ($attendance->shift->is_overnight && $outLocal->lt(Carbon::parse("{$workDate} {$validated['clock_in_time']}:00", $tz))) {
                $outLocal->addDay();
            }
            $newOutUtc = $outLocal->setTimezone('UTC');
            if ($newOutUtc->lt($newInUtc)) {
                throw ValidationException::withMessages([
                    'clock_out_time' => 'Jam pulang tidak boleh lebih awal dari jam masuk.',
                ]);
            }
        }

        $metrics = $this->attendanceService->calculateMetrics(
            shift: $attendance->shift,
            workDate: $workDate,
            branchTimeZone: $tz,
            clockInUtc: $newInUtc,
            clockOutUtc: $newOutUtc,
        );

        DB::transaction(function () use ($attendance, $newInUtc, $newOutUtc, $validated, $metrics, $request): void {
            AttendanceAdjustment::query()->create([
                'attendance_id' => $attendance->id,
                'old_clock_in_at' => $attendance->clock_in_at,
                'new_clock_in_at' => $newInUtc,
                'old_clock_out_at' => $attendance->clock_out_at,
                'new_clock_out_at' => $newOutUtc,
                'reason' => trim($validated['reason']),
                'adjusted_by' => $request->user()->id,
                'created_at' => now(),
            ]);

            $attendance->fill([
                'clock_in_at' => $newInUtc,
                'clock_out_at' => $newOutUtc,
                'late_minutes' => $metrics['late_minutes'],
                'early_out_minutes' => $metrics['early_out_minutes'],
                'worked_minutes' => $metrics['worked_minutes'],
                'approval_status' => Attendance::STATUS_APPROVED,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
            $attendance->save();

            if ($newOutUtc !== null) {
                $this->attendanceService->resolveMissingClockOutFlags(
                    $attendance,
                    $request->user()->id,
                    'Dilengkapi melalui koreksi jam HR: '.trim($validated['reason'])
                );
            }
        });

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'adjust_attendance',
            entityTable: 'attendances',
            entityId: $attendance->id,
            newValues: ['reason' => trim($validated['reason']), 'worked_minutes' => $metrics['worked_minutes']],
            companyId: $attendance->employmentPeriod?->company_id,
            request: $request,
        );

        return back()->with('success', 'Penyesuaian jam absensi berhasil dicatat.');
    }

    /**
     * Manual past-date attendance entry by HR (`permission:attendance.manage`)
     * for employees who missed clock-in completely, logged to attendance_adjustments & audit_logs.
     */
    public function storeManual(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'attendance_type_id' => [
                'required',
                'integer',
                Rule::exists('lookup_values', 'id')
                    ->where('category', 'attendance_type')
                    ->where('is_active', true),
            ],
            'clock_in_time' => ['required', 'date_format:H:i'],
            'clock_out_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $period = EmploymentPeriod::query()
            ->with(['activeAssignment.branch'])
            ->findOrFail((int) $validated['employment_period_id']);

        $workDate = Carbon::parse($validated['work_date'])->toDateString();
        $tz = $period->activeAssignment?->branch?->time_zone ?: 'Asia/Jakarta';

        $schedule = $this->attendanceService->resolveScheduleForDate($period, $workDate);
        $shift = $schedule['shift'];
        if ($shift === null) {
            throw ValidationException::withMessages([
                'work_date' => 'Tidak ditemukan shift aktif untuk tanggal tersebut (pastikan bukan Day Off roster).',
            ]);
        }

        $existing = Attendance::query()
            ->where('employment_period_id', $period->id)
            ->whereDate('work_date', $workDate)
            ->where('shift_id', $shift->id)
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'work_date' => "Absensi untuk {$workDate} ({$shift->code}) sudah ada. Gunakan tombol Koreksi / Adjust Jam pada baris tersebut.",
            ]);
        }

        $inLocal = Carbon::parse("{$workDate} {$validated['clock_in_time']}:00", $tz);
        $inUtc = $inLocal->copy()->setTimezone('UTC');
        $outUtc = null;

        if (! empty($validated['clock_out_time'])) {
            $outLocal = Carbon::parse("{$workDate} {$validated['clock_out_time']}:00", $tz);
            if ($shift->is_overnight && $outLocal->lt($inLocal)) {
                $outLocal->addDay();
            }
            if ($outLocal->lt($inLocal)) {
                throw ValidationException::withMessages([
                    'clock_out_time' => 'Jam pulang tidak boleh lebih awal dari jam masuk.',
                ]);
            }
            $outUtc = $outLocal->setTimezone('UTC');
        }

        $metrics = $this->attendanceService->calculateMetrics(
            shift: $shift,
            workDate: $workDate,
            branchTimeZone: $tz,
            clockInUtc: $inUtc,
            clockOutUtc: $outUtc,
        );

        $reason = trim($validated['reason']);

        $attendance = DB::transaction(function () use (
            $period, $workDate, $shift, $validated, $inUtc, $outUtc, $metrics, $user, $reason
        ): Attendance {
            $row = Attendance::query()->create([
                'employment_period_id' => $period->id,
                'work_date' => $workDate,
                'shift_id' => $shift->id,
                'attendance_type_id' => (int) $validated['attendance_type_id'],
                'clock_in_at' => $inUtc,
                'clock_out_at' => $outUtc,
                'is_offsite_in' => false,
                'is_offsite_out' => false,
                'late_minutes' => $metrics['late_minutes'],
                'early_out_minutes' => $metrics['early_out_minutes'],
                'worked_minutes' => $metrics['worked_minutes'],
                'approval_status' => Attendance::STATUS_APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'notes' => "Input Manual HR: {$reason}",
            ]);

            AttendanceAdjustment::query()->create([
                'attendance_id' => $row->id,
                'old_clock_in_at' => null,
                'new_clock_in_at' => $inUtc,
                'old_clock_out_at' => null,
                'new_clock_out_at' => $outUtc,
                'reason' => "Input Manual HR: {$reason}",
                'adjusted_by' => $user->id,
                'created_at' => now(),
            ]);

            return $row;
        });

        $this->securityLogger->logAudit(
            actorUserId: $user->id,
            action: 'attendance_manual_entry',
            entityTable: 'attendances',
            entityId: $attendance->id,
            newValues: [
                'employment_period_id' => $period->id,
                'work_date' => $workDate,
                'worked_minutes' => $metrics['worked_minutes'],
                'reason' => $reason,
            ],
            companyId: $period->company_id,
            request: $request,
        );

        return back()->with('success', "Kehadiran manual tanggal {$workDate} berhasil dicatat ({$metrics['worked_minutes']} menit).");
    }

    public function approve(Request $request, Attendance $attendance): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([Attendance::STATUS_APPROVED, Attendance::STATUS_REJECTED])],
        ]);

        $attendance->approval_status = $validated['decision'];
        $attendance->approved_by = $request->user()->id;
        $attendance->approved_at = now();
        $attendance->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'attendance_'.$validated['decision'],
            entityTable: 'attendances',
            entityId: $attendance->id,
            companyId: $attendance->employmentPeriod?->company_id,
            request: $request,
        );

        return back()->with('success', 'Status persetujuan absensi diperbarui.');
    }

    public function resolveFlag(Request $request, AttendanceFlag $flag): RedirectResponse
    {
        $validated = $request->validate([
            'resolution_note' => ['required', 'string', 'max:255'],
        ]);

        $flag->fill([
            'is_resolved' => true,
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
            'resolution_note' => trim($validated['resolution_note']),
        ]);
        $flag->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'resolve_flag',
            entityTable: 'attendance_flags',
            entityId: $flag->id,
            newValues: ['resolution_note' => $flag->resolution_note],
            request: $request,
        );

        return back()->with('success', "Anomali {$flag->flag_code} berhasil diselesaikan.");
    }

    private function resolveTargetPeriod($user, bool $canManage, ?int $requestedPeriodId): EmploymentPeriod
    {
        if ($canManage && $requestedPeriodId !== null) {
            $period = EmploymentPeriod::query()
                ->whereNull('termination_date')
                ->find($requestedPeriodId);

            if ($period === null) {
                throw ValidationException::withMessages([
                    'employment_period_id' => 'Masa kerja aktif karyawan tidak ditemukan.',
                ]);
            }

            return $period;
        }

        if ($user->employee_id === null) {
            throw ValidationException::withMessages([
                'employment_period_id' => 'Pilih karyawan aktif terlebih dahulu (akun Super Admin tidak terhubung langsung ke profil karyawan).',
            ]);
        }

        $period = EmploymentPeriod::query()
            ->where('employee_id', $user->employee_id)
            ->whereNull('termination_date')
            ->orderByDesc('id')
            ->first();

        if ($period === null) {
            throw ValidationException::withMessages([
                'employment_period_id' => 'Anda tidak memiliki masa kerja aktif untuk melakukan absensi.',
            ]);
        }

        return $period;
    }

    /**
     * Only exempt off-site attendance from geofence approval/OUT_OF_RADIUS flags
     * when the employee holds an approved WFH request or active Business Trip on that workDate.
     */
    private function hasAuthorizedRemoteWork(EmploymentPeriod $period, string $attendanceTypeCode, string $workDate): bool
    {
        if ($attendanceTypeCode === 'WFH') {
            $approvedStatusId = LookupValue::query()
                ->where('category', 'request_status')
                ->where('code', 'APPROVED')
                ->value('id');

            if (! $approvedStatusId) {
                return false;
            }

            return WfhRequest::query()
                ->join('requests', 'requests.id', '=', 'wfh_requests.request_id')
                ->where('requests.employment_period_id', $period->id)
                ->where('requests.status_id', $approvedStatusId)
                ->whereDate('wfh_requests.start_date', '<=', $workDate)
                ->whereDate('wfh_requests.end_date', '>=', $workDate)
                ->exists();
        }

        if ($attendanceTypeCode === 'BUSINESS_TRIP') {
            return BusinessTrip::query()
                ->where('employment_period_id', $period->id)
                ->where('status', '!=', 'cancelled')
                ->whereDate('start_date', '<=', $workDate)
                ->whereDate('end_date', '>=', $workDate)
                ->exists();
        }

        return false;
    }
}
