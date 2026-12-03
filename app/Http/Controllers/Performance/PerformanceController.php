<?php

namespace App\Http\Controllers\Performance;

use App\Http\Controllers\Controller;
use App\Models\Appraisal;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\EmploymentPeriod;
use App\Models\Kpi;
use App\Models\KpiDefinition;
use App\Models\KpiProgress;
use App\Models\KpiTargetOverride;
use App\Models\KpiTemplate;
use App\Models\KpiTemplateItem;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\RatingScale;
use App\Models\ReviewCycle;
use App\Services\Performance\PerformanceService;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modul 11 Performance & Probation Appraisal Controller (9 tables + trg_kpi_templates_weight_check_bu).
 */
class PerformanceController extends Controller
{
    public function __construct(
        private readonly PerformanceService $performanceService,
        private readonly PrivateFileService $privateFiles,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->hasPermission('kpi.manage');
        $canReview = $user->hasPermission('appraisal.review');

        $tab = $request->query('tab', 'appraisals');
        if (! in_array($tab, ['appraisals', 'templates', 'setup'], true)) {
            $tab = 'appraisals';
        }

        $companies = Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']);
        $departments = Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']);
        $positions = Position::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']);
        $units = LookupValue::query()->where('category', 'unit')->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'label_id']);

        $reviewCycles = ReviewCycle::query()
            ->with('company:id,code')
            ->withCount('appraisals')
            ->orderByDesc('period_start_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ReviewCycle $rc) => [
                'id' => $rc->id,
                'company_id' => $rc->company_id,
                'company_code' => $rc->company?->code,
                'code' => $rc->code,
                'name' => $rc->name,
                'cycle_type' => $rc->cycle_type,
                'period_start_date' => $rc->period_start_date?->format('Y-m-d'),
                'period_end_date' => $rc->period_end_date?->format('Y-m-d'),
                'status' => $rc->status,
                'appraisals_count' => (int) $rc->appraisals_count,
            ]);

        $ratingScales = RatingScale::query()
            ->with('company:id,code')
            ->orderByDesc('min_score')
            ->get()
            ->map(fn (RatingScale $rs) => [
                'id' => $rs->id,
                'company_id' => $rs->company_id,
                'company_code' => $rs->company?->code,
                'grade_code' => $rs->grade_code,
                'label_id' => $rs->label_id,
                'label_en' => $rs->label_en,
                'min_score' => $rs->min_score,
                'max_score' => $rs->max_score,
                'is_active' => $rs->is_active,
            ]);

        $kpiDefinitions = KpiDefinition::query()
            ->with(['company:id,code', 'unit:id,code,label_id'])
            ->orderBy('code')
            ->get()
            ->map(fn (KpiDefinition $d) => [
                'id' => $d->id,
                'company_id' => $d->company_id,
                'company_code' => $d->company?->code,
                'code' => $d->code,
                'name' => $d->name,
                'description' => $d->description,
                'unit_id' => $d->unit_id,
                'unit_label' => $d->unit?->label_id,
                'polarity' => $d->polarity,
                'is_active' => $d->is_active,
            ]);

        $kpiTemplates = KpiTemplate::query()
            ->with([
                'company:id,code',
                'position:id,code,name',
                'items.definition:id,code,name,polarity',
                'items.overrides.branch:id,code,name',
                'items.overrides.department:id,code,name',
            ])
            ->orderByDesc('id')
            ->get()
            ->map(fn (KpiTemplate $t) => [
                'id' => $t->id,
                'company_id' => $t->company_id,
                'company_code' => $t->company?->code,
                'position_id' => $t->position_id,
                'position_name' => $t->position?->name,
                'position_code' => $t->position?->code,
                'name' => $t->name,
                'status' => $t->status,
                'effective_from' => $t->effective_from?->format('Y-m-d'),
                'effective_to' => $t->effective_to?->format('Y-m-d'),
                'total_weight' => round((float) $t->items->sum('weight_pct'), 2),
                'items' => $t->items->map(fn (KpiTemplateItem $i) => [
                    'id' => $i->id,
                    'kpi_definition_id' => $i->kpi_definition_id,
                    'kpi_code' => $i->definition?->code,
                    'kpi_name' => $i->definition?->name,
                    'polarity' => $i->definition?->polarity,
                    'default_target' => $i->default_target,
                    'weight_pct' => $i->weight_pct,
                    'overrides' => $i->overrides->map(fn (KpiTargetOverride $ov) => [
                        'id' => $ov->id,
                        'branch_name' => $ov->branch?->name,
                        'department_name' => $ov->department?->name,
                        'override_target' => $ov->override_target,
                        'effective_from' => $ov->effective_from?->format('Y-m-d'),
                        'effective_to' => $ov->effective_to?->format('Y-m-d'),
                    ])->values(),
                ])->values(),
            ]);

        $employmentPeriods = ($canManage || $canReview)
            ? EmploymentPeriod::query()
                ->with(['employee:id,full_name', 'company:id,code', 'activeAssignment.position:id,name', 'employmentStatus:id,code,label_id'])
                ->whereNull('termination_date')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (EmploymentPeriod $p) => [
                    'id' => $p->id,
                    'company_id' => $p->company_id,
                    'employee_number' => $p->employee_number,
                    'employee_name' => $p->employee?->full_name ?? '-',
                    'position_name' => $p->activeAssignment?->position?->name,
                    'employment_status_code' => $p->employmentStatus?->code,
                ])
            : collect();

        $appraisalsQuery = Appraisal::query()
            ->with([
                'reviewCycle:id,company_id,code,name,cycle_type,status',
                'employmentPeriod.employee:id,full_name',
                'employmentPeriod.employmentStatus:id,code,label_id',
                'reviewer:id,email',
                'ratingScale:id,grade_code,label_id',
                'kpis.definition.unit:id,code,label_id',
                'kpis.progressEntries.evidenceFile:id,public_id,original_name',
                'kpis.progressEntries.recordedBy:id,email',
            ])
            ->orderByDesc('id');

        if (! $canManage && ! $canReview) {
            if ($user->employee_id) {
                $appraisalsQuery->whereHas('employmentPeriod', fn ($q) => $q->where('employee_id', $user->employee_id));
            } else {
                $appraisalsQuery->whereRaw('1 = 0');
            }
        }

        $appraisals = $appraisalsQuery->limit(80)->get()->map(fn (Appraisal $a) => [
            'id' => $a->id,
            'review_cycle_id' => $a->review_cycle_id,
            'cycle_code' => $a->reviewCycle?->code,
            'cycle_name' => $a->reviewCycle?->name,
            'cycle_type' => $a->reviewCycle?->cycle_type,
            'employment_period_id' => $a->employment_period_id,
            'employee_id' => $a->employmentPeriod?->employee_id,
            'employee_name' => $a->employmentPeriod?->employee?->full_name,
            'employee_number' => $a->employmentPeriod?->employee_number,
            'employment_status_label' => $a->employmentPeriod?->employmentStatus?->label_id,
            'reviewer_email' => $a->reviewer?->email,
            'status' => $a->status,
            'final_score' => $a->final_score,
            'rating_grade' => $a->ratingScale?->grade_code,
            'rating_label' => $a->ratingScale?->label_id,
            'probation_outcome' => $a->probation_outcome,
            'employee_feedback' => $a->employee_feedback,
            'manager_feedback' => $a->manager_feedback,
            'acknowledged_at' => $a->acknowledged_at?->format('Y-m-d H:i'),
            'finalized_at' => $a->finalized_at?->format('Y-m-d H:i'),
            'is_mine' => $user->employee_id !== null && $user->employee_id === $a->employmentPeriod?->employee_id,
            'kpis' => $a->kpis->map(fn (Kpi $k) => [
                'id' => $k->id,
                'kpi_code' => $k->definition?->code,
                'kpi_name' => $k->definition?->name,
                'polarity' => $k->definition?->polarity,
                'unit_label' => $k->definition?->unit?->label_id,
                'target_value_snapshot' => $k->target_value_snapshot,
                'weight_pct_snapshot' => $k->weight_pct_snapshot,
                'actual_value' => $k->actual_value,
                'achievement_pct' => $k->achievement_pct,
                'weighted_score' => $k->weighted_score,
                'progress_entries' => $k->progressEntries->take(5)->map(fn (KpiProgress $pr) => [
                    'id' => $pr->id,
                    'recorded_at' => $pr->recorded_at?->format('Y-m-d'),
                    'progress_value' => $pr->progress_value,
                    'notes' => $pr->notes,
                    'recorded_by_email' => $pr->recordedBy?->email,
                    'evidence_file' => $pr->evidenceFile ? [
                        'id' => $pr->evidenceFile->id,
                        'public_id' => $pr->evidenceFile->public_id,
                        'original_name' => $pr->evidenceFile->original_name,
                    ] : null,
                ])->values(),
            ])->values(),
        ]);

        return Inertia::render('Performance/Index', [
            'activeTab' => $tab,
            'companies' => $companies,
            'branches' => $branches,
            'departments' => $departments,
            'positions' => $positions,
            'units' => $units,
            'reviewCycles' => $reviewCycles,
            'ratingScales' => $ratingScales,
            'kpiDefinitions' => $kpiDefinitions,
            'kpiTemplates' => $kpiTemplates,
            'employmentPeriods' => $employmentPeriods,
            'appraisals' => $appraisals,
            'abilities' => [
                'canManage' => $canManage,
                'canReview' => $canReview,
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // A. REVIEW CYCLES, RATING SCALES & KPI DEFINITIONS
    // -------------------------------------------------------------------------

    public function storeReviewCycle(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'cycle_type' => ['required', Rule::in(['annual', 'mid_year', 'quarterly', 'probation'])],
            'period_start_date' => ['required', 'date'],
            'period_end_date' => ['required', 'date', 'after_or_equal:period_start_date'],
            'status' => ['required', Rule::in(['draft', 'active', 'review', 'closed'])],
        ]);

        $code = strtoupper(trim($validated['code']));
        if (ReviewCycle::query()->where('company_id', $validated['company_id'])->where('code', $code)->exists()) {
            return back()->withErrors(['code' => "Kode siklus review {$code} sudah ada."]);
        }

        $cycle = ReviewCycle::query()->create([
            'company_id' => (int) $validated['company_id'],
            'code' => $code,
            'name' => trim($validated['name']),
            'cycle_type' => $validated['cycle_type'],
            'period_start_date' => $validated['period_start_date'],
            'period_end_date' => $validated['period_end_date'],
            'status' => $validated['status'],
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'review_cycles', $cycle->id, null, $cycle->toArray(), $cycle->company_id, $request);

        return back()->with('success', "Siklus review {$cycle->code} berhasil ditambahkan.");
    }

    public function updateReviewCycleStatus(Request $request, ReviewCycle $reviewCycle): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['draft', 'active', 'review', 'closed'])],
        ]);

        $old = $reviewCycle->toArray();
        $reviewCycle->update(['status' => $validated['status']]);

        $this->securityLogger->logAudit($request->user()->id, 'update', 'review_cycles', $reviewCycle->id, $old, $reviewCycle->fresh()->toArray(), $reviewCycle->company_id, $request);

        return back()->with('success', "Status siklus {$reviewCycle->code} diperbarui menjadi {$validated['status']}.");
    }

    public function storeRatingScale(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'grade_code' => ['required', 'string', 'max:20'],
            'label_id' => ['required', 'string', 'max:100'],
            'label_en' => ['required', 'string', 'max:100'],
            'min_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'max_score' => ['required', 'numeric', 'gte:min_score', 'max:100'],
        ]);

        $grade = strtoupper(trim($validated['grade_code']));
        if (RatingScale::query()->where('company_id', $validated['company_id'])->where('grade_code', $grade)->exists()) {
            return back()->withErrors(['grade_code' => "Grade {$grade} sudah ada pada perusahaan ini."]);
        }

        $scale = RatingScale::query()->create([
            'company_id' => (int) $validated['company_id'],
            'grade_code' => $grade,
            'label_id' => trim($validated['label_id']),
            'label_en' => trim($validated['label_en']),
            'min_score' => (float) $validated['min_score'],
            'max_score' => (float) $validated['max_score'],
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'rating_scales', $scale->id, null, $scale->toArray(), $scale->company_id, $request);

        return back()->with('success', "Skala rating {$scale->grade_code} ({$scale->label_id}) berhasil ditambahkan.");
    }

    public function storeKpiDefinition(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'unit_id' => ['required', 'integer', 'exists:lookup_values,id'],
            'polarity' => ['required', Rule::in(['higher_better', 'lower_better', 'exact_target'])],
        ]);

        $code = strtoupper(trim($validated['code']));
        if (KpiDefinition::query()->where('company_id', $validated['company_id'])->where('code', $code)->exists()) {
            return back()->withErrors(['code' => "Kode KPI {$code} sudah terdaftar."]);
        }

        $def = KpiDefinition::query()->create([
            'company_id' => (int) $validated['company_id'],
            'code' => $code,
            'name' => trim($validated['name']),
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'unit_id' => (int) $validated['unit_id'],
            'polarity' => $validated['polarity'],
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'kpi_definitions', $def->id, null, $def->toArray(), $def->company_id, $request);

        return back()->with('success', "Definisi KPI {$def->code} berhasil ditambahkan ke katalog.");
    }

    // -------------------------------------------------------------------------
    // B. KPI TEMPLATES, ITEMS (100% WEIGHT TRIGGER) & TARGET OVERRIDES
    // -------------------------------------------------------------------------

    public function storeKpiTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'position_id' => ['required', 'integer', 'exists:positions,id'],
            'name' => ['required', 'string', 'max:150'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        if (KpiTemplate::query()
            ->where('position_id', $validated['position_id'])
            ->where('effective_from', $validated['effective_from'])
            ->exists()) {
            return back()->withErrors(['effective_from' => 'Sudah ada template KPI untuk jabatan ini pada tanggal efektif yang sama.']);
        }

        $tpl = KpiTemplate::query()->create([
            'company_id' => (int) $validated['company_id'],
            'position_id' => (int) $validated['position_id'],
            'name' => trim($validated['name']),
            'status' => 'draft',
            'effective_from' => $validated['effective_from'],
            'effective_to' => ! empty($validated['effective_to']) ? $validated['effective_to'] : null,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'kpi_templates', $tpl->id, null, $tpl->toArray(), $tpl->company_id, $request);

        return back()->with('success', "Template KPI '{$tpl->name}' dibuat dalam status draft. Tambahkan item hingga total bobot 100.00% lalu aktifkan.");
    }

    public function storeKpiTemplateItem(Request $request, KpiTemplate $kpiTemplate): RedirectResponse
    {
        if ($kpiTemplate->status !== 'draft') {
            return back()->with('error', 'Item hanya dapat ditambahkan saat template masih berstatus draft.');
        }

        $validated = $request->validate([
            'kpi_definition_id' => ['required', 'integer', 'exists:kpi_definitions,id'],
            'default_target' => ['required', 'numeric'],
            'weight_pct' => ['required', 'numeric', 'gt:0', 'lte:100'],
        ]);

        if (KpiTemplateItem::query()
            ->where('kpi_template_id', $kpiTemplate->id)
            ->where('kpi_definition_id', $validated['kpi_definition_id'])
            ->exists()) {
            return back()->with('error', 'KPI tersebut sudah ada di dalam template ini.');
        }

        $item = KpiTemplateItem::query()->create([
            'kpi_template_id' => $kpiTemplate->id,
            'kpi_definition_id' => (int) $validated['kpi_definition_id'],
            'default_target' => (float) $validated['default_target'],
            'weight_pct' => round((float) $validated['weight_pct'], 2),
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'kpi_template_items', $item->id, null, $item->toArray(), $kpiTemplate->company_id, $request);

        return back()->with('success', 'Item KPI berhasil ditambahkan ke template.');
    }

    public function destroyKpiTemplateItem(Request $request, KpiTemplateItem $kpiTemplateItem): RedirectResponse
    {
        $kpiTemplateItem->loadMissing('template');
        if ($kpiTemplateItem->template->status !== 'draft') {
            return back()->with('error', 'Item template yang sudah aktif/arsip tidak dapat dihapus.');
        }

        $old = $kpiTemplateItem->toArray();
        $companyId = $kpiTemplateItem->template->company_id;
        $kpiTemplateItem->delete();

        $this->securityLogger->logAudit($request->user()->id, 'delete', 'kpi_template_items', $old['id'], $old, null, $companyId, $request);

        return back()->with('success', 'Item KPI dihapus dari template draft.');
    }

    public function activateKpiTemplate(Request $request, KpiTemplate $kpiTemplate): RedirectResponse
    {
        try {
            $this->performanceService->activateTemplate($kpiTemplate, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Template KPI '{$kpiTemplate->name}' berhasil diaktifkan (total bobot tervalidasi 100.00% oleh DB trigger).");
    }

    public function storeTargetOverride(Request $request, KpiTemplateItem $kpiTemplateItem): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'override_target' => ['required', 'numeric'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        if (empty($validated['branch_id']) && empty($validated['department_id'])) {
            return back()->with('error', 'Target override wajib memilih minimal satu cakupan: Cabang atau Departemen.');
        }

        $kpiTemplateItem->loadMissing('template');

        $override = KpiTargetOverride::query()->create([
            'kpi_template_item_id' => $kpiTemplateItem->id,
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => ! empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'override_target' => (float) $validated['override_target'],
            'effective_from' => $validated['effective_from'],
            'effective_to' => ! empty($validated['effective_to']) ? $validated['effective_to'] : null,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'kpi_target_overrides', $override->id, null, $override->toArray(), $kpiTemplateItem->template->company_id, $request);

        return back()->with('success', 'Target override spesifik cabang/departemen berhasil disimpan.');
    }

    // -------------------------------------------------------------------------
    // C. APPRAISALS, KPI SCORING, PROGRESS EVIDENCE & PROBATION OUTCOME
    // -------------------------------------------------------------------------

    public function storeAppraisal(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'review_cycle_id' => ['required', 'integer', 'exists:review_cycles,id'],
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'kpi_template_id' => ['nullable', 'integer', 'exists:kpi_templates,id'],
        ]);

        $cycle = ReviewCycle::query()->findOrFail($validated['review_cycle_id']);
        $period = EmploymentPeriod::query()->findOrFail($validated['employment_period_id']);

        try {
            $appraisal = $this->performanceService->initiateAppraisal(
                $cycle,
                $period,
                $request->user()->id,
                $request->user(),
                ! empty($validated['kpi_template_id']) ? (int) $validated['kpi_template_id'] : null
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Penilaian #{$appraisal->id} berhasil dibuat dengan snapshot {$appraisal->kpis->count()} item KPI.");
    }

    public function recordProgress(Request $request, Kpi $kpi): RedirectResponse
    {
        $kpi->loadMissing(['appraisal.employmentPeriod']);
        $user = $request->user();
        $isOwner = $user->employee_id !== null && $user->employee_id === $kpi->appraisal->employmentPeriod->employee_id;

        if (! $isOwner && ! $user->hasPermission('appraisal.review') && ! $user->hasPermission('kpi.manage')) {
            abort(403, 'Anda tidak memiliki izin untuk mencatat progres KPI ini.');
        }

        $validated = $request->validate([
            'recorded_at' => ['required', 'date'],
            'progress_value' => ['required', 'numeric'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'evidence_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,xlsx,csv', 'max:5120'],
        ]);

        try {
            $this->performanceService->recordProgress($kpi, $validated, $user, $request->file('evidence_file'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Progres KPI dan skor pencapaian berhasil diperbarui.');
    }

    public function scoreKpi(Request $request, Kpi $kpi): RedirectResponse
    {
        $validated = $request->validate([
            'actual_value' => ['required', 'numeric'],
        ]);

        try {
            $this->performanceService->scoreKpi($kpi, (float) $validated['actual_value'], $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Nilai aktual KPI berhasil dihitung ulang.');
    }

    public function finalizeAppraisal(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['submitted', 'finalized'])],
            'probation_outcome' => ['nullable', Rule::in(['pass', 'extend', 'fail'])],
            'new_probation_end_date' => ['nullable', 'date'],
            'manager_feedback' => ['nullable', 'string', 'max:3000'],
        ]);

        try {
            $updated = $this->performanceService->finalizeAppraisal($appraisal, $validated, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = "Penilaian #{$updated->id} diperbarui ke status {$updated->status}.";
        if ($updated->status === 'finalized' && $updated->probation_outcome === 'pass') {
            $msg .= ' Karyawan dinyatakan lulus Probation (status kerja diperbarui menjadi Aktif).';
        }

        return back()->with('success', $msg);
    }

    public function acknowledgeAppraisal(Request $request, Appraisal $appraisal): RedirectResponse
    {
        $validated = $request->validate([
            'employee_feedback' => ['nullable', 'string', 'max:3000'],
        ]);

        try {
            $this->performanceService->acknowledgeAppraisal(
                $appraisal,
                $validated['employee_feedback'] ?? null,
                $request->user()
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Umpan balik & persetujuan (acknowledge) penilaian Anda berhasil dicatat.');
    }

    public function downloadEvidence(Request $request, KpiProgress $kpiProgress): StreamedResponse
    {
        $kpiProgress->loadMissing(['evidenceFile', 'kpi.appraisal.employmentPeriod', 'kpi.appraisal.reviewCycle']);
        if (! $kpiProgress->evidenceFile) {
            abort(404, 'Berkas bukti tidak tersedia.');
        }

        $user = $request->user();
        $isOwner = $user->employee_id !== null && $user->employee_id === $kpiProgress->kpi->appraisal->employmentPeriod->employee_id;
        if (! $isOwner && ! $user->hasPermission('appraisal.review') && ! $user->hasPermission('kpi.manage')) {
            abort(403, 'Anda tidak memiliki izin mengunduh berkas bukti KPI ini.');
        }

        $this->securityLogger->logAccess(
            userId: $user->id,
            resourceType: 'kpi_evidence',
            resourceId: $kpiProgress->evidenceFile->id,
            action: 'download_file',
            companyId: $kpiProgress->kpi->appraisal->reviewCycle->company_id,
            request: $request,
        );

        return $this->privateFiles->download($kpiProgress->evidenceFile, $request->boolean('inline'));
    }
}
