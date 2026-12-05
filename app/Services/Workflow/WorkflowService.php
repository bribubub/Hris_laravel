<?php

namespace App\Services\Workflow;

use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\Attendance;
use App\Models\AttendanceAdjustment;
use App\Models\BusinessTrip;
use App\Models\EmploymentPeriod;
use App\Models\HrRequest;
use App\Models\LookupValue;
use App\Models\Notification;
use App\Models\OvertimeRecord;
use App\Models\PerDiemRate;
use App\Models\ShiftRoster;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Leave\LeaveLedgerService;
use App\Services\Overtime\OvertimeCalculatorService;
use App\Services\Reimbursement\ReimbursementLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unified Workflow Engine for Modul 6 (`requests` + `approval_flows`/`steps`/`approvals`).
 * Handles submission, multi-step approval, rejection, cancellation, and post-approval hooks
 * across Leave, Overtime, Attendance Correction, Shift Change, WFH, Reimbursement & Business Trips.
 */
final class WorkflowService
{
    public function __construct(
        private readonly LeaveLedgerService $leaveLedger,
        private readonly OvertimeCalculatorService $overtimeCalculator,
        private readonly ReimbursementLedgerService $reimbursementLedger,
        private readonly AttendanceService $attendanceService,
    ) {}

    public function statusId(string $code): int
    {
        return (int) LookupValue::query()
            ->where('category', 'request_status')
            ->where('code', $code)
            ->value('id');
    }

