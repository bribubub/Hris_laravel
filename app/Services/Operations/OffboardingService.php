<?php

namespace App\Services\Operations;

use App\Models\AssetAssignment;
use App\Models\EmployeeChecklist;
use App\Models\EmployeeSalary;
use App\Models\EmploymentPeriod;
use App\Models\FinalSettlement;
use App\Models\FinalSettlementItem;
use App\Models\LeaveBalance;
use App\Models\LifecycleChecklistTemplate;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\SalaryComponent;
use App\Models\Termination;
use App\Models\TerminationType;
use App\Models\TrainingBond;
use App\Models\User;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Offboarding, Lifecycle Checklists & Final Settlement Engine (PP 35/2021 + PP 68/2009).
 */
class OffboardingService
{
    public function __construct(
        private readonly TrainingService $trainingService,
        private readonly PrivateFileService $privateFiles,
        private readonly SecurityLogger $securityLogger,
    ) {}

    /**
     * Copy active company checklist templates into employee_checklists for onboarding/transfer/offboarding.
     */
    public function instantiateChecklists(
        EmploymentPeriod $period,
        string $stage,
        ?int $terminationId = null,
        ?string $dueDate = null
    ): int {
        $templates = LifecycleChecklistTemplate::query()
            ->where('company_id', $period->company_id)
            ->where('stage', $stage)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $created = 0;
        foreach ($templates as $tpl) {
            EmployeeChecklist::query()->create([
                'employment_period_id' => $period->id,
                'termination_id' => $terminationId,
                'template_id' => $tpl->id,
                'stage' => $stage,
                'title' => $tpl->title,
                'is_blocking' => $tpl->is_blocking,
                'status' => 'pending',
                'due_date' => $dueDate,
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * Initiate termination and auto-generate offboarding checklists from company templates.
     *
     * @param  array<string, mixed>  $data
     */
    public function initiateTermination(
        EmploymentPeriod $period,
        array $data,
        User $actor,
        ?UploadedFile $decreeFile = null
    ): Termination {
        if (Termination::query()->where('employment_period_id', $period->id)->exists()) {
            throw new DomainException('Proses terminasi untuk periode kerja karyawan ini sudah tercatat.');
        }

        return DB::transaction(function () use ($period, $data, $actor, $decreeFile): Termination {
            $decreeFileId = null;
            if ($decreeFile !== null) {
                $stored = $this->privateFiles->store($decreeFile, 'termination_decree', $period->company_id, $actor->id, 120);
                $decreeFileId = $stored->id;
            }

            $termination = Termination::query()->create([
                'employment_period_id' => $period->id,
                'termination_type_id' => (int) $data['termination_type_id'],
                'resignation_request_id' => ! empty($data['resignation_request_id']) ? (int) $data['resignation_request_id'] : null,
                'notice_date' => ! empty($data['notice_date']) ? $data['notice_date'] : null,
                'effective_termination_date' => $data['effective_termination_date'],
                'reason' => trim((string) $data['reason']),
                'is_eligible_for_rehire' => (bool) ($data['is_eligible_for_rehire'] ?? true),
                'clearance_status' => 'in_progress',
                'exit_interview_notes' => ! empty($data['exit_interview_notes']) ? trim((string) $data['exit_interview_notes']) : null,
                'decree_file_id' => $decreeFileId,
                'processed_by' => $actor->id,
            ]);

            $this->instantiateChecklists(
                $period,
                'offboarding',
                $termination->id,
                $data['effective_termination_date']
            );

            $this->securityLogger->logAudit(
                $actor->id,
                'create',
                'terminations',
                $termination->id,
                null,
                $termination->toArray(),
                $period->company_id
            );

            return $termination->fresh(['employmentPeriod.employee', 'terminationType', 'checklists']);
        });
    }

    /**
     * Evaluate blocking clearance prerequisites for a termination.
     *
     * @return array{blocking_checklists_pending: int, unreturned_assets: int, can_complete_clearance: bool}
     */
    public function evaluateClearance(Termination $termination): array
    {
        $blockingPending = EmployeeChecklist::query()
            ->where('termination_id', $termination->id)
            ->where('is_blocking', true)
            ->where('status', 'pending')
            ->count();

        $unreturnedAssets = AssetAssignment::query()
            ->where('employment_period_id', $termination->employment_period_id)
            ->whereNull('returned_at')
            ->count();

        return [
            'blocking_checklists_pending' => $blockingPending,
            'unreturned_assets' => $unreturnedAssets,
            'can_complete_clearance' => $blockingPending === 0 && $unreturnedAssets === 0,
        ];
    }

    /**
     * Complete or waive termination clearance (enforcing blocking items & unreturned assets when completing).
     */
    public function finalizeClearance(
        Termination $termination,
        string $mode,
        User $actor,
        ?string $exitInterviewNotes = null
    ): Termination {
        if (! in_array($mode, ['completed', 'waived'], true)) {
            throw new DomainException('Status clearance tidak valid.');
        }

        if ($mode === 'completed') {
            $eval = $this->evaluateClearance($termination);
            if (! $eval['can_complete_clearance']) {
                $reasons = [];
                if ($eval['blocking_checklists_pending'] > 0) {
                    $reasons[] = "{$eval['blocking_checklists_pending']} checklist wajib (blocking) belum selesai";
                }
                if ($eval['unreturned_assets'] > 0) {
                    $reasons[] = "{$eval['unreturned_assets']} aset perusahaan belum dikembalikan";
                }
                throw new DomainException('Clearance belum dapat diselesaikan: ' . implode(' dan ', $reasons) . '.');
            }
        }

        $old = $termination->toArray();
        $termination->update([
            'clearance_status' => $mode,
            'exit_interview_notes' => $exitInterviewNotes !== null && trim($exitInterviewNotes) !== ''
                ? trim($exitInterviewNotes)
                : $termination->exit_interview_notes,
        ]);

        $this->securityLogger->logAudit(
            $actor->id,
            'update',
            'terminations',
            $termination->id,
            $old,
            $termination->fresh()->toArray(),
            $termination->employmentPeriod->company_id
        );

        return $termination->fresh();
    }

    /**
     * Calculate (or recalculate while draft) PP 35/2021 Final Settlement + PP 68/2009 Final Tax,
     * unused annual leave cash-out, active loan payoff, and pro-rata training bond penalties.
     *
     * @param  array<string, mixed>  $options
     */
    public function calculateFinalSettlement(
        Termination $termination,
        User $actor,
        array $options = []
    ): FinalSettlement {
        $termination->loadMissing(['employmentPeriod.employee', 'terminationType', 'finalSettlement']);

        $existing = $termination->finalSettlement;
        if ($existing !== null && $existing->status !== 'draft') {
            throw new DomainException('Final Settlement yang sudah disetujui/dibayar tidak dapat dihitung ulang.');
        }

        $period = $termination->employmentPeriod;
        $termType = $termination->terminationType;
        $hireDate = Carbon::parse($period->hire_date)->startOfDay();
        $termDate = Carbon::parse($termination->effective_termination_date)->startOfDay();

        $daysWorked = max(0, $hireDate->diffInDays($termDate));
        $tenureYears = round($daysWorked / 365.25, 2);
        $fullYears = (int) floor($daysWorked / 365.25);
        $monthsWorked = max(1, (int) round($daysWorked / 30.4375));

        $monthlyFixedWage = $this->resolveFixedMonthlyWage($period);

        // 1. PP 35/2021 Uang Pesangon (UP) & UPMK
        $items = [];
        $severanceTotal = 0.0;
        $upmkTotal = 0.0;

        $ruleCode = $termType->severance_rule_code ?? 'PP35_RESIGN';
        if ($ruleCode === 'PP35_PKWT_COMP') {
            // Pasal 16 PP 35/2021: Kompensasi PKWT = (masa kerja dalam bulan / 12) * 1 bulan upah
            $pkwtComp = round(($monthsWorked / 12) * $monthlyFixedWage, 2);
            if ($pkwtComp > 0) {
                $severanceTotal = $pkwtComp;
                $items[] = [
                    'item_category' => 'severance',
                    'description' => "Uang Kompensasi PKWT PP 35/2021 ({$monthsWorked}/12 × Rp " . number_format($monthlyFixedWage, 0, ',', '.') . ')',
                    'direction' => 'credit',
                    'amount' => $pkwtComp,
                    'source_table' => 'termination_types',
                    'source_id' => $termType->id,
                ];
            }
        } else {
            [$upMultiplier, $upmkMultiplier] = $this->resolvePp35Multipliers($ruleCode);
            $upBaseMonths = $this->pp35SeveranceMonths($fullYears);
            $upmkBaseMonths = $this->pp35UpmkMonths($fullYears);

            $upMonths = round($upBaseMonths * $upMultiplier, 2);
            $upmkMonths = round($upmkBaseMonths * $upmkMultiplier, 2);

            if ($upMonths > 0 && $monthlyFixedWage > 0) {
                $severanceTotal = round($upMonths * $monthlyFixedWage, 2);
                $items[] = [
                    'item_category' => 'severance',
                    'description' => "Uang Pesangon (UP) PP 35/2021 ({$upMonths}× Upah Tetap)",
                    'direction' => 'credit',
                    'amount' => $severanceTotal,
                    'source_table' => 'termination_types',
                    'source_id' => $termType->id,
                ];
            }

            if ($upmkMonths > 0 && $monthlyFixedWage > 0) {
                $upmkTotal = round($upmkMonths * $monthlyFixedWage, 2);
                $items[] = [
                    'item_category' => 'upmk',
                    'description' => "Uang Penghargaan Masa Kerja (UPMK) PP 35/2021 ({$upmkMonths}× Upah Tetap)",
                    'direction' => 'credit',
                    'amount' => $upmkTotal,
                    'source_table' => 'termination_types',
                    'source_id' => $termType->id,
                ];
            }
        }

        // 2. Unused Annual Leave Cash-out (Uang Penggantian Hak — Cuti Tahunan belum gugur)
        $unusedLeaveMinutes = (int) LeaveBalance::query()
            ->join('leave_types', 'leave_types.id', '=', 'leave_balances.leave_type_id')
            ->where('leave_balances.employment_period_id', $period->id)
            ->where('leave_types.code', 'ANNUAL')
            ->where('leave_balances.balance_minutes', '>', 0)
            ->where('leave_balances.expires_at', '>=', $termDate->toDateString())
            ->sum('leave_balances.balance_minutes');

        if ($unusedLeaveMinutes > 0 && $monthlyFixedWage > 0) {
            $unusedDays = round($unusedLeaveMinutes / 480, 2);
            $leaveCashout = round($unusedDays * ($monthlyFixedWage / 21), 2);
            if ($leaveCashout > 0) {
                $items[] = [
                    'item_category' => 'unused_leave',
                    'description' => "Penggantian Sisa Cuti Tahunan ({$unusedDays} hari / {$unusedLeaveMinutes} menit)",
                    'direction' => 'credit',
                    'amount' => $leaveCashout,
                    'source_table' => 'leave_balances',
                    'source_id' => null,
                ];
            }
        }

        // 3. Optional Prorated Salary / Uang Pisah / Asset Damage passed via options
        $proratedSalary = round(max(0.0, (float) ($options['prorated_salary'] ?? 0)), 2);
        if ($proratedSalary > 0) {
            $items[] = [
                'item_category' => 'prorated_salary',
                'description' => 'Gaji Prorata Bulan Terakhir',
                'direction' => 'credit',
                'amount' => $proratedSalary,
                'source_table' => null,
                'source_id' => null,
            ];
        }

        $otherCredit = round(max(0.0, (float) ($options['other_credit'] ?? 0)), 2);
        if ($otherCredit > 0) {
            $items[] = [
                'item_category' => 'other',
                'description' => ! empty($options['other_credit_note'])
                    ? trim((string) $options['other_credit_note'])
                    : 'Uang Pisah / Hak Lainnya',
                'direction' => 'credit',
                'amount' => $otherCredit,
                'source_table' => null,
                'source_id' => null,
            ];
        }

        // 4. Active Loan Payoff Deduction
        $activeLoans = Loan::query()
            ->where('employment_period_id', $period->id)
            ->where('status', 'active')
            ->where('remaining_balance', '>', 0)
            ->get();

        foreach ($activeLoans as $loan) {
            $items[] = [
                'item_category' => 'loan_payoff',
                'description' => "Pelunasan Sisa Pinjaman Karyawan ({$loan->loan_number})",
                'direction' => 'debit',
                'amount' => round((float) $loan->remaining_balance, 2),
                'source_table' => 'loans',
                'source_id' => $loan->id,
            ];
        }

        // 5. Active Training Bond Pro-Rata Penalty Deduction
        $activeBonds = TrainingBond::query()
            ->with('enrollment.training')
            ->where('employment_period_id', $period->id)
            ->where('status', 'active')
            ->get();

        foreach ($activeBonds as $bond) {
            $penalty = $this->trainingService->calculateBondPenalty($bond, $termDate);
            if ($penalty > 0) {
                $trainingTitle = $bond->enrollment?->training?->title ?? 'Pelatihan';
                $modeLabel = $bond->is_prorated ? 'Prorata' : 'Penuh';
                $items[] = [
                    'item_category' => 'training_bond_penalty',
                    'description' => "Penalti Ikatan Dinas ({$modeLabel}) — {$trainingTitle}",
                    'direction' => 'debit',
                    'amount' => $penalty,
                    'source_table' => 'training_bonds',
                    'source_id' => $bond->id,
                ];
            }
        }

        // 6. Optional Asset Damage Deduction
        $assetDamage = round(max(0.0, (float) ($options['asset_damage'] ?? 0)), 2);
        if ($assetDamage > 0) {
            $items[] = [
                'item_category' => 'asset_damage',
                'description' => ! empty($options['asset_damage_note'])
                    ? trim((string) $options['asset_damage_note'])
                    : 'Ganti Rugi Kerusakan / Kehilangan Aset',
                'direction' => 'debit',
                'amount' => $assetDamage,
                'source_table' => null,
                'source_id' => null,
            ];
        }

        // Totals & PPh 21 Final Pesangon (PP 68/2009)
        $totalEntitlements = 0.0;
        $totalDeductions = 0.0;
        foreach ($items as $item) {
            if ($item['direction'] === 'credit') {
                $totalEntitlements += $item['amount'];
            } else {
                $totalDeductions += $item['amount'];
            }
        }

        $pph21Final = $this->calculatePph21FinalSeverance($severanceTotal + $upmkTotal);
        $netSettlement = round($totalEntitlements - $totalDeductions - $pph21Final, 2);

        return DB::transaction(function () use (
            $termination,
            $period,
            $existing,
            $tenureYears,
            $totalEntitlements,
            $totalDeductions,
            $pph21Final,
            $netSettlement,
            $items,
            $actor
        ): FinalSettlement {
            $settlement = $existing ?? new FinalSettlement([
                'termination_id' => $termination->id,
                'employment_period_id' => $period->id,
                'status' => 'draft',
            ]);

            $settlement->fill([
                'tenure_years_snapshot' => $tenureYears,
                'total_entitlements' => round($totalEntitlements, 2),
                'total_deductions' => round($totalDeductions, 2),
                'pph21_final_severance' => round($pph21Final, 2),
                'net_settlement_amount' => $netSettlement,
            ]);
            $settlement->save();

            FinalSettlementItem::query()
                ->where('final_settlement_id', $settlement->id)
                ->delete();

            foreach ($items as $item) {
                FinalSettlementItem::query()->create(array_merge($item, [
                    'final_settlement_id' => $settlement->id,
                ]));
            }

            $this->securityLogger->logAudit(
                $actor->id,
                'update',
                'final_settlements',
                $settlement->id,
                null,
                $settlement->fresh()->toArray(),
                $period->company_id
            );

            return $settlement->fresh(['items', 'termination.terminationType', 'employmentPeriod.employee']);
        });
    }

    /**
     * Approve (or mark paid) Final Settlement, settle active loans & training bonds,
     * stamp employment_periods.termination_date, and deactivate employee's user account.
     */
    public function approveFinalSettlement(
        FinalSettlement $settlement,
        User $actor,
        bool $markPaid = false
    ): FinalSettlement {
        $settlement->loadMissing(['termination', 'employmentPeriod.employee', 'items']);
        $termination = $settlement->termination;

        if ($termination->clearance_status === 'in_progress') {
            throw new DomainException('Clearance offboarding harus berstatus Selesai atau Diabaikan (Waived) sebelum Final Settlement disetujui.');
        }

        if ($settlement->status === 'paid') {
            throw new DomainException('Final Settlement ini sudah berstatus dibayar.');
        }

        return DB::transaction(function () use ($settlement, $termination, $actor, $markPaid): FinalSettlement {
            $oldValues = $settlement->toArray();
            $now = now();
            $newStatus = $markPaid ? 'paid' : 'approved';

            $settlement->update([
                'status' => $newStatus,
                'approved_by' => $settlement->approved_by ?? $actor->id,
                'approved_at' => $settlement->approved_at ?? $now,
                'paid_at' => $markPaid ? $now : $settlement->paid_at,
            ]);

            // Settle active loans linked to this settlement
            $loanIds = $settlement->items
                ->where('source_table', 'loans')
                ->pluck('source_id')
                ->filter()
                ->all();

            if (! empty($loanIds)) {
                Loan::query()
                    ->whereIn('id', $loanIds)
                    ->where('status', 'active')
                    ->update([
                        'remaining_balance' => 0,
                        'status' => 'paid_off',
                    ]);

                LoanInstallment::query()
                    ->whereIn('loan_id', $loanIds)
                    ->where('status', 'scheduled')
                    ->update([
                        'status' => 'settled_early',
                        'paid_at' => $now,
                    ]);
            }

            // Mark breached training bonds as settled
            $bondIds = $settlement->items
                ->where('source_table', 'training_bonds')
                ->pluck('source_id')
                ->filter()
                ->all();

            if (! empty($bondIds)) {
                TrainingBond::query()
                    ->whereIn('id', $bondIds)
                    ->where('status', 'active')
                    ->update([
                        'status' => 'breached_settled',
                    ]);
            }

            // Stamp termination_date on employment_periods
            $period = $settlement->employmentPeriod;
            if ($period->termination_date === null) {
                $period->update([
                    'termination_date' => $termination->effective_termination_date,
                ]);
            }

            // Zero Trust: deactivate employee's user account if no other active employment period exists
            $hasOtherActivePeriod = EmploymentPeriod::query()
                ->where('employee_id', $period->employee_id)
                ->where('id', '!=', $period->id)
                ->whereNull('termination_date')
                ->exists();

            if (! $hasOtherActivePeriod) {
                $userIds = User::query()
                    ->where('employee_id', $period->employee_id)
                    ->where('status', User::STATUS_ACTIVE)
                    ->pluck('id');

                if ($userIds->isNotEmpty()) {
                    User::query()
                        ->whereIn('id', $userIds)
                        ->update(['status' => User::STATUS_INACTIVE]);

                    if (config('session.driver') === 'database') {
                        DB::table(config('session.table', 'sessions'))
                            ->whereIn('user_id', $userIds)
                            ->delete();
                    }
                }
            }

            $this->securityLogger->logAudit(
                $actor->id,
                'approve',
                'final_settlements',
                $settlement->id,
                $oldValues,
                $settlement->fresh()->toArray(),
                $period->company_id
            );

            return $settlement->fresh(['items', 'termination', 'employmentPeriod.employee']);
        });
    }

    /**
     * PP 68/2009 progressive PPh 21 Final for Uang Pesangon / UPMK paid lump-sum:
     * 0–50jt: 0%, >50–100jt: 5%, >100–500jt: 15%, >500jt: 25%.
     */
    public function calculatePph21FinalSeverance(float $taxableSeverance): float
    {
        if ($taxableSeverance <= 50_000_000) {
            return 0.0;
        }

        $tax = 0.0;
        $brackets = [
            [50_000_000, 100_000_000, 0.05],
            [100_000_000, 500_000_000, 0.15],
            [500_000_000, PHP_FLOAT_MAX, 0.25],
        ];

        foreach ($brackets as [$lower, $upper, $rate]) {
            if ($taxableSeverance > $lower) {
                $slice = min($taxableSeverance, $upper) - $lower;
                $tax += $slice * $rate;
            }
        }

        return round($tax, 2);
    }

    private function resolveFixedMonthlyWage(EmploymentPeriod $period): float
    {
        $salary = EmployeeSalary::query()
            ->with(['components.salaryComponent'])
            ->where('employment_period_id', $period->id)
            ->orderByRaw('effective_to IS NULL DESC')
            ->orderByDesc('effective_from')
            ->first();

        if (! $salary) {
            return 0.0;
        }

        $fixedWage = 0.0;
        foreach ($salary->components as $comp) {
            $master = $comp->salaryComponent;
            if ($master && $master->component_type === 'earning' && $master->is_fixed_wage) {
                $fixedWage += (float) $comp->amount;
            }
        }

        return round($fixedWage, 2);
    }

    /**
     * @return array{0: float, 1: float} [UP multiplier, UPMK multiplier]
     */
    private function resolvePp35Multipliers(string $ruleCode): array
    {
        return match ($ruleCode) {
            'PP35_EFFICIENCY' => [1.0, 1.0],
            'PP35_RETIREMENT' => [1.75, 1.0],
            'PP35_DECEASED' => [2.0, 1.0],
            'PP35_RESIGN', 'PP35_MISCONDUCT' => [0.0, 0.0],
            default => [0.0, 0.0],
        };
    }

    private function pp35SeveranceMonths(int $fullYears): int
    {
        return min(9, $fullYears + 1);
    }

    private function pp35UpmkMonths(int $fullYears): int
    {
        return match (true) {
            $fullYears < 3 => 0,
            $fullYears < 6 => 2,
            $fullYears < 9 => 3,
            $fullYears < 12 => 4,
            $fullYears < 15 => 5,
            $fullYears < 18 => 6,
            $fullYears < 21 => 7,
            $fullYears < 24 => 8,
            default => 10,
        };
    }
}
