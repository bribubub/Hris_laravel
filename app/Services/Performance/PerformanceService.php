<?php

namespace App\Services\Performance;

use App\Models\Appraisal;
use App\Models\EmploymentPeriod;
use App\Models\Kpi;
use App\Models\KpiProgress;
use App\Models\KpiTargetOverride;
use App\Models\KpiTemplate;
use App\Models\KpiTemplateItem;
use App\Models\LookupValue;
use App\Models\RatingScale;
use App\Models\ReviewCycle;
use App\Models\User;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Modul 11 Performance & KPI Engine:
 * - Template activation enforced by MySQL trigger `trg_kpi_templates_weight_check_bu` (SUM = 100.00%)
 * - Multi-scope KPI Target Override resolution (Branch+Dept > Branch > Dept > Default)
 * - Polarity-aware scoring (higher_better / lower_better / exact_target)
 * - Auto Rating Scale grading & Probation Pass/Extend employment status hook
 */
class PerformanceService
{
    public function __construct(
        private readonly PrivateFileService $privateFiles,
        private readonly SecurityLogger $securityLogger,
    ) {}

    /**
     * Activate a draft KPI template; relies on & handles MySQL trigger trg_kpi_templates_weight_check_bu.
     */
    public function activateTemplate(KpiTemplate $template, User $actor): KpiTemplate
    {
        if ($template->status === 'active') {
            return $template;
        }

        $old = $template->toArray();

        try {
            $template->update(['status' => 'active']);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), '100.00%') || str_contains($e->getMessage(), '1644')) {
                $totalWeight = (float) $template->items()->sum('weight_pct');
                throw new DomainException(
                    'Template KPI tidak dapat diaktifkan karena total bobot item saat ini '
                    . number_format($totalWeight, 2) . '% (harus tepat 100.00%).'
                );
            }

            throw $e;
        }

        $this->securityLogger->logAudit(
            $actor->id,
            'activate',
            'kpi_templates',
            $template->id,
            $old,
            $template->fresh()->toArray(),
            $template->company_id
        );

        return $template->fresh(['items.definition']);
    }

    /**
     * Resolve effective target for a template item using override specificity:
     * 1. Exact Branch + Department match
     * 2. Branch-only match
     * 3. Department-only match
     * 4. Template default_target
     */
    public function resolveEffectiveTarget(
        KpiTemplateItem $item,
        ?int $branchId,
        ?int $departmentId,
        string $asOfDate
    ): float {
        $overrides = KpiTargetOverride::query()
            ->where('kpi_template_item_id', $item->id)
            ->where('effective_from', '<=', $asOfDate)
            ->where(function ($q) use ($asOfDate): void {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $asOfDate);
            })
            ->orderByDesc('effective_from')
            ->get();

        if ($branchId !== null && $departmentId !== null) {
            $exact = $overrides->first(fn (KpiTargetOverride $ov) => $ov->branch_id === $branchId && $ov->department_id === $departmentId);
            if ($exact) {
                return (float) $exact->override_target;
            }
        }

        if ($branchId !== null) {
            $branchOnly = $overrides->first(fn (KpiTargetOverride $ov) => $ov->branch_id === $branchId && $ov->department_id === null);
            if ($branchOnly) {
                return (float) $branchOnly->override_target;
            }
        }

        if ($departmentId !== null) {
            $deptOnly = $overrides->first(fn (KpiTargetOverride $ov) => $ov->branch_id === null && $ov->department_id === $departmentId);
            if ($deptOnly) {
                return (float) $deptOnly->override_target;
            }
        }

        return (float) $item->default_target;
    }

    /**
     * Initiate an appraisal for an employee in a review cycle, snapshotting KPIs from active position template
     * with resolved branch/department target overrides.
     */
    public function initiateAppraisal(
        ReviewCycle $cycle,
        EmploymentPeriod $period,
        ?int $reviewerUserId,
        User $actor,
        ?int $templateId = null
    ): Appraisal {
        if ($cycle->company_id !== $period->company_id) {
            throw new DomainException('Karyawan tidak berada di perusahaan yang sama dengan siklus penilaian ini.');
        }

        if (Appraisal::query()
            ->where('review_cycle_id', $cycle->id)
            ->where('employment_period_id', $period->id)
            ->exists()) {
            throw new DomainException('Penilaian untuk karyawan ini pada siklus review tersebut sudah dibuat.');
        }

        $period->loadMissing('activeAssignment');
        $assignment = $period->activeAssignment;

        $template = null;
        if ($templateId !== null) {
            $template = KpiTemplate::query()
                ->with('items')
                ->where('id', $templateId)
                ->where('company_id', $cycle->company_id)
                ->where('status', 'active')
                ->first();

            if (! $template) {
                throw new DomainException('Template KPI yang dipilih belum aktif atau tidak ditemukan.');
            }
        } elseif ($assignment && $assignment->position_id) {
            $asOf = $cycle->period_start_date->format('Y-m-d');
            $template = KpiTemplate::query()
                ->with('items')
                ->where('company_id', $cycle->company_id)
                ->where('position_id', $assignment->position_id)
                ->where('status', 'active')
                ->where('effective_from', '<=', $asOf)
                ->where(function ($q) use ($asOf): void {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $asOf);
                })
                ->orderByDesc('effective_from')
                ->first();

            if (! $template) {
                $template = KpiTemplate::query()
                    ->with('items')
                    ->where('company_id', $cycle->company_id)
                    ->where('position_id', $assignment->position_id)
                    ->where('status', 'active')
                    ->orderByDesc('effective_from')
                    ->first();
            }
        }

        if (! $template || $template->items->isEmpty()) {
            throw new DomainException('Belum ada Template KPI aktif (bobot 100%) untuk jabatan karyawan ini. Pilih template aktif secara manual atau aktifkan template jabatan terlebih dahulu.');
        }

        return DB::transaction(function () use ($cycle, $period, $assignment, $template, $reviewerUserId, $actor): Appraisal {
            $appraisal = Appraisal::query()->create([
                'review_cycle_id' => $cycle->id,
                'employment_period_id' => $period->id,
                'reviewer_user_id' => $reviewerUserId ?? $actor->id,
                'status' => 'in_progress',
            ]);

            $asOf = $cycle->period_start_date->format('Y-m-d');
            foreach ($template->items as $item) {
                $resolvedTarget = $this->resolveEffectiveTarget(
                    $item,
                    $assignment?->branch_id,
                    $assignment?->department_id,
                    $asOf
                );

                Kpi::query()->create([
                    'appraisal_id' => $appraisal->id,
                    'kpi_definition_id' => $item->kpi_definition_id,
                    'kpi_template_item_id' => $item->id,
                    'target_value_snapshot' => $resolvedTarget,
                    'weight_pct_snapshot' => $item->weight_pct,
                ]);
            }

            $this->securityLogger->logAudit(
                $actor->id,
                'create',
                'appraisals',
                $appraisal->id,
                null,
                $appraisal->toArray(),
                $cycle->company_id
            );

            return $appraisal->fresh(['reviewCycle', 'employmentPeriod.employee', 'kpis.definition']);
        });
    }

    /**
     * Calculate achievement percentage honoring KPI polarity.
     */
    public function calculateAchievementPct(string $polarity, float $target, float $actual): float
    {
        $pct = match ($polarity) {
            'lower_better' => $target == 0.0
                ? ($actual <= 0.0 ? 100.0 : max(0.0, 100.0 - ($actual * 25.0)))
                : ($actual <= 0.0 ? 120.0 : min(120.0, max(0.0, ($target / $actual) * 100.0))),
            'exact_target' => $target == 0.0
                ? ($actual == 0.0 ? 100.0 : 0.0)
                : max(0.0, (1.0 - (abs($actual - $target) / abs($target))) * 100.0),
            default => $target <= 0.0
                ? ($actual >= $target ? 100.0 : 0.0)
                : min(120.0, max(0.0, ($actual / $target) * 100.0)),
        };

        return round($pct, 2);
    }

    /**
     * Record a KPI progress entry (with optional private evidence attachment) and recalculate scores.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordProgress(
        Kpi $kpi,
        array $data,
        User $actor,
        ?UploadedFile $evidenceFile = null
    ): KpiProgress {
        $kpi->loadMissing(['appraisal.reviewCycle', 'definition']);
        if ($kpi->appraisal->status === 'finalized') {
            throw new DomainException('Penilaian yang sudah difinalisasi tidak dapat diubah progres KPI-nya.');
        }

        return DB::transaction(function () use ($kpi, $data, $actor, $evidenceFile): KpiProgress {
            $evidenceFileId = null;
            if ($evidenceFile !== null) {
                $stored = $this->privateFiles->store(
                    $evidenceFile,
                    'kpi_evidence',
                    $kpi->appraisal->reviewCycle->company_id,
                    $actor->id,
                    84
                );
                $evidenceFileId = $stored->id;
            }

            $progressVal = (float) $data['progress_value'];
            $entry = KpiProgress::query()->create([
                'kpi_id' => $kpi->id,
                'recorded_at' => $data['recorded_at'] ?? now()->toDateString(),
                'progress_value' => $progressVal,
                'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
                'evidence_file_id' => $evidenceFileId,
                'recorded_by' => $actor->id,
            ]);

            $this->applyActualValueAndRecalculate($kpi, $progressVal);

            $this->securityLogger->logAudit(
                $actor->id,
                'create',
                'kpi_progress',
                $entry->id,
                null,
                $entry->toArray(),
                $kpi->appraisal->reviewCycle->company_id
            );

            return $entry->fresh(['evidenceFile']);
        });
    }

    /**
     * Directly update actual_value on a KPI row and recalculate parent appraisal score & rating grade.
     */
    public function scoreKpi(Kpi $kpi, float $actualValue, User $actor): Kpi
    {
        $kpi->loadMissing(['appraisal.reviewCycle', 'definition']);
        if ($kpi->appraisal->status === 'finalized') {
            throw new DomainException('Penilaian yang sudah difinalisasi tidak dapat diubah nilainya.');
        }

        return DB::transaction(function () use ($kpi, $actualValue, $actor): Kpi {
            $old = $kpi->toArray();
            $this->applyActualValueAndRecalculate($kpi, $actualValue);

            $this->securityLogger->logAudit(
                $actor->id,
                'score',
                'kpis',
                $kpi->id,
                $old,
                $kpi->fresh()->toArray(),
                $kpi->appraisal->reviewCycle->company_id
            );

            return $kpi->fresh();
        });
    }

    /**
     * Submit or finalize an appraisal, recording manager feedback & probation outcome.
     * On probation 'pass', promotes employment_periods status from PROBATION -> ACTIVE.
     *
     * @param  array<string, mixed>  $data
     */
    public function finalizeAppraisal(Appraisal $appraisal, array $data, User $actor): Appraisal
    {
        $appraisal->loadMissing(['reviewCycle', 'employmentPeriod', 'kpis.definition']);

        if ($appraisal->status === 'finalized') {
            throw new DomainException('Penilaian kinerja ini sudah berstatus finalized.');
        }

        $targetStatus = (string) ($data['status'] ?? 'finalized');
        if (! in_array($targetStatus, ['submitted', 'finalized'], true)) {
            throw new DomainException('Status tujuan harus submitted atau finalized.');
        }

        $isProbation = $appraisal->reviewCycle->cycle_type === 'probation';
        $probationOutcome = ! empty($data['probation_outcome']) ? (string) $data['probation_outcome'] : $appraisal->probation_outcome;

        if ($targetStatus === 'finalized' && $isProbation && empty($probationOutcome)) {
            throw new DomainException('Penilaian siklus Probation wajib menetapkan hasil evaluasi (Pass / Extend / Fail).');
        }

        return DB::transaction(function () use ($appraisal, $data, $targetStatus, $isProbation, $probationOutcome, $actor): Appraisal {
            $old = $appraisal->toArray();

            // Recompute final score & grade from current KPIs
            $this->recalculateAppraisalHeader($appraisal);
            $appraisal->refresh();

            $appraisal->update([
                'status' => $targetStatus,
                'probation_outcome' => $isProbation ? $probationOutcome : null,
                'manager_feedback' => isset($data['manager_feedback']) && trim((string) $data['manager_feedback']) !== ''
                    ? trim((string) $data['manager_feedback'])
                    : $appraisal->manager_feedback,
                'finalized_at' => $targetStatus === 'finalized' ? now() : null,
            ]);

            // Probation outcome lifecycle hooks on finalize
            if ($targetStatus === 'finalized' && $isProbation) {
                $period = $appraisal->employmentPeriod;
                if ($probationOutcome === 'pass') {
                    $activeStatusId = LookupValue::query()
                        ->where('category', 'employment_status')
                        ->where('code', 'ACTIVE')
                        ->value('id');

                    if ($activeStatusId) {
                        $period->update(['employment_status_id' => $activeStatusId]);
                    }
                } elseif ($probationOutcome === 'extend' && ! empty($data['new_probation_end_date'])) {
                    $period->update(['probation_end_date' => $data['new_probation_end_date']]);
                }
            }

            $this->securityLogger->logAudit(
                $actor->id,
                $targetStatus === 'finalized' ? 'finalize' : 'submit',
                'appraisals',
                $appraisal->id,
                $old,
                $appraisal->fresh()->toArray(),
                $appraisal->reviewCycle->company_id
            );

            return $appraisal->fresh(['reviewCycle', 'employmentPeriod.employee', 'ratingScale', 'kpis']);
        });
    }

    /**
     * Allow employee to submit feedback and acknowledge their appraisal.
     */
    public function acknowledgeAppraisal(Appraisal $appraisal, ?string $employeeFeedback, User $actor): Appraisal
    {
        $appraisal->loadMissing(['reviewCycle', 'employmentPeriod']);

        if ($actor->employee_id !== $appraisal->employmentPeriod->employee_id && ! $actor->hasPermission('kpi.manage')) {
            throw new DomainException('Anda hanya dapat menyetujui (acknowledge) hasil penilaian milik Anda sendiri.');
        }

        $old = $appraisal->toArray();
        $appraisal->update([
            'employee_feedback' => $employeeFeedback !== null && trim($employeeFeedback) !== ''
                ? trim($employeeFeedback)
                : $appraisal->employee_feedback,
            'acknowledged_at' => $appraisal->acknowledged_at ?? now(),
        ]);

        $this->securityLogger->logAudit(
            $actor->id,
            'acknowledge',
            'appraisals',
            $appraisal->id,
            $old,
            $appraisal->fresh()->toArray(),
            $appraisal->reviewCycle->company_id
        );

        return $appraisal->fresh();
    }

    private function applyActualValueAndRecalculate(Kpi $kpi, float $actualValue): void
    {
        $kpi->loadMissing(['definition', 'appraisal.reviewCycle']);
        $achievement = $this->calculateAchievementPct(
            $kpi->definition->polarity,
            (float) $kpi->target_value_snapshot,
            $actualValue
        );
        $weighted = round(($achievement * (float) $kpi->weight_pct_snapshot) / 100.0, 2);

        $kpi->update([
            'actual_value' => $actualValue,
            'achievement_pct' => $achievement,
            'weighted_score' => $weighted,
        ]);

        $this->recalculateAppraisalHeader($kpi->appraisal);
    }

    private function recalculateAppraisalHeader(Appraisal $appraisal): void
    {
        $appraisal->loadMissing('reviewCycle');
        $scoredKpis = Kpi::query()
            ->where('appraisal_id', $appraisal->id)
            ->whereNotNull('weighted_score')
            ->get();

        if ($scoredKpis->isEmpty()) {
            return;
        }

        $finalScore = min(100.00, round((float) $scoredKpis->sum('weighted_score'), 2));
        $ratingScale = RatingScale::query()
            ->where('company_id', $appraisal->reviewCycle->company_id)
            ->where('is_active', true)
            ->where('min_score', '<=', $finalScore)
            ->where('max_score', '>=', $finalScore)
            ->orderByDesc('min_score')
            ->first();

        $appraisal->update([
            'final_score' => $finalScore,
            'rating_scale_id' => $ratingScale?->id,
        ]);
    }
}
