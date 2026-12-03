<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyAsset;
use App\Models\EmployeeChecklist;
use App\Models\EmploymentPeriod;
use App\Models\FinalSettlement;
use App\Models\LifecycleChecklistTemplate;
use App\Models\Role;
use App\Models\Termination;
use App\Models\TerminationType;
use App\Models\Training;
use App\Models\TrainingBond;
use App\Models\TrainingEnrollment;
use App\Services\Operations\OffboardingService;
use App\Services\Operations\TrainingService;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Modul 10 Operations Hub:
 * - Company Assets & BAST Assignments (single active borrower DB guarantee)
 * - Lifecycle Checklists (Onboarding, Transfer, Offboarding templates & employee tasks)
 * - Offboarding, Clearance & PP 35/2021 Final Settlement
 * - Trainings, Enrollments, Auto-Certification & Pro-Rata Training Bonds
 */
class OperationsController extends Controller
{
    public function __construct(
        private readonly OffboardingService $offboardingService,
        private readonly TrainingService $trainingService,
        private readonly PrivateFileService $privateFiles,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = $request->query('tab', 'assets');
        if (! in_array($tab, ['assets', 'checklists', 'offboarding', 'training'], true)) {
            $tab = 'assets';
        }

        $companies = Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']);
        $assetCategories = AssetCategory::query()->where('is_active', true)->orderBy('label_id')->get();
        $terminationTypes = TerminationType::query()->where('is_active', true)->orderBy('id')->get();
        $roles = Role::query()->orderBy('name')->get(['id', 'code', 'name']);

        $employmentPeriods = EmploymentPeriod::query()
            ->with(['employee:id,public_id,full_name', 'company:id,code,name'])
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (EmploymentPeriod $p) => [
                'id' => $p->id,
                'public_id' => $p->public_id,
                'company_id' => $p->company_id,
                'employee_number' => $p->employee_number,
                'employee_name' => $p->employee?->full_name ?? '-',
                'company_code' => $p->company?->code ?? '-',
                'hire_date' => $p->hire_date?->format('Y-m-d'),
                'termination_date' => $p->termination_date?->format('Y-m-d'),
            ]);

        $assets = CompanyAsset::query()
            ->with([
                'company:id,code,name',
                'branch:id,code,name',
                'category:id,code,label_id,requires_serial_number',
                'activeAssignment.employmentPeriod.employee:id,full_name',
                'activeAssignment.handoverFile:id,public_id,original_name',
            ])
            ->orderByDesc('id')
            ->limit(150)
            ->get()
            ->map(fn (CompanyAsset $a) => [
                'id' => $a->id,
                'company_id' => $a->company_id,
                'company_code' => $a->company?->code,
                'branch_name' => $a->branch?->name,
                'category_id' => $a->asset_category_id,
                'category_label' => $a->category?->label_id,
                'asset_tag' => $a->asset_tag,
                'name' => $a->name,
                'serial_number' => $a->serial_number,
                'purchase_date' => $a->purchase_date?->format('Y-m-d'),
                'purchase_price' => $a->purchase_price,
                'asset_status' => $a->asset_status,
                'notes' => $a->notes,
                'active_assignment' => $a->activeAssignment ? [
                    'id' => $a->activeAssignment->id,
                    'employment_period_id' => $a->activeAssignment->employment_period_id,
                    'employee_name' => $a->activeAssignment->employmentPeriod?->employee?->full_name,
                    'employee_number' => $a->activeAssignment->employmentPeriod?->employee_number,
                    'assigned_at' => $a->activeAssignment->assigned_at?->format('Y-m-d'),
                    'condition_on_assign' => $a->activeAssignment->condition_on_assign,
                    'handover_file' => $a->activeAssignment->handoverFile ? [
                        'public_id' => $a->activeAssignment->handoverFile->public_id,
                        'original_name' => $a->activeAssignment->handoverFile->original_name,
                    ] : null,
                ] : null,
            ]);

