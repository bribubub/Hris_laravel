<?php

namespace App\Services\Reimbursement;

use App\Models\EmploymentPeriod;
use App\Models\ReimbursementBalance;
use App\Models\ReimbursementBalanceTransaction;
use App\Models\ReimbursementPolicy;
use App\Models\ReimbursementRequest;
use App\Models\ReimbursementType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Atomic Reimbursement Policy & Balance Ledger Service (Modul 8).
 */
final class ReimbursementLedgerService
{
    public function resolvePolicy(ReimbursementType $type, EmploymentPeriod $period, string $date): ?ReimbursementPolicy
    {
        $jobLevelId = $period->activeAssignment()->with('position')->first()?->position?->job_level_id;

        // Prefer job_level specific policy, fall back to company-wide (job_level_id IS NULL)
        return ReimbursementPolicy::query()
            ->where('reimbursement_type_id', $type->id)
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($q) use ($date): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            })
            ->where(function ($q) use ($jobLevelId): void {
                $q->whereNull('job_level_id');
                if ($jobLevelId) {
                    $q->orWhere('job_level_id', $jobLevelId);
                }
            })
            ->orderByRaw('job_level_id IS NULL ASC')
            ->orderByDesc('effective_from')
            ->first();
    }

    public function allocateBalance(
        EmploymentPeriod $period,
        ReimbursementType $type,
        int $periodYear,
        float $limitAmount,
        int $actorUserId,
        ?string $notes = null,
    ): ReimbursementBalance {
        return DB::transaction(function () use ($period, $type, $periodYear, $limitAmount, $actorUserId, $notes): ReimbursementBalance {
            $bal = ReimbursementBalance::query()
                ->where('employment_period_id', $period->id)
                ->where('reimbursement_type_id', $type->id)
                ->where('period_year', $periodYear)
                ->lockForUpdate()
                ->first();

            if ($bal === null) {
                $bal = ReimbursementBalance::query()->create([
                    'employment_period_id' => $period->id,
                    'reimbursement_type_id' => $type->id,
                    'period_year' => $periodYear,
                    'limit_amount' => $limitAmount,
                    'reserved_amount' => 0,
                    'used_amount' => 0,
                    'remaining_amount' => $limitAmount,
                ]);

                ReimbursementBalanceTransaction::query()->create([
                    'reimbursement_balance_id' => $bal->id,
                    'transaction_type' => 'allocation',
                    'delta_amount' => $limitAmount,
                    'balance_after_amount' => $limitAmount,
                    'notes' => $notes ?? "Alokasi plafon reimbursement tahun {$periodYear}",
                    'created_by' => $actorUserId,
                    'created_at' => now(),
                ]);

                return $bal;
            }

            $delta = round($limitAmount - $bal->limit_amount, 2);
            $bal->limit_amount = $limitAmount;
            $bal->remaining_amount = round($bal->remaining_amount + $delta, 2);
            $bal->save();

            if ($delta != 0.0) {
                ReimbursementBalanceTransaction::query()->create([
                    'reimbursement_balance_id' => $bal->id,
                    'transaction_type' => 'adjustment',
                    'delta_amount' => $delta,
                    'balance_after_amount' => $bal->remaining_amount,
                    'notes' => $notes ?? 'Penyesuaian plafon reimbursement',
                    'created_by' => $actorUserId,
                    'created_at' => now(),
                ]);
            }

            return $bal;
        });
    }

    /**
     * Validate claim policy ceiling and reserve annual limit atomically inside an active transaction.
     */
    public function validateAndReserve(
        ReimbursementRequest $reimbRequest,
        EmploymentPeriod $period,
        ReimbursementType $type,
        int $periodYear,
        int $actorUserId,
    ): void {
        $claimed = (float) $reimbRequest->total_claimed_amount;
        $policy = $this->resolvePolicy($type, $period, now('Asia/Jakarta')->toDateString());

        if ($policy !== null && $policy->max_per_claim_amount !== null && $claimed > (float) $policy->max_per_claim_amount) {
            throw ValidationException::withMessages([
                'items' => 'Total klaim (Rp '.number_format($claimed, 0, ',', '.').') melebihi batas per klaim (Rp '.number_format((float) $policy->max_per_claim_amount, 0, ',', '.').').',
            ]);
        }

        if (! $type->has_annual_limit) {
            return;
        }

        $bal = ReimbursementBalance::query()
            ->where('employment_period_id', $period->id)
            ->where('reimbursement_type_id', $type->id)
            ->where('period_year', $periodYear)
            ->lockForUpdate()
            ->first();

        // Auto-initialize balance bucket from policy if not yet created for the year
        if ($bal === null && $policy !== null && $policy->annual_limit_amount !== null) {
            $bal = ReimbursementBalance::query()->create([
                'employment_period_id' => $period->id,
                'reimbursement_type_id' => $type->id,
                'period_year' => $periodYear,
                'limit_amount' => $policy->annual_limit_amount,
                'reserved_amount' => 0,
                'used_amount' => 0,
                'remaining_amount' => $policy->annual_limit_amount,
            ]);

            ReimbursementBalanceTransaction::query()->create([
                'reimbursement_balance_id' => $bal->id,
                'transaction_type' => 'allocation',
                'delta_amount' => $policy->annual_limit_amount,
                'balance_after_amount' => $policy->annual_limit_amount,
                'notes' => "Inisialisasi plafon otomatis tahun {$periodYear}",
                'created_by' => $actorUserId,
                'created_at' => now(),
            ]);
        }

        if ($bal === null || (float) $bal->remaining_amount < $claimed) {
            $avail = $bal ? (float) $bal->remaining_amount : 0.0;
            throw ValidationException::withMessages([
                'items' => 'Sisa plafon tahunan tidak mencukupi (tersedia Rp '.number_format($avail, 0, ',', '.').').',
            ]);
        }

        $bal->remaining_amount = round((float) $bal->remaining_amount - $claimed, 2);
        $bal->reserved_amount = round((float) $bal->reserved_amount + $claimed, 2);
        $bal->save();

        ReimbursementBalanceTransaction::query()->create([
            'reimbursement_balance_id' => $bal->id,
            'reimbursement_request_id' => $reimbRequest->request_id,
            'transaction_type' => 'reserved',
            'delta_amount' => -$claimed,
            'balance_after_amount' => $bal->remaining_amount,
            'notes' => "Reservasi klaim #{$reimbRequest->request_id}",
            'created_by' => $actorUserId,
            'created_at' => now(),
        ]);
    }

    public function commitApproved(ReimbursementRequest $reimbRequest, float $approvedAmount, int $actorUserId): void
    {
        $reimbRequest->load('reimbursementType');
        $type = $reimbRequest->reimbursementType;

        $reimbRequest->total_approved_amount = $approvedAmount;
        $reimbRequest->payout_status = $type->payout_method === 'direct_transfer' ? 'queued_transfer' : 'queued_payroll';
        $reimbRequest->save();

        $tx = ReimbursementBalanceTransaction::query()
            ->where('reimbursement_request_id', $reimbRequest->request_id)
            ->where('transaction_type', 'reserved')
            ->first();

        if ($tx === null) {
            return;
        }

        $reservedQty = abs((float) $tx->delta_amount);
        $refundDiff = max(0.0, round($reservedQty - $approvedAmount, 2));

        $bal = ReimbursementBalance::query()
            ->where('id', $tx->reimbursement_balance_id)
            ->lockForUpdate()
            ->first();

        if ($bal === null) {
            return;
        }

        $bal->reserved_amount = max(0.0, round((float) $bal->reserved_amount - $reservedQty, 2));
        $bal->used_amount = round((float) $bal->used_amount + $approvedAmount, 2);
        $bal->remaining_amount = round((float) $bal->remaining_amount + $refundDiff, 2);
        $bal->save();

        ReimbursementBalanceTransaction::query()->create([
            'reimbursement_balance_id' => $bal->id,
            'reimbursement_request_id' => $reimbRequest->request_id,
            'transaction_type' => 'approved',
            'delta_amount' => $refundDiff,
            'balance_after_amount' => $bal->remaining_amount,
            'notes' => 'Disetujui sebesar Rp '.number_format($approvedAmount, 0, ',', '.'),
            'created_by' => $actorUserId,
            'created_at' => now(),
        ]);
    }

    public function releaseReserved(ReimbursementRequest $reimbRequest, int $actorUserId): void
    {
        $tx = ReimbursementBalanceTransaction::query()
            ->where('reimbursement_request_id', $reimbRequest->request_id)
            ->where('transaction_type', 'reserved')
            ->first();

        if ($tx === null) {
            return;
        }

        $reservedQty = abs((float) $tx->delta_amount);
        $bal = ReimbursementBalance::query()
            ->where('id', $tx->reimbursement_balance_id)
            ->lockForUpdate()
            ->first();

        if ($bal === null) {
            return;
        }

        $bal->reserved_amount = max(0.0, round((float) $bal->reserved_amount - $reservedQty, 2));
        $bal->remaining_amount = round((float) $bal->remaining_amount + $reservedQty, 2);
        $bal->save();

        ReimbursementBalanceTransaction::query()->create([
            'reimbursement_balance_id' => $bal->id,
            'reimbursement_request_id' => $reimbRequest->request_id,
            'transaction_type' => 'released',
            'delta_amount' => $reservedQty,
            'balance_after_amount' => $bal->remaining_amount,
            'notes' => 'Pengembalian plafon (Ditolak / Dibatalkan)',
            'created_by' => $actorUserId,
            'created_at' => now(),
        ]);
    }
}
