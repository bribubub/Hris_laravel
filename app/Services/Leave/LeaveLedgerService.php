<?php

namespace App\Services\Leave;

use App\Models\EmploymentPeriod;
use App\Models\LeaveBalance;
use App\Models\LeaveBalanceTransaction;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atomic minute-based Leave & Hourly Leave FIFO Ledger Service (Modul 7):
 * - Break-time exclusion for hourly leave (Pola 4)
 * - Monthly soft/hard limit checks against `v_leave_monthly_usage`
 * - FIFO bucket reservation/approval/release with `lockForUpdate()`
 */
final class LeaveLedgerService
{
    /**
     * Pola 4: net hourly leave minutes = (end - start) - overlap with shift break.
     *
     * @return array{duration_minutes: int, excluded_break_minutes: int}
     */
    public function calculateHourlyDuration(string $startTime, string $endTime, ?Shift $shift): array
    {
        $baseDate = '2026-01-01';
        $start = Carbon::parse("{$baseDate} {$startTime}");
        $end = Carbon::parse("{$baseDate} {$endTime}");

        if ($end->lte($start)) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai izin harus lebih besar dari jam mulai.',
            ]);
        }

        $grossMinutes = (int) $start->diffInMinutes($end);
        $excludedBreak = 0;

        if ($shift !== null && $shift->break_start_time && $shift->break_end_time) {
            $breakStart = Carbon::parse("{$baseDate} {$shift->break_start_time}");
            $breakEnd = Carbon::parse("{$baseDate} {$shift->break_end_time}");

            if ($breakEnd->gt($breakStart)) {
                $overlapStart = $start->gt($breakStart) ? $start : $breakStart;
                $overlapEnd = $end->lt($breakEnd) ? $end : $breakEnd;

                if ($overlapEnd->gt($overlapStart)) {
                    $excludedBreak = (int) $overlapStart->diffInMinutes($overlapEnd);
                }
            }
        }

        $netMinutes = max(0, $grossMinutes - $excludedBreak);
        if ($netMinutes <= 0) {
            throw ValidationException::withMessages([
                'end_time' => 'Durasi bersih izin setelah dikurangi jam istirahat harus lebih dari 0 menit.',
            ]);
        }

        return [
            'duration_minutes' => $netMinutes,
            'excluded_break_minutes' => $excludedBreak,
        ];
    }

    /**
     * Evaluate monthly soft/hard limits using SQL view `v_leave_monthly_usage`.
     *
     * @return array{breach_level: string, override_by: ?int}
     */
    public function evaluateMonthlyLimits(
        EmploymentPeriod $period,
        LeaveType $leaveType,
        string $usageMonth,
        int $requestedMinutes,
        User $actor,
        ?string $overrideReason = null,
    ): array {
        $existingMinutes = (int) (DB::table('v_leave_monthly_usage')
            ->where('employment_period_id', $period->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('usage_month', $usageMonth)
            ->value('total_minutes_used_or_pending') ?? 0);

        $projected = $existingMinutes + $requestedMinutes;

        if ($leaveType->hard_limit_monthly_minutes !== null && $projected > $leaveType->hard_limit_monthly_minutes) {
            if (! $actor->hasPermission('short_leave.override') || empty(trim((string) $overrideReason))) {
                throw ValidationException::withMessages([
                    'override_reason' => "Melebihi batas maksimal bulanan ({$leaveType->hard_limit_monthly_minutes} menit; terpakai {$existingMinutes} menit). Diperlukan izin short_leave.override dan alasan override.",
                ]);
            }

            return [
                'breach_level' => 'hard',
                'override_by' => $actor->id,
            ];
        }

        if ($leaveType->soft_limit_monthly_minutes !== null && $projected > $leaveType->soft_limit_monthly_minutes) {
            return [
                'breach_level' => 'soft',
                'override_by' => null,
            ];
        }

        return [
            'breach_level' => 'none',
            'override_by' => null,
        ];
    }

    /**
     * Grant or adjust a yearly leave balance bucket atomically.
     */
    public function allocateBucket(
        EmploymentPeriod $period,
        LeaveType $leaveType,
        int $periodYear,
        int $entitledMinutes,
        int $carriedOverMinutes,
        string $validFrom,
        ?string $expiresAt,
        int $actorUserId,
        ?string $notes = null,
    ): LeaveBalance {
        return DB::transaction(function () use (
            $period, $leaveType, $periodYear, $entitledMinutes, $carriedOverMinutes,
            $validFrom, $expiresAt, $actorUserId, $notes
        ): LeaveBalance {
            $bucket = LeaveBalance::query()
                ->where('employment_period_id', $period->id)
                ->where('leave_type_id', $leaveType->id)
                ->where('period_year', $periodYear)
                ->lockForUpdate()
                ->first();

            if ($bucket === null) {
                $totalGrant = $entitledMinutes + $carriedOverMinutes;
                $bucket = LeaveBalance::query()->create([
                    'employment_period_id' => $period->id,
                    'leave_type_id' => $leaveType->id,
                    'period_year' => $periodYear,
                    'valid_from' => $validFrom,
                    'expires_at' => $expiresAt,
                    'entitled_minutes' => $entitledMinutes,
                    'carried_over_minutes' => $carriedOverMinutes,
                    'reserved_minutes' => 0,
                    'used_minutes' => 0,
                    'balance_minutes' => $totalGrant,
                ]);

                if ($entitledMinutes > 0) {
                    LeaveBalanceTransaction::query()->create([
                        'leave_balance_id' => $bucket->id,
                        'transaction_type' => 'accrual',
                        'delta_minutes' => $entitledMinutes,
                        'balance_after_minutes' => $entitledMinutes,
                        'notes' => $notes ?? "Alokasi hak cuti tahun {$periodYear}",
                        'created_by' => $actorUserId,
                        'created_at' => now(),
                    ]);
                }

                if ($carriedOverMinutes > 0) {
                    LeaveBalanceTransaction::query()->create([
                        'leave_balance_id' => $bucket->id,
                        'transaction_type' => 'carry_over',
                        'delta_minutes' => $carriedOverMinutes,
                        'balance_after_minutes' => $totalGrant,
                        'notes' => $notes ?? "Carry-over saldo ke tahun {$periodYear}",
                        'created_by' => $actorUserId,
                        'created_at' => now(),
                    ]);
                }

                return $bucket;
            }

            $delta = ($entitledMinutes + $carriedOverMinutes) - ($bucket->entitled_minutes + $bucket->carried_over_minutes);
            $bucket->entitled_minutes = $entitledMinutes;
            $bucket->carried_over_minutes = $carriedOverMinutes;
            $bucket->expires_at = $expiresAt;
            $bucket->balance_minutes = $bucket->balance_minutes + $delta;
            $bucket->save();

            if ($delta !== 0) {
                LeaveBalanceTransaction::query()->create([
                    'leave_balance_id' => $bucket->id,
                    'transaction_type' => 'adjustment',
                    'delta_minutes' => $delta,
                    'balance_after_minutes' => $bucket->balance_minutes,
                    'notes' => $notes ?? 'Penyesuaian alokasi saldo cuti',
                    'created_by' => $actorUserId,
                    'created_at' => now(),
                ]);
            }

            return $bucket;
        });
    }

    /**
     * Reserve leave minutes FIFO (earliest expiring buckets first) inside an active transaction.
     * Returns unpaid_shortfall_minutes (0 unless allow_unpaid_shortfall = true).
     */
    public function reserveFifo(
        LeaveRequest $leaveRequest,
        EmploymentPeriod $period,
        LeaveType $leaveType,
        int $actorUserId,
        bool $allowUnpaidOverride = false,
    ): int {
        // Non-balance types (e.g., SICK or UNPAID with 0 entitlement and no deduct_from) skip balance deduction
        if (! $leaveType->is_paid || ($leaveType->annual_entitlement_minutes === 0 && $leaveType->deduct_from_leave_type_id === null)) {
            return $leaveType->is_paid ? 0 : $leaveRequest->total_minutes;
        }

        $targetTypeId = $leaveType->effectiveBalanceLeaveTypeId();
        $today = now('Asia/Jakarta')->toDateString();

        $buckets = LeaveBalance::query()
            ->where('employment_period_id', $period->id)
            ->where('leave_type_id', $targetTypeId)
            ->where('balance_minutes', '>', 0)
            ->where(function ($q) use ($today): void {
                $q->whereNull('expires_at')
                    ->orWhereDate('expires_at', '>=', $today);
            })
            ->orderByRaw('expires_at IS NULL ASC')
            ->orderBy('expires_at')
            ->orderBy('period_year')
            ->lockForUpdate()
            ->get();

        $totalAvailable = (int) $buckets->sum('balance_minutes');
        $requested = (int) $leaveRequest->total_minutes;
        $shortfall = max(0, $requested - $totalAvailable);

        if ($shortfall > 0 && ! $leaveType->allow_unpaid_shortfall && ! $allowUnpaidOverride) {
            throw ValidationException::withMessages([
                'leave_type_id' => "Saldo cuti tidak mencukupi (tersedia {$totalAvailable} menit, dibutuhkan {$requested} menit).",
            ]);
        }

        $remainingToReserve = $requested - $shortfall;

        foreach ($buckets as $bucket) {
            if ($remainingToReserve <= 0) {
                break;
            }

            $take = min($remainingToReserve, (int) $bucket->balance_minutes);
            if ($take <= 0) {
                continue;
            }

            $bucket->balance_minutes -= $take;
            $bucket->reserved_minutes += $take;
            $bucket->save();

            LeaveBalanceTransaction::query()->create([
                'leave_balance_id' => $bucket->id,
                'leave_request_id' => $leaveRequest->request_id,
                'transaction_type' => 'reserved',
                'delta_minutes' => -$take,
                'balance_after_minutes' => $bucket->balance_minutes,
                'notes' => "Reservasi FIFO pengajuan #{$leaveRequest->request_id}",
                'created_by' => $actorUserId,
                'created_at' => now(),
            ]);

            $remainingToReserve -= $take;
        }

        return $shortfall;
    }

    /**
     * Convert reserved minutes to used minutes upon final approval.
     */
    public function commitApproved(LeaveRequest $leaveRequest, int $actorUserId): void
    {
        $reservations = LeaveBalanceTransaction::query()
            ->where('leave_request_id', $leaveRequest->request_id)
            ->where('transaction_type', 'reserved')
            ->get();

        foreach ($reservations as $tx) {
            $qty = abs((int) $tx->delta_minutes);
            if ($qty <= 0) {
                continue;
            }

            $bucket = LeaveBalance::query()
                ->where('id', $tx->leave_balance_id)
                ->lockForUpdate()
                ->first();

            if ($bucket === null) {
                continue;
            }

            $bucket->reserved_minutes = max(0, $bucket->reserved_minutes - $qty);
            $bucket->used_minutes += $qty;
            $bucket->save();

            LeaveBalanceTransaction::query()->create([
                'leave_balance_id' => $bucket->id,
                'leave_request_id' => $leaveRequest->request_id,
                'transaction_type' => 'approved',
                'delta_minutes' => 0,
                'balance_after_minutes' => $bucket->balance_minutes,
                'notes' => "Finalisasi pemotongan {$qty} menit (Approved)",
                'created_by' => $actorUserId,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Release reserved minutes back to original buckets upon rejection or cancellation.
     */
    public function releaseReserved(LeaveRequest $leaveRequest, int $actorUserId, string $txType = 'released'): void
    {
        $reservations = LeaveBalanceTransaction::query()
            ->where('leave_request_id', $leaveRequest->request_id)
            ->where('transaction_type', 'reserved')
            ->get();

        foreach ($reservations as $tx) {
            $qty = abs((int) $tx->delta_minutes);
            if ($qty <= 0) {
                continue;
            }

            $bucket = LeaveBalance::query()
                ->where('id', $tx->leave_balance_id)
                ->lockForUpdate()
                ->first();

            if ($bucket === null) {
                continue;
            }

            $bucket->reserved_minutes = max(0, $bucket->reserved_minutes - $qty);
            $bucket->balance_minutes += $qty;
            $bucket->save();

            LeaveBalanceTransaction::query()->create([
                'leave_balance_id' => $bucket->id,
                'leave_request_id' => $leaveRequest->request_id,
                'transaction_type' => $txType,
                'delta_minutes' => $qty,
                'balance_after_minutes' => $bucket->balance_minutes,
                'notes' => "Pengembalian reservasi {$qty} menit ({$txType})",
                'created_by' => $actorUserId,
                'created_at' => now(),
            ]);
        }
    }
}