        $recentAssignments = AssetAssignment::query()
            ->with([
                'asset:id,asset_tag,name',
                'employmentPeriod.employee:id,full_name',
                'handoverFile:id,public_id,original_name',
                'returnFile:id,public_id,original_name',
            ])
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(fn (AssetAssignment $aa) => [
                'id' => $aa->id,
                'asset_tag' => $aa->asset?->asset_tag,
                'asset_name' => $aa->asset?->name,
                'employee_name' => $aa->employmentPeriod?->employee?->full_name,
                'employee_number' => $aa->employmentPeriod?->employee_number,
                'assigned_at' => $aa->assigned_at?->format('Y-m-d'),
                'returned_at' => $aa->returned_at?->format('Y-m-d'),
                'condition_on_assign' => $aa->condition_on_assign,
                'condition_on_return' => $aa->condition_on_return,
                'handover_file' => $aa->handoverFile ? [
                    'public_id' => $aa->handoverFile->public_id,
                    'original_name' => $aa->handoverFile->original_name,
                ] : null,
                'return_file' => $aa->returnFile ? [
                    'public_id' => $aa->returnFile->public_id,
                    'original_name' => $aa->returnFile->original_name,
                ] : null,
            ]);

        $checklistTemplates = LifecycleChecklistTemplate::query()
            ->with(['company:id,code', 'picRole:id,code,name'])
            ->orderBy('stage')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (LifecycleChecklistTemplate $t) => [
                'id' => $t->id,
                'company_id' => $t->company_id,
                'company_code' => $t->company?->code,
                'stage' => $t->stage,
                'title' => $t->title,
                'description' => $t->description,
                'pic_role_name' => $t->picRole?->name,
                'is_blocking' => $t->is_blocking,
                'sort_order' => $t->sort_order,
                'is_active' => $t->is_active,
            ]);

        $employeeChecklists = EmployeeChecklist::query()
            ->with(['employmentPeriod.employee:id,full_name', 'completedBy:id,email'])
            ->orderByDesc('id')
            ->limit(120)
            ->get()
            ->map(fn (EmployeeChecklist $c) => [
                'id' => $c->id,
                'employment_period_id' => $c->employment_period_id,
                'termination_id' => $c->termination_id,
                'employee_name' => $c->employmentPeriod?->employee?->full_name,
                'employee_number' => $c->employmentPeriod?->employee_number,
                'stage' => $c->stage,
                'title' => $c->title,
                'is_blocking' => $c->is_blocking,
                'status' => $c->status,
                'due_date' => $c->due_date?->format('Y-m-d'),
                'completed_by_email' => $c->completedBy?->email,
                'completed_at' => $c->completed_at?->format('Y-m-d H:i'),
                'notes' => $c->notes,
            ]);

        $terminations = Termination::query()
            ->with([
                'employmentPeriod.employee:id,full_name',
                'terminationType:id,code,label_id,severance_rule_code',
                'decreeFile:id,public_id,original_name',
                'finalSettlement.items',
            ])
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(function (Termination $t): array {
                $eval = $this->offboardingService->evaluateClearance($t);

                return [
                    'id' => $t->id,
                    'employment_period_id' => $t->employment_period_id,
                    'employee_name' => $t->employmentPeriod?->employee?->full_name,
                    'employee_number' => $t->employmentPeriod?->employee_number,
                    'hire_date' => $t->employmentPeriod?->hire_date?->format('Y-m-d'),
                    'termination_type_label' => $t->terminationType?->label_id,
                    'severance_rule_code' => $t->terminationType?->severance_rule_code,
                    'notice_date' => $t->notice_date?->format('Y-m-d'),
                    'effective_termination_date' => $t->effective_termination_date?->format('Y-m-d'),
                    'reason' => $t->reason,
                    'is_eligible_for_rehire' => $t->is_eligible_for_rehire,
                    'clearance_status' => $t->clearance_status,
                    'exit_interview_notes' => $t->exit_interview_notes,
                    'decree_file' => $t->decreeFile ? [
                        'public_id' => $t->decreeFile->public_id,
                        'original_name' => $t->decreeFile->original_name,
                    ] : null,
                    'clearance_eval' => $eval,
                    'final_settlement' => $t->finalSettlement ? [
                        'id' => $t->finalSettlement->id,
                        'tenure_years_snapshot' => $t->finalSettlement->tenure_years_snapshot,
                        'total_entitlements' => $t->finalSettlement->total_entitlements,
                        'total_deductions' => $t->finalSettlement->total_deductions,
                        'pph21_final_severance' => $t->finalSettlement->pph21_final_severance,
                        'net_settlement_amount' => $t->finalSettlement->net_settlement_amount,
                        'status' => $t->finalSettlement->status,
                        'approved_at' => $t->finalSettlement->approved_at?->format('Y-m-d H:i'),
                        'paid_at' => $t->finalSettlement->paid_at?->format('Y-m-d H:i'),
                        'items' => $t->finalSettlement->items->map(fn ($i) => [
                            'id' => $i->id,
                            'item_category' => $i->item_category,
                            'description' => $i->description,
                            'direction' => $i->direction,
                            'amount' => $i->amount,
                        ])->values(),
                    ] : null,
                ];
            });

        $trainings = Training::query()
            ->with(['company:id,code'])
            ->withCount('enrollments')
            ->orderByDesc('start_date')
            ->limit(60)
            ->get()
            ->map(fn (Training $tr) => [
                'id' => $tr->id,
                'company_id' => $tr->company_id,
                'company_code' => $tr->company?->code,
                'code' => $tr->code,
                'title' => $tr->title,
                'provider' => $tr->provider,
                'training_type' => $tr->training_type,
                'start_date' => $tr->start_date?->format('Y-m-d'),
                'end_date' => $tr->end_date?->format('Y-m-d'),
                'cost_per_participant' => $tr->cost_per_participant,
                'has_bond' => $tr->has_bond,
                'enrollments_count' => $tr->enrollments_count,
            ]);

        $enrollments = TrainingEnrollment::query()
            ->with([
                'training:id,code,title,has_bond',
                'employmentPeriod.employee:id,full_name',
                'certification:id,name,credential_number',
                'bond.agreementFile:id,public_id,original_name',
            ])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (TrainingEnrollment $e) => [
                'id' => $e->id,
                'training_code' => $e->training?->code,
                'training_title' => $e->training?->title,
                'employee_name' => $e->employmentPeriod?->employee?->full_name,
                'employee_number' => $e->employmentPeriod?->employee_number,
                'status' => $e->status,
                'score' => $e->score,
                'completed_at' => $e->completed_at?->format('Y-m-d'),
                'certification' => $e->certification ? [
                    'id' => $e->certification->id,
                    'name' => $e->certification->name,
                    'credential_number' => $e->certification->credential_number,
                ] : null,
                'bond' => $e->bond ? [
                    'id' => $e->bond->id,
                    'bond_start_date' => $e->bond->bond_start_date?->format('Y-m-d'),
                    'bond_end_date' => $e->bond->bond_end_date?->format('Y-m-d'),
                    'total_penalty_amount' => $e->bond->total_penalty_amount,
                    'is_prorated' => $e->bond->is_prorated,
                    'status' => $e->bond->status,
                    'agreement_file' => $e->bond->agreementFile ? [
                        'public_id' => $e->bond->agreementFile->public_id,
                        'original_name' => $e->bond->agreementFile->original_name,
                    ] : null,
                ] : null,
            ]);

        return Inertia::render('Operations/Index', [
            'activeTab' => $tab,
            'companies' => $companies,
            'branches' => $branches,
            'assetCategories' => $assetCategories,
            'terminationTypes' => $terminationTypes,
            'roles' => $roles,
            'employmentPeriods' => $employmentPeriods,
            'assets' => $assets,
            'recentAssignments' => $recentAssignments,
            'checklistTemplates' => $checklistTemplates,
            'employeeChecklists' => $employeeChecklists,
            'terminations' => $terminations,
            'trainings' => $trainings,
            'enrollments' => $enrollments,
            'abilities' => [
                'canManageAssets' => $user->hasPermission('asset.manage'),
                'canProcessTermination' => $user->hasPermission('termination.process'),
                'canManageTraining' => $user->hasPermission('training.manage'),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // A. COMPANY ASSETS & BAST ASSIGNMENTS
    // -------------------------------------------------------------------------

    public function storeAsset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'asset_category_id' => ['required', 'integer', 'exists:asset_categories,id'],
            'asset_tag' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $category = AssetCategory::query()->findOrFail($validated['asset_category_id']);
        if ($category->requires_serial_number && empty(trim((string) ($validated['serial_number'] ?? '')))) {
            return back()->withErrors([
                'serial_number' => "Kategori aset {$category->label_id} wajib mencantumkan Nomor Seri (Serial Number).",
            ]);
        }

        $tag = strtoupper(trim($validated['asset_tag']));
        $dup = CompanyAsset::query()
            ->where('company_id', $validated['company_id'])
            ->where('asset_tag', $tag)
            ->exists();
        if ($dup) {
            return back()->withErrors(['asset_tag' => "Asset tag {$tag} sudah terdaftar pada perusahaan ini."]);
        }

        $asset = CompanyAsset::query()->create([
            'company_id' => (int) $validated['company_id'],
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'asset_category_id' => (int) $validated['asset_category_id'],
            'asset_tag' => $tag,
            'name' => trim($validated['name']),
            'serial_number' => ! empty($validated['serial_number']) ? trim($validated['serial_number']) : null,
            'purchase_date' => ! empty($validated['purchase_date']) ? $validated['purchase_date'] : null,
            'purchase_price' => isset($validated['purchase_price']) && $validated['purchase_price'] !== '' ? (float) $validated['purchase_price'] : null,
            'asset_status' => 'available',
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'company_assets', $asset->id, null, $asset->toArray(), $asset->company_id, $request);

        return back()->with('success', "Aset {$asset->asset_tag} ({$asset->name}) berhasil didaftarkan.");
    }

    public function assignAsset(Request $request, CompanyAsset $companyAsset): RedirectResponse
    {
        if ($companyAsset->asset_status !== 'available' || $companyAsset->activeAssignment()->exists()) {
            return back()->with('error', "Aset {$companyAsset->asset_tag} sedang tidak tersedia untuk dipinjamkan.");
        }

        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'assigned_at' => ['required', 'date'],
            'condition_on_assign' => ['required', 'string', 'max:100'],
            'handover_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail($validated['employment_period_id']);
        if ($period->company_id !== $companyAsset->company_id) {
            return back()->with('error', 'Karyawan dan aset harus berasal dari perusahaan yang sama.');
        }

        DB::transaction(function () use ($request, $companyAsset, $validated): void {
            $handoverFileId = null;
            if ($request->hasFile('handover_file')) {
                $stored = $this->privateFiles->store($request->file('handover_file'), 'asset_bast', $companyAsset->company_id, $request->user()->id, 84);
                $handoverFileId = $stored->id;
            }

            $assignment = AssetAssignment::query()->create([
                'company_asset_id' => $companyAsset->id,
                'employment_period_id' => (int) $validated['employment_period_id'],
                'assigned_at' => $validated['assigned_at'],
                'condition_on_assign' => trim($validated['condition_on_assign']),
                'handover_file_id' => $handoverFileId,
                'assigned_by' => $request->user()->id,
                'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            ]);

            $companyAsset->update(['asset_status' => 'assigned']);

            $this->securityLogger->logAudit($request->user()->id, 'assign', 'asset_assignments', $assignment->id, null, $assignment->toArray(), $companyAsset->company_id, $request);
        });

        return back()->with('success', "Aset {$companyAsset->asset_tag} berhasil diserahkan (BAST tercatat).");
    }

    public function returnAsset(Request $request, AssetAssignment $assetAssignment): RedirectResponse
    {
        if ($assetAssignment->returned_at !== null) {
            return back()->with('error', 'Aset pada penugasan ini sudah dikembalikan sebelumnya.');
        }

        $validated = $request->validate([
            'returned_at' => ['required', 'date', 'after_or_equal:' . $assetAssignment->assigned_at->format('Y-m-d')],
            'condition_on_return' => ['required', 'string', 'max:100'],
            'next_asset_status' => ['required', Rule::in(['available', 'maintenance', 'retired', 'lost'])],
            'return_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $assetAssignment->loadMissing('asset');

        DB::transaction(function () use ($request, $assetAssignment, $validated): void {
            $old = $assetAssignment->toArray();
            $returnFileId = null;
            if ($request->hasFile('return_file')) {
                $stored = $this->privateFiles->store($request->file('return_file'), 'asset_return_bast', $assetAssignment->asset->company_id, $request->user()->id, 84);
                $returnFileId = $stored->id;
            }

            $assetAssignment->update([
                'returned_at' => $validated['returned_at'],
                'condition_on_return' => trim($validated['condition_on_return']),
                'return_file_id' => $returnFileId,
                'received_back_by' => $request->user()->id,
                'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : $assetAssignment->notes,
            ]);

            $assetAssignment->asset->update(['asset_status' => $validated['next_asset_status']]);

            $this->securityLogger->logAudit($request->user()->id, 'return', 'asset_assignments', $assetAssignment->id, $old, $assetAssignment->fresh()->toArray(), $assetAssignment->asset->company_id, $request);
        });

        return back()->with('success', "Pengembalian aset {$assetAssignment->asset->asset_tag} berhasil dicatat.");
    }

    // -------------------------------------------------------------------------
    // B. LIFECYCLE CHECKLISTS (TEMPLATES & EMPLOYEE TASKS)
    // -------------------------------------------------------------------------

    public function storeChecklistTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'stage' => ['required', Rule::in(['onboarding', 'transfer', 'offboarding'])],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'pic_role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'is_blocking' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $tpl = LifecycleChecklistTemplate::query()->create([
            'company_id' => (int) $validated['company_id'],
            'stage' => $validated['stage'],
            'title' => trim($validated['title']),
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'pic_role_id' => ! empty($validated['pic_role_id']) ? (int) $validated['pic_role_id'] : null,
            'is_blocking' => (bool) ($validated['is_blocking'] ?? false),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'lifecycle_checklist_templates', $tpl->id, null, $tpl->toArray(), $tpl->company_id, $request);

        return back()->with('success', "Template checklist '{$tpl->title}' berhasil ditambahkan.");
    }

    public function instantiateEmployeeChecklist(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'stage' => ['required', Rule::in(['onboarding', 'transfer', 'offboarding'])],
            'due_date' => ['nullable', 'date'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail($validated['employment_period_id']);
        $count = $this->offboardingService->instantiateChecklists(
            $period,
            $validated['stage'],
            null,
            ! empty($validated['due_date']) ? $validated['due_date'] : null
        );

        if ($count === 0) {
            return back()->with('warning', "Tidak ada template aktif untuk tahap {$validated['stage']} pada perusahaan ini.");
        }

        return back()->with('success', "{$count} item checklist {$validated['stage']} berhasil dibuat untuk {$period->employee_number}.");
    }

    public function updateChecklistStatus(Request $request, EmployeeChecklist $employeeChecklist): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'completed', 'not_applicable'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $old = $employeeChecklist->toArray();
        $isDone = $validated['status'] !== 'pending';

        $employeeChecklist->update([
            'status' => $validated['status'],
            'completed_by' => $isDone ? $request->user()->id : null,
            'completed_at' => $isDone ? now() : null,
            'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : $employeeChecklist->notes,
        ]);

        $this->securityLogger->logAudit(
            $request->user()->id,
            'update',
            'employee_checklists',
            $employeeChecklist->id,
            $old,
            $employeeChecklist->fresh()->toArray(),
            $employeeChecklist->employmentPeriod?->company_id,
            $request
        );

        return back()->with('success', "Status checklist '{$employeeChecklist->title}' diperbarui ke {$validated['status']}.");
    }

    // -------------------------------------------------------------------------
    // C. OFFBOARDING, CLEARANCE & PP 35/2021 FINAL SETTLEMENT
    // -------------------------------------------------------------------------

    public function storeTermination(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'termination_type_id' => ['required', 'integer', 'exists:termination_types,id'],
            'notice_date' => ['nullable', 'date'],
            'effective_termination_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
            'is_eligible_for_rehire' => ['boolean'],
            'exit_interview_notes' => ['nullable', 'string', 'max:2000'],
            'decree_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail($validated['employment_period_id']);

        try {
            $termination = $this->offboardingService->initiateTermination(
                $period,
                $validated,
                $request->user(),
                $request->file('decree_file')
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Proses offboarding #{$termination->id} dimulai beserta checklist offboarding otomatis.");
    }

    public function finalizeClearance(Request $request, Termination $termination): RedirectResponse
    {
        $validated = $request->validate([
            'clearance_status' => ['required', Rule::in(['completed', 'waived'])],
            'exit_interview_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->offboardingService->finalizeClearance(
                $termination,
                $validated['clearance_status'],
                $request->user(),
                $validated['exit_interview_notes'] ?? null
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Status clearance offboarding #{$termination->id} diperbarui menjadi {$validated['clearance_status']}.");
    }

    public function calculateSettlement(Request $request, Termination $termination): RedirectResponse
    {
        $validated = $request->validate([
            'prorated_salary' => ['nullable', 'numeric', 'min:0'],
            'other_credit' => ['nullable', 'numeric', 'min:0'],
            'other_credit_note' => ['nullable', 'string', 'max:200'],
            'asset_damage' => ['nullable', 'numeric', 'min:0'],
            'asset_damage_note' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $settlement = $this->offboardingService->calculateFinalSettlement(
                $termination,
                $request->user(),
                $validated
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            'Final Settlement PP 35/2021 dihitung. Nilai bersih (Net): Rp ' . number_format($settlement->net_settlement_amount, 0, ',', '.')
        );
    }

    public function approveSettlement(Request $request, FinalSettlement $finalSettlement): RedirectResponse
    {
        $validated = $request->validate([
            'mark_paid' => ['boolean'],
        ]);

        try {
            $updated = $this->offboardingService->approveFinalSettlement(
                $finalSettlement,
                $request->user(),
                (bool) ($validated['mark_paid'] ?? false)
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            "Final Settlement #{$updated->id} berstatus {$updated->status}. Pinjaman/ikatan dinas dilunasi & akses akun karyawan dinonaktifkan."
        );
    }

    // -------------------------------------------------------------------------
    // D. TRAININGS, ENROLLMENTS, AUTO-CERTIFICATION & TRAINING BONDS
    // -------------------------------------------------------------------------

    public function storeTraining(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'code' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:200'],
            'provider' => ['nullable', 'string', 'max:180'],
            'training_type' => ['required', Rule::in(['internal', 'external', 'online'])],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'cost_per_participant' => ['nullable', 'numeric', 'min:0'],
            'has_bond' => ['boolean'],
        ]);

        $code = strtoupper(trim($validated['code']));
        if (Training::query()->where('company_id', $validated['company_id'])->where('code', $code)->exists()) {
            return back()->withErrors(['code' => "Kode pelatihan {$code} sudah ada pada perusahaan ini."]);
        }

        $training = Training::query()->create([
            'company_id' => (int) $validated['company_id'],
            'code' => $code,
            'title' => trim($validated['title']),
            'provider' => ! empty($validated['provider']) ? trim($validated['provider']) : null,
            'training_type' => $validated['training_type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'cost_per_participant' => (float) ($validated['cost_per_participant'] ?? 0),
            'has_bond' => (bool) ($validated['has_bond'] ?? false),
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'trainings', $training->id, null, $training->toArray(), $training->company_id, $request);

        return back()->with('success', "Program pelatihan {$training->code} ({$training->title}) berhasil dibuat.");
    }

    public function enrollTraining(Request $request, Training $training): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'create_bond' => ['boolean'],
            'bond_start_date' => ['nullable', 'date'],
            'bond_end_date' => ['nullable', 'date', 'after_or_equal:bond_start_date'],
            'bond_duration_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'total_penalty_amount' => ['nullable', 'numeric', 'min:0'],
            'is_prorated' => ['boolean'],
            'agreement_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail($validated['employment_period_id']);

        try {
            $this->trainingService->enroll($training, $period, $validated, $request->user(), $request->file('agreement_file'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Peserta {$period->employee_number} berhasil didaftarkan ke pelatihan {$training->code}.");
    }

    public function completeEnrollment(Request $request, TrainingEnrollment $trainingEnrollment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['in_progress', 'completed', 'failed', 'cancelled'])],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'completed_at' => ['nullable', 'date'],
            'issue_certification' => ['boolean'],
            'cert_name' => ['nullable', 'string', 'max:180'],
            'cert_issuer' => ['nullable', 'string', 'max:180'],
            'cert_credential_number' => ['nullable', 'string', 'max:120'],
            'cert_expires_at' => ['nullable', 'date'],
            'cert_is_mandatory' => ['boolean'],
            'cert_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        try {
            $updated = $this->trainingService->updateResult(
                $trainingEnrollment,
                $validated,
                $request->user(),
                $request->file('cert_file')
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = "Status peserta diperbarui menjadi {$updated->status}.";
        if ($updated->certification_id !== null) {
            $msg .= ' Sertifikat otomatis ditambahkan ke profil karyawan.';
        }

        return back()->with('success', $msg);
    }

    public function updateBondStatus(Request $request, TrainingBond $trainingBond): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'fulfilled', 'breached_settled', 'waived'])],
        ]);

        $old = $trainingBond->toArray();
        $trainingBond->update(['status' => $validated['status']]);

        $this->securityLogger->logAudit(
            $request->user()->id,
            'update',
            'training_bonds',
            $trainingBond->id,
            $old,
            $trainingBond->fresh()->toArray(),
            $trainingBond->employmentPeriod?->company_id,
            $request
        );

        return back()->with('success', "Status Ikatan Dinas #{$trainingBond->id} diperbarui ke {$validated['status']}.");
    }
}
