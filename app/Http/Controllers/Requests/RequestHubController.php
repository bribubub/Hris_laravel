<?php

namespace App\Http\Controllers\Requests;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\BusinessTrip;
use App\Models\BusinessTripRequest;
use App\Models\EmploymentPeriod;
use App\Models\HrRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestDay;
use App\Models\LeaveType;
use App\Models\OvertimeRecord;
use App\Models\OvertimeRequest;
use App\Models\OvertimeRule;
use App\Models\PerDiemRate;
use App\Models\ReimbursementBalance;
use App\Models\ReimbursementItem;
use App\Models\ReimbursementRequest;
use App\Models\ReimbursementType;
use App\Models\RequestComment;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\WfhRequest;
use App\Services\Attendance\AttendanceService;
use App\Services\Leave\LeaveLedgerService;
use App\Services\Reimbursement\ReimbursementLedgerService;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use App\Services\Workflow\WorkflowService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RequestHubController extends Controller
{
    public function __construct(
        private readonly WorkflowService $workflow,
        private readonly LeaveLedgerService $leaveLedger,
        private readonly ReimbursementLedgerService $reimbursementLedger,
        private readonly AttendanceService $attendanceService,
        private readonly PrivateFileService $fileService,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canApprove = $user->hasPermission('request.approve');
        $canManageLeave = $user->hasPermission('leave.manage');
        $canManageOvertime = $user->hasPermission('overtime.manage');
        $canManageReimb = $user->hasPermission('reimbursement.manage');
        $canOverrideShortLeave = $user->hasPermission('short_leave.override');

        $typeFilter = (string) $request->query('type', 'ALL');
        $statusFilter = (string) $request->query('status', 'ALL');

        $myActivePeriodId = $user->employee_id
            ? EmploymentPeriod::query()
                ->where('employee_id', $user->employee_id)
                ->whereNull('termination_date')
                ->orderByDesc('id')
                ->value('id')
            : null;

        $canSeeAll = $canApprove || $canManageLeave || $canManageOvertime || $canManageReimb;

        $requestsQuery = HrRequest::query()
            ->with([
                'status:id,code,label_id',
                'employmentPeriod.employee:id,full_name',
                'submitter:id,email',
                'approvals.approver:id,email',
                'comments.user:id,email',
                'leaveRequest.leaveType:id,code,label_id',
                'leaveRequest.days',
                'overtimeRequest.shift:id,code,name',
                'attendanceCorrectionRequest',
                'wfhRequest',
                'shiftChangeRequest.toShift:id,code,name',
                'reimbursementRequest.reimbursementType:id,code,label_id,payout_method',
                'reimbursementRequest.items.receiptFile:id,public_id,original_name',
                'businessTripRequest',
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if (! $canSeeAll && $myActivePeriodId) {
            $requestsQuery->where('employment_period_id', $myActivePeriodId);
        } elseif (! $canSeeAll) {
            $requestsQuery->whereRaw('1 = 0');
        }

        if ($typeFilter !== 'ALL' && $typeFilter !== '') {
            $requestsQuery->where('request_type_code', $typeFilter);
        }

        if ($statusFilter !== 'ALL' && $statusFilter !== '') {
            $requestsQuery->whereHas('status', fn ($sq) => $sq->where('code', $statusFilter));
        }

        $requests = $requestsQuery->limit(80)->get()->map(function (HrRequest $r) {
            $summary = match ($r->request_type_code) {
                'LEAVE' => $r->leaveRequest ? [
                    'leave_type' => $r->leaveRequest->leaveType?->label_id,
                    'dates' => $r->leaveRequest->start_date->toDateString().' → '.$r->leaveRequest->end_date->toDateString(),
                    'total_minutes' => $r->leaveRequest->total_minutes,
                    'is_partial_day' => $r->leaveRequest->is_partial_day,
                    'limit_breach_level' => $r->leaveRequest->limit_breach_level,
                    'reason' => $r->leaveRequest->reason,
                ] : null,
                'OVERTIME' => $r->overtimeRequest ? [
                    'work_date' => $r->overtimeRequest->work_date->toDateString(),
                    'planned_minutes' => $r->overtimeRequest->planned_minutes,
                    'reason' => $r->overtimeRequest->reason,
                ] : null,
                'ATTENDANCE_CORRECTION' => $r->attendanceCorrectionRequest ? [
                    'work_date' => $r->attendanceCorrectionRequest->work_date->toDateString(),
                    'attendance_id' => $r->attendanceCorrectionRequest->attendance_id,
                    'requested_clock_in' => $r->attendanceCorrectionRequest->requested_clock_in_at?->copy()->setTimezone('Asia/Jakarta')->format('H:i'),
                    'requested_clock_out' => $r->attendanceCorrectionRequest->requested_clock_out_at?->copy()->setTimezone('Asia/Jakarta')->format('H:i'),
                    'reason' => $r->attendanceCorrectionRequest->reason,
                ] : null,
                'WFH' => $r->wfhRequest ? [
                    'dates' => $r->wfhRequest->start_date->toDateString().' → '.$r->wfhRequest->end_date->toDateString(),
                    'location' => $r->wfhRequest->work_location_note,
                    'reason' => $r->wfhRequest->reason,
                ] : null,
                'SHIFT_CHANGE' => $r->shiftChangeRequest ? [
                    'work_date' => $r->shiftChangeRequest->work_date->toDateString(),
                    'to_shift' => $r->shiftChangeRequest->toShift?->name,
                    'reason' => $r->shiftChangeRequest->reason,
                ] : null,
                'REIMBURSEMENT' => $r->reimbursementRequest ? [
                    'type' => $r->reimbursementRequest->reimbursementType?->label_id,
                    'payout_method' => $r->reimbursementRequest->reimbursementType?->payout_method,
                    'claimed_amount' => $r->reimbursementRequest->total_claimed_amount,
                    'approved_amount' => $r->reimbursementRequest->total_approved_amount,
                    'payout_status' => $r->reimbursementRequest->payout_status,
                    'items' => $r->reimbursementRequest->items->map(fn (ReimbursementItem $it) => [
                        'id' => $it->id,
                        'expense_date' => $it->expense_date->toDateString(),
                        'merchant_name' => $it->merchant_name,
                        'description' => $it->description,
                        'claimed_amount' => $it->claimed_amount,
                        'receipt_url' => $it->receiptFile ? "/files/{$it->receiptFile->public_id}/download" : null,
                    ]),
                ] : null,
                'BUSINESS_TRIP' => $r->businessTripRequest ? [
                    'zone' => $r->businessTripRequest->trip_zone,
                    'destination' => $r->businessTripRequest->destination,
                    'dates' => $r->businessTripRequest->start_date->toDateString().' → '.$r->businessTripRequest->end_date->toDateString(),
                    'estimated_per_diem' => $r->businessTripRequest->estimated_per_diem,
                    'cash_advance' => $r->businessTripRequest->requested_cash_advance,
                ] : null,
                default => null,
            };

            return [
                'public_id' => $r->public_id,
                'request_number' => $r->request_number,
                'request_type_code' => $r->request_type_code,
                'status_code' => $r->status?->code,
                'status_label' => $r->status?->label_id,
                'employee_name' => $r->employmentPeriod?->employee?->full_name,
                'employee_number' => $r->employmentPeriod?->employee_number,
                'submitted_at' => $r->submitted_at?->toIso8601String(),
                'finalized_at' => $r->finalized_at?->toIso8601String(),
                'summary' => $summary,
                'approvals' => $r->approvals->map(fn (Approval $a) => [
                    'id' => $a->id,
                    'step_order' => $a->step_order,
                    'decision' => $a->decision,
                    'approver_email' => $a->approver?->email,
                    'comment' => $a->comment,
                    'decided_at' => $a->decided_at?->toIso8601String(),
                ]),
                'comments' => $r->comments->map(fn (RequestComment $c) => [
                    'id' => $c->id,
                    'user_email' => $c->user?->email,
                    'body' => $c->body,
                    'created_at' => $c->created_at?->toIso8601String(),
                ]),
            ];
        });

        $activeEmployees = DB::table('v_current_assignments')
            ->orderBy('full_name')
            ->get(['employment_period_id', 'company_id', 'employee_number', 'full_name']);

        $leaveBalances = LeaveBalance::query()
            ->with(['employmentPeriod.employee:id,full_name', 'leaveType:id,code,label_id'])
            ->when(! $canSeeAll && $myActivePeriodId, fn ($q) => $q->where('employment_period_id', $myActivePeriodId))
            ->when(! $canSeeAll && ! $myActivePeriodId, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByDesc('period_year')
            ->orderBy('expires_at')
            ->get()
            ->map(fn (LeaveBalance $lb) => [
                'id' => $lb->id,
                'employee_name' => $lb->employmentPeriod?->employee?->full_name,
                'employee_number' => $lb->employmentPeriod?->employee_number,
                'leave_type_code' => $lb->leaveType?->code,
                'leave_type_label' => $lb->leaveType?->label_id,
                'period_year' => $lb->period_year,
                'expires_at' => $lb->expires_at?->toDateString(),
                'entitled_minutes' => $lb->entitled_minutes,
                'carried_over_minutes' => $lb->carried_over_minutes,
                'reserved_minutes' => $lb->reserved_minutes,
                'used_minutes' => $lb->used_minutes,
                'balance_minutes' => $lb->balance_minutes,
            ]);

        $overtimeRecords = OvertimeRecord::query()
            ->with(['employmentPeriod.employee:id,full_name', 'dayType:id,code,label_id'])
            ->when(! $canSeeAll && $myActivePeriodId, fn ($q) => $q->where('employment_period_id', $myActivePeriodId))
            ->when(! $canSeeAll && ! $myActivePeriodId, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByDesc('work_date')
            ->limit(50)
            ->get()
            ->map(fn (OvertimeRecord $ot) => [
                'id' => $ot->id,
                'employee_name' => $ot->employmentPeriod?->employee?->full_name,
                'employee_number' => $ot->employmentPeriod?->employee_number,
                'work_date' => $ot->work_date->toDateString(),
                'day_type_label' => $ot->dayType?->label_id,
                'payable_minutes' => $ot->payable_minutes,
                'hourly_wage_snapshot' => $ot->hourly_wage_snapshot,
                'calculated_amount' => $ot->calculated_amount,
                'breakdown' => $ot->multiplier_breakdown_json,
                'is_paid' => $ot->is_paid,
            ]);

        $reimbBalances = ReimbursementBalance::query()
            ->with(['employmentPeriod.employee:id,full_name', 'reimbursementType:id,code,label_id'])
            ->when(! $canSeeAll && $myActivePeriodId, fn ($q) => $q->where('employment_period_id', $myActivePeriodId))
            ->when(! $canSeeAll && ! $myActivePeriodId, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByDesc('period_year')
            ->get()
            ->map(fn (ReimbursementBalance $rb) => [
                'id' => $rb->id,
                'employee_name' => $rb->employmentPeriod?->employee?->full_name,
                'employee_number' => $rb->employmentPeriod?->employee_number,
                'type_label' => $rb->reimbursementType?->label_id,
                'period_year' => $rb->period_year,
                'limit_amount' => $rb->limit_amount,
                'reserved_amount' => $rb->reserved_amount,
                'used_amount' => $rb->used_amount,
                'remaining_amount' => $rb->remaining_amount,
            ]);

        return Inertia::render('Requests/Index', [
            'permissions' => [
                'canApprove' => $canApprove,
                'canManageLeave' => $canManageLeave,
                'canManageOvertime' => $canManageOvertime,
                'canManageReimb' => $canManageReimb,
                'canOverrideShortLeave' => $canOverrideShortLeave,
            ],
            'myActivePeriodId' => $myActivePeriodId,
            'filters' => [
                'type' => $typeFilter,
                'status' => $statusFilter,
            ],
            'requests' => $requests,
            'activeEmployees' => $activeEmployees,
            'leaveTypes' => LeaveType::query()->where('is_active', true)->orderBy('id')->get(),
            'leaveBalances' => $leaveBalances,
            'overtimeRules' => OvertimeRule::query()->with(['workSystem:id,code', 'dayType:id,code,label_id'])->orderBy('work_system_id')->orderBy('day_type_id')->orderBy('hour_from')->get(),
            'overtimeRecords' => $overtimeRecords,
            'reimbursementTypes' => ReimbursementType::query()->where('is_active', true)->orderBy('code')->get(),
            'reimbursementBalances' => $reimbBalances,
            'businessTrips' => BusinessTrip::query()
                ->with('employmentPeriod.employee:id,full_name')
                ->orderByDesc('start_date')
                ->limit(40)
                ->get()
                ->map(fn (BusinessTrip $bt) => [
                    'id' => $bt->id,
                    'employee_name' => $bt->employmentPeriod?->employee?->full_name,
                    'destination' => $bt->destination,
                    'trip_zone' => $bt->trip_zone,
                    'start_date' => $bt->start_date->toDateString(),
                    'end_date' => $bt->end_date->toDateString(),
                    'per_diem_snapshot_total' => $bt->per_diem_snapshot_total,
                    'cash_advance_amount' => $bt->cash_advance_amount,
                    'status' => $bt->status,
                ]),
            'shifts' => Shift::query()->where('is_active', true)->orderBy('code')->get(['id', 'company_id', 'code', 'name']),
            'missingClockOuts' => Attendance::query()
                ->with(['employmentPeriod.employee:id,full_name', 'employmentPeriod.activeAssignment.branch:id,time_zone', 'shift:id,code,name'])
                ->whereNotNull('clock_in_at')
                ->whereNull('clock_out_at')
                ->when(! $canSeeAll && $myActivePeriodId, fn ($q) => $q->where('employment_period_id', $myActivePeriodId))
                ->when(! $canSeeAll && ! $myActivePeriodId, fn ($q) => $q->whereRaw('1 = 0'))
                ->orderByDesc('work_date')
                ->limit(30)
                ->get()
                ->map(function (Attendance $a) {
                    $tz = $a->employmentPeriod?->activeAssignment?->branch?->time_zone ?: 'Asia/Jakarta';

                    return [
                        'id' => $a->id,
                        'employment_period_id' => $a->employment_period_id,
                        'employee_name' => $a->employmentPeriod?->employee?->full_name,
                        'employee_number' => $a->employmentPeriod?->employee_number,
                        'work_date' => $a->work_date?->toDateString(),
                        'shift_code' => $a->shift?->code,
                        'clock_in_local' => $a->clock_in_at?->copy()->setTimezone($tz)->format('H:i'),
                    ];
                }),
        ]);
    }

    public function storeAttendanceCorrection(Request $request): RedirectResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('attendance.manage') || $user->hasPermission('request.approve');

        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'correction_mode' => ['required', Rule::in(['missing_in', 'missing_out', 'both'])],
            'requested_clock_in_time' => ['nullable', 'date_format:H:i'],
            'requested_clock_out_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $mode = $validated['correction_mode'];
        if (in_array($mode, ['missing_in', 'both'], true) && empty($validated['requested_clock_in_time'])) {
            throw ValidationException::withMessages([
                'requested_clock_in_time' => 'Jam masuk wajib diisi untuk koreksi lupa clock-in.',
            ]);
        }
        if (in_array($mode, ['missing_out', 'both'], true) && empty($validated['requested_clock_out_time'])) {
            throw ValidationException::withMessages([
                'requested_clock_out_time' => 'Jam pulang wajib diisi untuk koreksi lupa clock-out.',
            ]);
        }

        $period = $this->resolveTargetPeriod($user, $canManage, $validated['employment_period_id'] ?? null);
        $period->load('activeAssignment.branch');
        $tz = $period->activeAssignment?->branch?->time_zone ?: 'Asia/Jakarta';
        $workDate = Carbon::parse($validated['work_date'])->toDateString();

        $existingAtt = Attendance::query()
            ->with('shift')
            ->where('employment_period_id', $period->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if ($mode === 'missing_out' && $existingAtt === null) {
            throw ValidationException::withMessages([
                'work_date' => "Belum ada catatan clock-in pada tanggal {$workDate}. Pilih jenis \"Lupa Clock In & Clock Out\".",
            ]);
        }

        $schedule = $existingAtt?->shift
            ? ['shift' => $existingAtt->shift]
            : $this->attendanceService->resolveScheduleForDate($period, $workDate);

        if ($schedule['shift'] === null) {
            throw ValidationException::withMessages([
                'work_date' => "Tidak ditemukan shift aktif untuk tanggal {$workDate}.",
            ]);
        }

        $reqInLocal = ! empty($validated['requested_clock_in_time'])
            ? Carbon::parse("{$workDate} {$validated['requested_clock_in_time']}:00", $tz)
            : $existingAtt?->clock_in_at?->copy()->setTimezone($tz);

        $reqOutLocal = null;
        if (! empty($validated['requested_clock_out_time'])) {
            $reqOutLocal = Carbon::parse("{$workDate} {$validated['requested_clock_out_time']}:00", $tz);
            if ($reqInLocal !== null && $schedule['shift']->is_overnight && $reqOutLocal->lt($reqInLocal)) {
                $reqOutLocal->addDay();
            }
            if ($reqInLocal !== null && $reqOutLocal->lt($reqInLocal)) {
                throw ValidationException::withMessages([
                    'requested_clock_out_time' => 'Jam pulang tidak boleh lebih awal dari jam masuk.',
                ]);
            }
        }

        $reqInUtc = ! empty($validated['requested_clock_in_time'])
            ? $reqInLocal?->copy()->setTimezone('UTC')
            : null;
        $reqOutUtc = $reqOutLocal?->copy()->setTimezone('UTC');

        $hrReq = DB::transaction(function () use ($period, $user, $existingAtt, $workDate, $reqInUtc, $reqOutUtc, $validated): HrRequest {
            $parent = $this->workflow->createParentAndApprovals(
                $period,
                'ATTENDANCE_CORRECTION',
                $user,
                trim($validated['reason'])
            );

            AttendanceCorrectionRequest::query()->create([
                'request_id' => $parent->id,
                'request_type_code' => 'ATTENDANCE_CORRECTION',
                'attendance_id' => $existingAtt?->id,
                'work_date' => $workDate,
                'requested_clock_in_at' => $reqInUtc,
                'requested_clock_out_at' => $reqOutUtc,
                'reason' => trim($validated['reason']),
            ]);

            return $parent;
        });

        $this->securityLogger->logAudit(
            $user->id,
            'submit_attendance_correction',
            'requests',
            $hrReq->id,
            newValues: [
                'request_number' => $hrReq->request_number,
                'work_date' => $workDate,
                'mode' => $mode,
            ],
            companyId: $period->company_id,
            request: $request
        );

        return back()->with('success', "Pengajuan koreksi absensi #{$hrReq->request_number} untuk tanggal {$workDate} berhasil dikirim.");
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('leave.manage');

        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_partial_day' => ['boolean'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:1000'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $period = $this->resolveTargetPeriod($user, $canManage, $validated['employment_period_id'] ?? null);
        $leaveType = LeaveType::query()->findOrFail((int) $validated['leave_type_id']);
        $isPartial = (bool) ($validated['is_partial_day'] ?? $leaveType->partial_allowed);

        if ($isPartial && ! $leaveType->partial_allowed) {
            throw ValidationException::withMessages([
                'is_partial_day' => "Jenis cuti {$leaveType->label_id} tidak mendukung izin parsial/jam.",
            ]);
        }

        if ($isPartial && ($validated['start_date'] !== $validated['end_date'] || empty($validated['start_time']) || empty($validated['end_time']))) {
            throw ValidationException::withMessages([
                'start_time' => 'Cuti jam berlaku untuk 1 tanggal dan wajib mengisi jam mulai & jam selesai.',
            ]);
        }

        $schedule = $this->attendanceService->resolveScheduleForDate($period, $validated['start_date']);
        $shift = $schedule['shift'];
        $minutesPerDay = $shift ? (int) $shift->working_minutes : 480;

        $daysPayload = [];
        $totalMinutes = 0;

        if ($isPartial) {
            $calc = $this->leaveLedger->calculateHourlyDuration(
                $validated['start_time'].':00',
                $validated['end_time'].':00',
                $shift
            );

            if ($calc['duration_minutes'] < $leaveType->minimum_duration_minutes) {
                throw ValidationException::withMessages([
                    'end_time' => "Durasi bersih ({$calc['duration_minutes']} menit) kurang dari minimum ({$leaveType->minimum_duration_minutes} menit).",
                ]);
            }

            if ($calc['duration_minutes'] % $leaveType->step_minutes !== 0) {
                throw ValidationException::withMessages([
                    'end_time' => "Durasi bersih ({$calc['duration_minutes']} menit) harus kelipatan {$leaveType->step_minutes} menit.",
                ]);
            }

            $totalMinutes = $calc['duration_minutes'];
            $daysPayload[] = [
                'work_date' => $validated['start_date'],
                'start_time' => $validated['start_time'].':00',
                'end_time' => $validated['end_time'].':00',
                'excluded_break_minutes' => $calc['excluded_break_minutes'],
                'duration_minutes' => $calc['duration_minutes'],
                'is_unpaid' => ! $leaveType->is_paid,
            ];
        } else {
            foreach (CarbonPeriod::create($validated['start_date'], $validated['end_date']) as $dt) {
                $totalMinutes += $minutesPerDay;
                $daysPayload[] = [
                    'work_date' => $dt->toDateString(),
                    'start_time' => null,
                    'end_time' => null,
                    'excluded_break_minutes' => 0,
                    'duration_minutes' => $minutesPerDay,
                    'is_unpaid' => ! $leaveType->is_paid,
                ];
            }
        }

        $usageMonth = Carbon::parse($validated['start_date'])->format('Y-m');
        $limitEval = $this->leaveLedger->evaluateMonthlyLimits(
            period: $period,
            leaveType: $leaveType,
            usageMonth: $usageMonth,
            requestedMinutes: $totalMinutes,
            actor: $user,
            overrideReason: $validated['override_reason'] ?? null,
        );

        $hrRequest = DB::transaction(function () use (
            $period, $user, $leaveType, $validated, $isPartial, $minutesPerDay, $totalMinutes, $daysPayload, $limitEval
        ): HrRequest {
            $parent = $this->workflow->createParentAndApprovals($period, 'LEAVE', $user, trim($validated['reason']));

            $leaveReq = LeaveRequest::query()->create([
                'request_id' => $parent->id,
                'request_type_code' => 'LEAVE',
                'leave_type_id' => $leaveType->id,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'is_partial_day' => $isPartial,
                'minutes_per_day' => $minutesPerDay,
                'total_minutes' => $totalMinutes,
                'unpaid_shortfall_minutes' => 0,
                'limit_breach_level' => $limitEval['breach_level'],
                'override_by' => $limitEval['override_by'],
                'override_reason' => ! empty($validated['override_reason']) ? trim($validated['override_reason']) : null,
                'reason' => trim($validated['reason']),
            ]);

            foreach ($daysPayload as $dayRow) {
                LeaveRequestDay::query()->create([
                    'leave_request_id' => $leaveReq->request_id,
                    ...$dayRow,
                ]);
            }

            $shortfall = $this->leaveLedger->reserveFifo($leaveReq, $period, $leaveType, $user->id);
            if ($shortfall > 0) {
                $leaveReq->unpaid_shortfall_minutes = $shortfall;
                $leaveReq->save();
            }

            return $parent;
        });

        $this->securityLogger->logAudit($user->id, 'submit_leave', 'requests', $hrRequest->id, newValues: ['total_minutes' => $totalMinutes], companyId: $period->company_id, request: $request);

        return back()->with('success', "Pengajuan cuti {$hrRequest->request_number} ({$totalMinutes} menit) berhasil dikirim.");
    }

    public function storeOvertime(Request $request): RedirectResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('overtime.manage');

        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'work_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $period = $this->resolveTargetPeriod($user, $canManage, $validated['employment_period_id'] ?? null);
        $tz = $period->activeAssignment()->with('branch')->first()?->branch?->time_zone ?: 'Asia/Jakarta';

        $startLocal = Carbon::parse("{$validated['work_date']} {$validated['start_time']}:00", $tz);
        $endLocal = Carbon::parse("{$validated['work_date']} {$validated['end_time']}:00", $tz);
        if ($endLocal->lte($startLocal)) {
            $endLocal->addDay();
        }
        $plannedMinutes = (int) $startLocal->diffInMinutes($endLocal);

        $schedule = $this->attendanceService->resolveScheduleForDate($period, $validated['work_date']);

        $hrRequest = DB::transaction(function () use ($period, $user, $validated, $startLocal, $endLocal, $plannedMinutes, $schedule): HrRequest {
            $parent = $this->workflow->createParentAndApprovals($period, 'OVERTIME', $user, trim($validated['reason']));

            OvertimeRequest::query()->create([
                'request_id' => $parent->id,
                'request_type_code' => 'OVERTIME',
                'work_date' => $validated['work_date'],
                'shift_id' => $schedule['shift']?->id,
                'planned_start_at' => $startLocal->copy()->setTimezone('UTC'),
                'planned_end_at' => $endLocal->copy()->setTimezone('UTC'),
                'planned_minutes' => $plannedMinutes,
                'reason' => trim($validated['reason']),
            ]);

            return $parent;
        });

        $this->securityLogger->logAudit($user->id, 'submit_overtime', 'requests', $hrRequest->id, newValues: ['planned_minutes' => $plannedMinutes], companyId: $period->company_id, request: $request);

        return back()->with('success', "Pengajuan lembur {$hrRequest->request_number} ({$plannedMinutes} menit) berhasil dikirim.");
    }

    public function storeWfh(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'work_location_note' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $period = $this->resolveTargetPeriod($user, $user->hasPermission('request.approve'), $validated['employment_period_id'] ?? null);

        $hrRequest = DB::transaction(function () use ($period, $user, $validated): HrRequest {
            $parent = $this->workflow->createParentAndApprovals($period, 'WFH', $user, trim($validated['reason']));

            WfhRequest::query()->create([
                'request_id' => $parent->id,
                'request_type_code' => 'WFH',
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'work_location_note' => ! empty($validated['work_location_note']) ? trim($validated['work_location_note']) : null,
                'reason' => trim($validated['reason']),
            ]);

            return $parent;
        });

        $this->securityLogger->logAudit($user->id, 'submit_wfh', 'requests', $hrRequest->id, companyId: $period->company_id, request: $request);

        return back()->with('success', "Pengajuan WFH {$hrRequest->request_number} berhasil dikirim.");
    }

    public function storeShiftChange(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'work_date' => ['required', 'date'],
            'to_shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $period = $this->resolveTargetPeriod($user, $user->hasPermission('request.approve'), $validated['employment_period_id'] ?? null);
        $schedule = $this->attendanceService->resolveScheduleForDate($period, $validated['work_date']);

        $hrRequest = DB::transaction(function () use ($period, $user, $validated, $schedule): HrRequest {
            $parent = $this->workflow->createParentAndApprovals($period, 'SHIFT_CHANGE', $user, trim($validated['reason']));

            ShiftChangeRequest::query()->create([
                'request_id' => $parent->id,
                'request_type_code' => 'SHIFT_CHANGE',
                'work_date' => $validated['work_date'],
                'from_shift_id' => $schedule['shift']?->id,
                'to_shift_id' => (int) $validated['to_shift_id'],
                'reason' => trim($validated['reason']),
            ]);

            return $parent;
        });

        $this->securityLogger->logAudit($user->id, 'submit_shift_change', 'requests', $hrRequest->id, companyId: $period->company_id, request: $request);

        return back()->with('success', "Pengajuan ubah shift {$hrRequest->request_number} berhasil dikirim.");
    }

    public function storeReimbursement(Request $request): RedirectResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('reimbursement.manage');

        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'reimbursement_type_id' => ['required', 'integer', 'exists:reimbursement_types,id'],
            'business_trip_id' => ['nullable', 'integer', 'exists:business_trips,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.expense_date' => ['required', 'date'],
            'items.*.merchant_name' => ['nullable', 'string', 'max:150'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.claimed_amount' => ['required', 'numeric', 'min:1'],
            'items.*.receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $period = $this->resolveTargetPeriod($user, $canManage, $validated['employment_period_id'] ?? null);
        $type = ReimbursementType::query()->findOrFail((int) $validated['reimbursement_type_id']);
        $totalClaimed = round(collect($validated['items'])->sum(fn ($it) => (float) $it['claimed_amount']), 2);
        $periodYear = (int) Carbon::parse($validated['items'][0]['expense_date'])->format('Y');

        $hrRequest = DB::transaction(function () use ($request, $period, $user, $type, $validated, $totalClaimed, $periodYear): HrRequest {
            $parent = $this->workflow->createParentAndApprovals($period, 'REIMBURSEMENT', $user, ! empty($validated['description']) ? trim($validated['description']) : null);

            $reimbReq = ReimbursementRequest::query()->create([
                'request_id' => $parent->id,
                'request_type_code' => 'REIMBURSEMENT',
                'reimbursement_type_id' => $type->id,
                'business_trip_id' => $validated['business_trip_id'] ?? null,
                'total_claimed_amount' => $totalClaimed,
                'total_approved_amount' => null,
                'payout_status' => 'unpaid',
                'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            ]);

            foreach ($validated['items'] as $idx => $item) {
                $receiptFileId = null;
                if ($request->hasFile("items.{$idx}.receipt")) {
                    $stored = $this->fileService->store(
                        file: $request->file("items.{$idx}.receipt"),
                        category: 'reimbursement_receipt',
                        companyId: $period->company_id,
                        uploadedBy: $user->id,
                        retentionMonths: 120,
                    );
                    $receiptFileId = $stored->id;
                }

                ReimbursementItem::query()->create([
                    'reimbursement_request_id' => $reimbReq->request_id,
                    'expense_date' => $item['expense_date'],
                    'merchant_name' => ! empty($item['merchant_name']) ? trim($item['merchant_name']) : null,
                    'description' => trim($item['description']),
                    'claimed_amount' => round((float) $item['claimed_amount'], 2),
                    'receipt_file_id' => $receiptFileId,
                ]);
            }

            $this->reimbursementLedger->validateAndReserve($reimbReq, $period, $type, $periodYear, $user->id);

            return $parent;
        });

        $this->securityLogger->logAudit($user->id, 'submit_reimbursement', 'requests', $hrRequest->id, newValues: ['total_claimed_amount' => $totalClaimed], companyId: $period->company_id, request: $request);

        return back()->with('success', "Klaim reimbursement {$hrRequest->request_number} sebesar Rp ".number_format($totalClaimed, 0, ',', '.').' berhasil dikirim.');
    }

    public function storeBusinessTrip(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'employment_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'trip_zone' => ['required', Rule::in(['domestic', 'international'])],
            'destination' => ['required', 'string', 'max:200'],
            'purpose' => ['required', 'string', 'max:1000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'requested_cash_advance' => ['nullable', 'numeric', 'min:0'],
        ]);

        $period = $this->resolveTargetPeriod($user, $user->hasPermission('request.approve'), $validated['employment_period_id'] ?? null);
        $days = (int) Carbon::parse($validated['start_date'])->diffInDays(Carbon::parse($validated['end_date'])) + 1;
        $rate = PerDiemRate::query()
            ->where('company_id', $period->company_id)
            ->where('trip_zone', $validated['trip_zone'])
            ->orderByRaw('job_level_id IS NULL ASC')
            ->orderByDesc('effective_from')
            ->first();
        $estimatedPerDiem = round(($rate ? (float) $rate->daily_rate : 0.0) * $days, 2);

        $hrRequest = DB::transaction(function () use ($period, $user, $validated, $estimatedPerDiem): HrRequest {
            $parent = $this->workflow->createParentAndApprovals($period, 'BUSINESS_TRIP', $user, trim($validated['purpose']));

            BusinessTripRequest::query()->create([
                'request_id' => $parent->id,
                'request_type_code' => 'BUSINESS_TRIP',
                'trip_zone' => $validated['trip_zone'],
                'destination' => trim($validated['destination']),
                'purpose' => trim($validated['purpose']),
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'estimated_per_diem' => $estimatedPerDiem,
                'requested_cash_advance' => round((float) ($validated['requested_cash_advance'] ?? 0), 2),
            ]);

            return $parent;
        });

        $this->securityLogger->logAudit($user->id, 'submit_business_trip', 'requests', $hrRequest->id, companyId: $period->company_id, request: $request);

        return back()->with('success', "Pengajuan perjalanan dinas {$hrRequest->request_number} berhasil dikirim.");
    }

    public function decide(Request $request, HrRequest $hrRequest): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([Approval::DECISION_APPROVED, Approval::DECISION_REJECTED])],
            'comment' => ['nullable', 'string', 'max:1000'],
            'approved_amount' => ['nullable', 'numeric', 'min:0'],
            'monthly_wage_override' => ['nullable', 'numeric', 'min:0'],
        ]);

        $updated = $this->workflow->decide(
            request: $hrRequest,
            actor: $request->user(),
            decision: $validated['decision'],
            comment: $validated['comment'] ?? null,
            approvedAmount: isset($validated['approved_amount']) ? (float) $validated['approved_amount'] : null,
            monthlyWageOverride: isset($validated['monthly_wage_override']) ? (float) $validated['monthly_wage_override'] : null,
        );

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'request_'.$validated['decision'],
            entityTable: 'requests',
            entityId: $updated->id,
            newValues: ['decision' => $validated['decision'], 'comment' => $validated['comment'] ?? null],
            companyId: $updated->company_id,
            request: $request,
        );

        return back()->with('success', "Pengajuan {$updated->request_number} telah {$validated['decision']}.");
    }

    public function comment(Request $request, HrRequest $hrRequest): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        RequestComment::query()->create([
            'request_id' => $hrRequest->id,
            'user_id' => $request->user()->id,
            'body' => trim($validated['body']),
            'is_internal' => false,
        ]);

        return back()->with('success', 'Komentar ditambahkan.');
    }

    public function allocateLeaveBalance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'period_year' => ['required', 'integer', 'between:2020,2100'],
            'entitled_minutes' => ['required', 'integer', 'min:0', 'max:100000'],
            'carried_over_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'valid_from' => ['required', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail((int) $validated['employment_period_id']);
        $leaveType = LeaveType::query()->findOrFail((int) $validated['leave_type_id']);

        $bucket = $this->leaveLedger->allocateBucket(
            period: $period,
            leaveType: $leaveType,
            periodYear: (int) $validated['period_year'],
            entitledMinutes: (int) $validated['entitled_minutes'],
            carriedOverMinutes: (int) ($validated['carried_over_minutes'] ?? 0),
            validFrom: $validated['valid_from'],
            expiresAt: $validated['expires_at'] ?? null,
            actorUserId: $request->user()->id,
            notes: ! empty($validated['notes']) ? trim($validated['notes']) : null,
        );

        $this->securityLogger->logAudit($request->user()->id, 'allocate_leave', 'leave_balances', $bucket->id, newValues: $bucket->toArray(), companyId: $period->company_id, request: $request);

        return back()->with('success', "Saldo cuti {$leaveType->code} tahun {$bucket->period_year} berhasil dialokasikan ({$bucket->balance_minutes} menit).");
    }

    public function allocateReimbursementBalance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'reimbursement_type_id' => ['required', 'integer', 'exists:reimbursement_types,id'],
            'period_year' => ['required', 'integer', 'between:2020,2100'],
            'limit_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail((int) $validated['employment_period_id']);
        $type = ReimbursementType::query()->findOrFail((int) $validated['reimbursement_type_id']);

        $bal = $this->reimbursementLedger->allocateBalance(
            period: $period,
            type: $type,
            periodYear: (int) $validated['period_year'],
            limitAmount: (float) $validated['limit_amount'],
            actorUserId: $request->user()->id,
            notes: ! empty($validated['notes']) ? trim($validated['notes']) : null,
        );

        $this->securityLogger->logAudit($request->user()->id, 'allocate_reimbursement', 'reimbursement_balances', $bal->id, newValues: $bal->toArray(), companyId: $period->company_id, request: $request);

        return back()->with('success', "Plafon reimbursement {$type->code} tahun {$bal->period_year} berhasil disimpan.");
    }

    private function resolveTargetPeriod($user, bool $canManage, ?int $requestedPeriodId): EmploymentPeriod
    {
        if ($canManage && $requestedPeriodId !== null) {
            return EmploymentPeriod::query()->whereNull('termination_date')->findOrFail($requestedPeriodId);
        }

        if ($user->employee_id === null) {
            throw ValidationException::withMessages([
                'employment_period_id' => 'Pilih karyawan aktif terlebih dahulu.',
            ]);
        }

        $period = EmploymentPeriod::query()
            ->where('employee_id', $user->employee_id)
            ->whereNull('termination_date')
            ->orderByDesc('id')
            ->first();

        if ($period === null) {
            throw ValidationException::withMessages([
                'employment_period_id' => 'Anda tidak memiliki masa kerja aktif.',
            ]);
        }

        return $period;
    }
}