    public function generateRequestNumber(int $companyId, string $typeCode): string
    {
        $prefix = 'REQ-'.substr($typeCode, 0, 5).'-'.now()->format('Ym').'-';
        $count = HrRequest::query()
            ->where('company_id', $companyId)
            ->where('request_number', 'like', $prefix.'%')
            ->count();

        return $prefix.str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Create parent `requests` header and instantiate matching `approvals` steps.
     * Must be invoked inside an active DB::transaction().
     */
    public function createParentAndApprovals(
        EmploymentPeriod $period,
        string $typeCode,
        User $submitter,
        ?string $notes = null,
    ): HrRequest {
        $pendingStatusId = $this->statusId('PENDING');

        $req = HrRequest::query()->create([
            'company_id' => $period->company_id,
            'employment_period_id' => $period->id,
            'request_type_code' => $typeCode,
            'request_number' => $this->generateRequestNumber((int) $period->company_id, $typeCode),
            'status_id' => $pendingStatusId,
            'submitted_by' => $submitter->id,
            'submitted_at' => now(),
            'notes' => $notes,
        ]);

        $assignment = $period->activeAssignment()->first();

        $flow = ApprovalFlow::query()
            ->with('steps')
            ->where('company_id', $period->company_id)
            ->where('request_type_code', $typeCode)
            ->where('is_active', true)
            ->where(function ($q) use ($assignment): void {
                $q->whereNull('branch_id');
                if ($assignment?->branch_id) {
                    $q->orWhere('branch_id', $assignment->branch_id);
                }
            })
            ->where(function ($q) use ($assignment): void {
                $q->whereNull('department_id');
                if ($assignment?->department_id) {
                    $q->orWhere('department_id', $assignment->department_id);
                }
            })
            ->orderBy('priority')
            ->first();

        if ($flow !== null) {
            foreach ($flow->steps as $step) {
                $approverUserId = null;

                if ($step->approver_source === 'direct_manager' && $assignment?->manager_period_id) {
                    $mgrEmpId = EmploymentPeriod::query()
                        ->where('id', $assignment->manager_period_id)
                        ->value('employee_id');
                    $approverUserId = $mgrEmpId
                        ? User::query()->where('employee_id', $mgrEmpId)->value('id')
                        : null;
                } elseif ($step->approver_source === 'specific_user') {
                    $approverUserId = $step->specific_user_id;
                }

                Approval::query()->create([
                    'request_id' => $req->id,
                    'approval_step_id' => $step->id,
                    'step_order' => $step->step_order,
                    'approver_user_id' => $approverUserId,
                    'decision' => Approval::DECISION_PENDING,
                    'is_override' => false,
                ]);
            }
        }

        return $req;
    }

    /**
     * Decide on a pending request step atomically (`approved` or `rejected`).
     */
    public function decide(
        HrRequest $request,
        User $actor,
        string $decision,
        ?string $comment = null,
        ?float $approvedAmount = null,
        ?float $monthlyWageOverride = null,
    ): HrRequest {
        return DB::transaction(function () use ($request, $actor, $decision, $comment, $approvedAmount, $monthlyWageOverride): HrRequest {
            /** @var HrRequest $locked */
            $locked = HrRequest::query()
                ->with(['status', 'employmentPeriod.activeAssignment.branch'])
                ->where('id', $request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status?->code !== 'PENDING') {
                throw ValidationException::withMessages([
                    'decision' => 'Pengajuan ini sudah difinalisasi dan tidak dapat diubah lagi.',
                ]);
            }

            $pendingStep = Approval::query()
                ->where('request_id', $locked->id)
                ->where('decision', Approval::DECISION_PENDING)
                ->orderBy('step_order')
                ->lockForUpdate()
                ->first();

            if ($pendingStep !== null) {
                $isOverride = $pendingStep->approver_user_id !== null && (int) $pendingStep->approver_user_id !== $actor->id;
                $pendingStep->fill([
                    'approver_user_id' => $actor->id,
                    'decision' => $decision,
                    'is_override' => $isOverride,
                    'comment' => $comment ? trim($comment) : null,
                    'decided_at' => now(),
                ]);
                $pendingStep->save();
            }

            if ($decision === Approval::DECISION_REJECTED) {
                // Skip remaining pending steps
                Approval::query()
                    ->where('request_id', $locked->id)
                    ->where('decision', Approval::DECISION_PENDING)
                    ->update(['decision' => Approval::DECISION_SKIPPED]);

                $locked->status_id = $this->statusId('REJECTED');
                $locked->finalized_at = now();
                $locked->save();

                $this->runOnRejectedHook($locked, $actor);

                return $locked;
            }

            // Check if any pending steps remain
            $moreSteps = Approval::query()
                ->where('request_id', $locked->id)
                ->where('decision', Approval::DECISION_PENDING)
                ->exists();

            if (! $moreSteps) {
                $locked->status_id = $this->statusId('APPROVED');
                $locked->finalized_at = now();
                $locked->save();

                $this->runOnApprovedHook($locked, $actor, $approvedAmount, $monthlyWageOverride);
            }

            return $locked;
        });
    }

    private function runOnApprovedHook(
        HrRequest $req,
        User $actor,
        ?float $approvedAmount,
        ?float $monthlyWageOverride,
    ): void {
        $period = $req->employmentPeriod;

        match ($req->request_type_code) {
            'LEAVE' => (function () use ($req, $actor): void {
                $leave = $req->leaveRequest;
                if ($leave) {
                    $this->leaveLedger->commitApproved($leave, $actor->id);
                }
            })(),

            'REIMBURSEMENT' => (function () use ($req, $actor, $approvedAmount): void {
                $reimb = $req->reimbursementRequest;
                if ($reimb) {
                    $amount = $approvedAmount ?? (float) $reimb->total_claimed_amount;
                    $this->reimbursementLedger->commitApproved($reimb, $amount, $actor->id);
                }
            })(),

            'OVERTIME' => (function () use ($req, $period, $monthlyWageOverride): void {
                $ot = $req->overtimeRequest;
                if (! $ot) {
                    return;
                }
                $calc = $this->overtimeCalculator->calculate(
                    period: $period,
                    workDate: $ot->work_date->toDateString(),
                    payableMinutes: (int) $ot->planned_minutes,
                    monthlyFixedWageOverride: $monthlyWageOverride,
                );

                OvertimeRecord::query()->create([
                    'employment_period_id' => $period->id,
                    'overtime_request_id' => $ot->request_id,
                    'work_date' => $ot->work_date,
                    'day_type_id' => $calc['day_type_id'],
                    'actual_minutes' => $ot->planned_minutes,
                    'payable_minutes' => $ot->planned_minutes,
                    'hourly_wage_snapshot' => $calc['hourly_wage'],
                    'multiplier_breakdown_json' => $calc['breakdown'],
                    'calculated_amount' => $calc['calculated_amount'],
                    'is_paid' => false,
                ]);
            })(),

            'SHIFT_CHANGE' => (function () use ($req, $period, $actor): void {
                $sc = $req->shiftChangeRequest;
                if (! $sc) {
                    return;
                }
                ShiftRoster::query()->updateOrCreate(
                    [
                        'employment_period_id' => $period->id,
                        'work_date' => $sc->work_date->toDateString(),
                    ],
                    [
                        'shift_id' => $sc->to_shift_id,
                        'is_day_off' => false,
                        'notes' => "Approved Shift Change #{$req->request_number}",
                        'created_by' => $actor->id,
                    ]
                );
            })(),

            'ATTENDANCE_CORRECTION' => (function () use ($req, $period, $actor): void {
                $corr = $req->attendanceCorrectionRequest;
                if (! $corr) {
                    return;
                }

                $workDate = $corr->work_date->toDateString();
                $tz = $period->activeAssignment?->branch?->time_zone ?: 'Asia/Jakarta';

                $att = $corr->attendance_id
                    ? Attendance::query()->with('shift')->find($corr->attendance_id)
                    : Attendance::query()
                        ->with('shift')
                        ->where('employment_period_id', $period->id)
                        ->whereDate('work_date', $workDate)
                        ->first();

                $oldIn = $att?->clock_in_at;
                $oldOut = $att?->clock_out_at;
                $newIn = $corr->requested_clock_in_at ?? $oldIn;
                $newOut = $corr->requested_clock_out_at ?? $oldOut;

                if ($att === null) {
                    $schedule = $this->attendanceService->resolveScheduleForDate($period, $workDate);
                    $shift = $schedule['shift'];
                    if (! $shift) {
                        throw ValidationException::withMessages([
                            'decision' => "Tidak ditemukan shift aktif untuk tanggal {$workDate}.",
                        ]);
                    }

                    $officeTypeId = LookupValue::query()
                        ->where('category', 'attendance_type')
                        ->where('code', 'OFFICE')
                        ->value('id')
                        ?? LookupValue::query()
                            ->where('category', 'attendance_type')
                            ->where('is_active', true)
                            ->orderBy('sort_order')
                            ->value('id');

                    $metrics = $this->attendanceService->calculateMetrics(
                        shift: $shift,
                        workDate: $workDate,
                        branchTimeZone: $tz,
                        clockInUtc: $newIn,
                        clockOutUtc: $newOut,
                    );

                    $att = Attendance::query()->create([
                        'employment_period_id' => $period->id,
                        'work_date' => $workDate,
                        'shift_id' => $shift->id,
                        'attendance_type_id' => $officeTypeId,
                        'clock_in_at' => $newIn,
                        'clock_out_at' => $newOut,
                        'is_offsite_in' => false,
                        'is_offsite_out' => false,
                        'late_minutes' => $metrics['late_minutes'],
                        'early_out_minutes' => $metrics['early_out_minutes'],
                        'worked_minutes' => $metrics['worked_minutes'],
                        'approval_status' => Attendance::STATUS_APPROVED,
                        'approved_by' => $actor->id,
                        'approved_at' => now(),
                        'notes' => "Koreksi Absensi #{$req->request_number}: {$corr->reason}",
                    ]);

                    $corr->attendance_id = $att->id;
                    $corr->save();
                } else {
                    $metrics = $this->attendanceService->calculateMetrics(
                        shift: $att->shift,
                        workDate: $att->work_date->toDateString(),
                        branchTimeZone: $tz,
                        clockInUtc: $newIn,
                        clockOutUtc: $newOut,
                    );

                    $att->fill([
                        'clock_in_at' => $newIn,
                        'clock_out_at' => $newOut,
                        'late_minutes' => $metrics['late_minutes'],
                        'early_out_minutes' => $metrics['early_out_minutes'],
                        'worked_minutes' => $metrics['worked_minutes'],
                        'approval_status' => Attendance::STATUS_APPROVED,
                        'approved_by' => $actor->id,
                        'approved_at' => now(),
                    ]);
                    $att->save();
                }

                AttendanceAdjustment::query()->create([
                    'attendance_id' => $att->id,
                    'correction_request_id' => $corr->request_id,
                    'old_clock_in_at' => $oldIn,
                    'new_clock_in_at' => $newIn,
                    'old_clock_out_at' => $oldOut,
                    'new_clock_out_at' => $newOut,
                    'reason' => $corr->reason,
                    'adjusted_by' => $actor->id,
                    'created_at' => now(),
                ]);

                if ($newOut !== null) {
                    $this->attendanceService->resolveMissingClockOutFlags(
                        $att,
                        $actor->id,
                        "Disetujui melalui Koreksi Absensi #{$req->request_number}"
                    );
                }

                $empUser = User::query()
                    ->where('employee_id', $period->employee_id)
                    ->where('status', User::STATUS_ACTIVE)
                    ->first();
                if ($empUser) {
                    Notification::query()->create([
                        'user_id' => $empUser->id,
                        'channel' => 'in_app',
                        'category' => 'attendance_correction_approved',
                        'title' => "Koreksi Absensi Disetujui ({$workDate})",
                        'body' => "Pengajuan #{$req->request_number} telah disetujui dan catatan absensi tanggal {$workDate} telah diperbarui.",
                        'action_url' => '/attendance',
                        'created_at' => now(),
                    ]);
                }
            })(),

            'BUSINESS_TRIP' => (function () use ($req, $period): void {
                $bt = $req->businessTripRequest;
                if (! $bt) {
                    return;
                }
                $days = (int) $bt->start_date->diffInDays($bt->end_date) + 1;
                $rate = PerDiemRate::query()
                    ->where('company_id', $period->company_id)
                    ->where('trip_zone', $bt->trip_zone)
                    ->orderByRaw('job_level_id IS NULL ASC')
                    ->orderByDesc('effective_from')
                    ->first();

                $daily = $rate ? (float) $rate->daily_rate : 0.0;

                BusinessTrip::query()->create([
                    'business_trip_request_id' => $bt->request_id,
                    'employment_period_id' => $period->id,
                    'per_diem_rate_id' => $rate?->id,
                    'trip_zone' => $bt->trip_zone,
                    'destination' => $bt->destination,
                    'start_date' => $bt->start_date,
                    'end_date' => $bt->end_date,
                    'per_diem_daily_snapshot' => $daily,
                    'per_diem_snapshot_total' => round($daily * $days, 2),
                    'cash_advance_amount' => $bt->requested_cash_advance,
                    'status' => 'scheduled',
                ]);
            })(),

            default => null,
        };
    }

    private function runOnRejectedHook(HrRequest $req, User $actor): void
    {
        if ($req->request_type_code === 'LEAVE' && $req->leaveRequest) {
            $this->leaveLedger->releaseReserved($req->leaveRequest, $actor->id, 'released');
        } elseif ($req->request_type_code === 'REIMBURSEMENT' && $req->reimbursementRequest) {
            $this->reimbursementLedger->releaseReserved($req->reimbursementRequest, $actor->id);
        }
    }
}
