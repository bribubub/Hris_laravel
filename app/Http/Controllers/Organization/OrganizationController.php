<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\City;
use App\Models\Company;
use App\Models\Department;
use App\Models\JobLevel;
use App\Models\OfficeLocation;
use App\Models\Position;
use App\Services\Security\PiiCipher;
use App\Services\Security\SecurityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public const ALLOWED_TIME_ZONES = [
        'Asia/Jakarta',
        'Asia/Makassar',
        'Asia/Jayapura',
    ];

    public const ALLOWED_TAX_METHODS = ['gross', 'gross_up', 'net'];

    public function __construct(
        private readonly PiiCipher $piiCipher,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $companies = Company::query()
            ->withCount(['branches', 'departments', 'positions'])
            ->orderBy('name')
            ->get()
            ->map(fn (Company $c) => [
                'id' => $c->id,
                'public_id' => $c->public_id,
                'code' => $c->code,
                'name' => $c->name,
                'legal_name' => $c->legal_name,
                'npwp_masked' => $this->piiCipher->mask($c->npwp_last4),
                'has_npwp' => $c->npwp_encrypted !== null,
                'default_jkk_risk_level' => $c->default_jkk_risk_level,
                'default_tax_method' => $c->default_tax_method,
                'address' => $c->address,
                'phone' => $c->phone,
                'email' => $c->email,
                'is_active' => $c->is_active,
                'branches_count' => $c->branches_count,
                'departments_count' => $c->departments_count,
                'positions_count' => $c->positions_count,
            ]);

        $branches = Branch::query()
            ->with(['company:id,code,name', 'city.province:id,name'])
            ->withCount('officeLocations')
            ->orderBy('company_id')
            ->orderByDesc('is_head_office')
            ->orderBy('name')
            ->get()
            ->map(fn (Branch $b) => [
                'id' => $b->id,
                'company_id' => $b->company_id,
                'company_name' => $b->company?->name,
                'code' => $b->code,
                'name' => $b->name,
                'time_zone' => $b->time_zone,
                'jkk_risk_level' => $b->jkk_risk_level,
                'city_id' => $b->city_id,
                'city_name' => $b->city?->name,
                'province_name' => $b->city?->province?->name,
                'address' => $b->address,
                'is_head_office' => $b->is_head_office,
                'is_active' => $b->is_active,
                'office_locations_count' => $b->office_locations_count,
            ]);

        $officeLocations = OfficeLocation::query()
            ->with('branch.company:id,name')
            ->orderBy('branch_id')
            ->orderBy('name')
            ->get()
            ->map(fn (OfficeLocation $loc) => [
                'id' => $loc->id,
                'branch_id' => $loc->branch_id,
                'branch_name' => $loc->branch?->name,
                'company_name' => $loc->branch?->company?->name,
                'name' => $loc->name,
                'address' => $loc->address,
                'latitude' => $loc->latitude,
                'longitude' => $loc->longitude,
                'radius_meters' => $loc->radius_meters,
                'is_active' => $loc->is_active,
            ]);

        $departments = Department::query()
            ->with(['company:id,name', 'parent:id,code,name'])
            ->withCount('positions')
            ->orderBy('company_id')
            ->orderBy('code')
            ->get()
            ->map(fn (Department $d) => [
                'id' => $d->id,
                'company_id' => $d->company_id,
                'company_name' => $d->company?->name,
                'parent_id' => $d->parent_id,
                'parent_name' => $d->parent?->name,
                'code' => $d->code,
                'name' => $d->name,
                'is_active' => $d->is_active,
                'positions_count' => $d->positions_count,
            ]);

        $jobLevels = JobLevel::query()
            ->with('company:id,name')
            ->withCount('positions')
            ->orderBy('company_id')
            ->orderBy('rank_order')
            ->get()
            ->map(fn (JobLevel $l) => [
                'id' => $l->id,
                'company_id' => $l->company_id,
                'company_name' => $l->company?->name,
                'code' => $l->code,
                'name' => $l->name,
                'rank_order' => $l->rank_order,
                'is_active' => $l->is_active,
                'positions_count' => $l->positions_count,
            ]);

        $positions = Position::query()
            ->with(['company:id,name', 'department:id,code,name', 'jobLevel:id,code,name,rank_order'])
            ->orderBy('company_id')
            ->orderBy('code')
            ->get()
            ->map(fn (Position $p) => [
                'id' => $p->id,
                'company_id' => $p->company_id,
                'company_name' => $p->company?->name,
                'department_id' => $p->department_id,
                'department_name' => $p->department?->name,
                'job_level_id' => $p->job_level_id,
                'job_level_name' => $p->jobLevel?->name,
                'code' => $p->code,
                'name' => $p->name,
                'is_active' => $p->is_active,
            ]);

        $cities = City::query()
            ->with('province:id,name')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (City $city) => [
                'id' => $city->id,
                'label' => $city->name.' — '.($city->province?->name ?? ''),
            ]);

        return Inertia::render('Organization/Index', [
            'canManage' => $user->hasPermission('org.manage'),
            'canViewPii' => $user->hasPermission('employee.pii.view'),
            'timeZones' => self::ALLOWED_TIME_ZONES,
            'taxMethods' => self::ALLOWED_TAX_METHODS,
            'companies' => $companies,
            'branches' => $branches,
            'officeLocations' => $officeLocations,
            'departments' => $departments,
            'jobLevels' => $jobLevels,
            'positions' => $positions,
            'cities' => $cities,
        ]);
    }

    // -------------------------------------------------------------------------
    // Companies
    // -------------------------------------------------------------------------

    public function storeCompany(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('companies', 'active_code')],
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['required', 'string', 'max:200'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'default_jkk_risk_level' => ['required', 'integer', 'between:1,5'],
            'default_tax_method' => ['required', Rule::in(self::ALLOWED_TAX_METHODS)],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
        ]);

        $npwpData = ['encrypted' => null, 'hash' => null, 'last4' => null];
        if (! empty($validated['npwp'])) {
            $npwpData = $this->piiCipher->pack($validated['npwp']);
        }

        $company = Company::query()->create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'legal_name' => trim($validated['legal_name']),
            'npwp_encrypted' => $npwpData['encrypted'],
            'npwp_hash' => $npwpData['hash'],
            'npwp_last4' => $npwpData['last4'],
            'default_jkk_risk_level' => (int) $validated['default_jkk_risk_level'],
            'default_tax_method' => $validated['default_tax_method'],
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'companies',
            entityId: $company->id,
            newValues: [
                'code' => $company->code,
                'legal_name' => $company->legal_name,
                'default_jkk_risk_level' => $company->default_jkk_risk_level,
                'default_tax_method' => $company->default_tax_method,
            ],
            companyId: $company->id,
            request: $request,
        );

        return back()->with('success', "Perusahaan {$company->legal_name} berhasil ditambahkan.");
    }

    public function updateCompany(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('companies', 'active_code')->ignore($company->id)],
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['required', 'string', 'max:200'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'default_jkk_risk_level' => ['required', 'integer', 'between:1,5'],
            'default_tax_method' => ['required', Rule::in(self::ALLOWED_TAX_METHODS)],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'is_active' => ['boolean'],
        ]);

        $old = [
            'code' => $company->code,
            'legal_name' => $company->legal_name,
            'default_jkk_risk_level' => $company->default_jkk_risk_level,
            'default_tax_method' => $company->default_tax_method,
            'is_active' => $company->is_active,
        ];

        $company->fill([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'legal_name' => trim($validated['legal_name']),
            'default_jkk_risk_level' => (int) $validated['default_jkk_risk_level'],
            'default_tax_method' => $validated['default_tax_method'],
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $company->is_active),
        ]);

        if (! empty($validated['npwp'])) {
            $packed = $this->piiCipher->pack($validated['npwp']);
            $company->npwp_encrypted = $packed['encrypted'];
            $company->npwp_hash = $packed['hash'];
            $company->npwp_last4 = $packed['last4'];
        }

        $company->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'update',
            entityTable: 'companies',
            entityId: $company->id,
            oldValues: $old,
            newValues: [
                'code' => $company->code,
                'legal_name' => $company->legal_name,
                'default_jkk_risk_level' => $company->default_jkk_risk_level,
                'default_tax_method' => $company->default_tax_method,
                'is_active' => $company->is_active,
            ],
            companyId: $company->id,
            request: $request,
        );

        return back()->with('success', "Perusahaan {$company->legal_name} berhasil diperbarui.");
    }

    public function revealCompanyNpwp(Request $request, Company $company): JsonResponse
    {
        if ($company->npwp_encrypted === null) {
            return response()->json(['npwp' => null]);
        }

        $plaintext = $this->piiCipher->decrypt($company->npwp_encrypted);

        $this->securityLogger->logAccess(
            userId: $request->user()->id,
            resourceType: 'company_npwp',
            resourceId: $company->id,
            action: 'reveal_pii',
            companyId: $company->id,
            request: $request,
        );

        return response()->json(['npwp' => $plaintext]);
    }

    // -------------------------------------------------------------------------
    // Branches
    // -------------------------------------------------------------------------

    public function storeBranch(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('branches', 'active_code')->where('company_id', $companyId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'time_zone' => ['required', Rule::in(self::ALLOWED_TIME_ZONES)],
            'jkk_risk_level' => ['nullable', 'integer', 'between:1,5'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_head_office' => ['boolean'],
        ]);

        $branch = Branch::query()->create([
            'company_id' => $companyId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'time_zone' => $validated['time_zone'],
            'jkk_risk_level' => $validated['jkk_risk_level'] ?? null,
            'city_id' => $validated['city_id'] ?? null,
            'address' => $validated['address'] ?? null,
            'is_head_office' => (bool) ($validated['is_head_office'] ?? false),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'branches',
            entityId: $branch->id,
            newValues: $branch->toArray(),
            companyId: $branch->company_id,
            request: $request,
        );

        return back()->with('success', "Cabang {$branch->name} berhasil ditambahkan.");
    }

    public function destroyBranch(Request $request, Branch $branch): RedirectResponse
    {
        if ($branch->officeLocations()->exists()) {
            return back()->with('error', 'Cabang tidak dapat dihapus karena masih memiliki lokasi kantor aktif.');
        }

        $companyId = $branch->company_id;
        $branchId = $branch->id;
        $branchName = $branch->name;
        $branch->delete();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'soft_delete',
            entityTable: 'branches',
            entityId: $branchId,
            oldValues: ['name' => $branchName],
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Cabang {$branchName} berhasil dihapus.");
    }

    // -------------------------------------------------------------------------
    // Office Locations (GPS)
    // -------------------------------------------------------------------------

    public function storeOfficeLocation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:10', 'max:10000'],
        ]);

        $location = OfficeLocation::query()->create([
            'branch_id' => (int) $validated['branch_id'],
            'name' => trim($validated['name']),
            'address' => $validated['address'] ?? null,
            'latitude' => round((float) $validated['latitude'], 7),
            'longitude' => round((float) $validated['longitude'], 7),
            'radius_meters' => (int) $validated['radius_meters'],
            'is_active' => true,
        ]);

        $location->load('branch');

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'office_locations',
            entityId: $location->id,
            newValues: $location->toArray(),
            companyId: $location->branch?->company_id,
            request: $request,
        );

        return back()->with('success', "Lokasi GPS {$location->name} berhasil ditambahkan.");
    }

    public function destroyOfficeLocation(Request $request, OfficeLocation $officeLocation): RedirectResponse
    {
        $officeLocation->load('branch');
        $id = $officeLocation->id;
        $name = $officeLocation->name;
        $companyId = $officeLocation->branch?->company_id;

        $officeLocation->delete();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'soft_delete',
            entityTable: 'office_locations',
            entityId: $id,
            oldValues: ['name' => $name],
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Lokasi GPS {$name} berhasil dihapus.");
    }

    // -------------------------------------------------------------------------
    // Departments
    // -------------------------------------------------------------------------

    public function storeDepartment(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');
        $parentId = $request->input('parent_id') ? (int) $request->input('parent_id') : null;

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'parent_id' => ['nullable', 'integer', 'exists:departments,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('departments', 'active_code')->where('company_id', $companyId),
            ],
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('departments', 'active_name')
                    ->where('company_id', $companyId)
                    ->where('active_parent_id', $parentId ?? 0),
            ],
        ]);

        if ($parentId !== null) {
            $parent = Department::query()->find($parentId);
            if ($parent === null || (int) $parent->company_id !== $companyId) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Departemen induk harus berasal dari perusahaan yang sama.',
                ]);
            }
        }

        $department = Department::query()->create([
            'company_id' => $companyId,
            'parent_id' => $parentId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'departments',
            entityId: $department->id,
            newValues: $department->toArray(),
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Departemen {$department->name} berhasil ditambahkan.");
    }

    public function destroyDepartment(Request $request, Department $department): RedirectResponse
    {
        if ($department->children()->exists() || $department->positions()->exists()) {
            return back()->with('error', 'Departemen masih memiliki sub-departemen atau jabatan aktif.');
        }

        $id = $department->id;
        $name = $department->name;
        $companyId = $department->company_id;
        $department->delete();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'soft_delete',
            entityTable: 'departments',
            entityId: $id,
            oldValues: ['name' => $name],
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Departemen {$name} berhasil dihapus.");
    }

    // -------------------------------------------------------------------------
    // Job Levels & Positions
    // -------------------------------------------------------------------------

    public function storeJobLevel(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('job_levels', 'active_code')->where('company_id', $companyId),
            ],
            'name' => ['required', 'string', 'max:120'],
            'rank_order' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $level = JobLevel::query()->create([
            'company_id' => $companyId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'rank_order' => (int) $validated['rank_order'],
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'job_levels',
            entityId: $level->id,
            newValues: $level->toArray(),
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Job Level {$level->name} berhasil ditambahkan.");
    }

    public function storePosition(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');
        $departmentId = (int) $request->input('department_id');
        $jobLevelId = (int) $request->input('job_level_id');

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'job_level_id' => ['required', 'integer', 'exists:job_levels,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('positions', 'active_code')->where('company_id', $companyId),
            ],
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('positions', 'active_name')->where('department_id', $departmentId),
            ],
        ]);

        $dept = Department::query()->find($departmentId);
        $level = JobLevel::query()->find($jobLevelId);

        if ($dept === null || (int) $dept->company_id !== $companyId) {
            throw ValidationException::withMessages([
                'department_id' => 'Departemen tidak sesuai dengan perusahaan yang dipilih.',
            ]);
        }

        if ($level === null || (int) $level->company_id !== $companyId) {
            throw ValidationException::withMessages([
                'job_level_id' => 'Job Level tidak sesuai dengan perusahaan yang dipilih.',
            ]);
        }

        $position = Position::query()->create([
            'company_id' => $companyId,
            'department_id' => $departmentId,
            'job_level_id' => $jobLevelId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'positions',
            entityId: $position->id,
            newValues: $position->toArray(),
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Jabatan {$position->name} berhasil ditambahkan.");
    }

    public function destroyPosition(Request $request, Position $position): RedirectResponse
    {
        $id = $position->id;
        $name = $position->name;
        $companyId = $position->company_id;
        $position->delete();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'soft_delete',
            entityTable: 'positions',
            entityId: $id,
            oldValues: ['name' => $name],
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Jabatan {$name} berhasil dihapus.");
    }
}
