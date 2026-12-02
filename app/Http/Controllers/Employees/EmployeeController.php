<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\City;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeBpjs;
use App\Models\EmployeeTaxProfile;
use App\Models\EmploymentPeriod;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\Province;
use App\Services\Security\PiiCipher;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly PiiCipher $piiCipher,
        private readonly SecurityLogger $securityLogger,
        private readonly PrivateFileService $fileService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $companyFilter = $request->query('company_id');

        $employeesQuery = Employee::query()
            ->with([
                'gender:id,code,label_id',
                'employmentPeriods' => fn ($q) => $q
                    ->with([
                        'company:id,code,name',
                        'employmentStatus:id,code,label_id',
                        'activeAssignment.branch:id,code,name',
                        'activeAssignment.department:id,code,name',
                        'activeAssignment.position:id,code,name',
                    ])
                    ->orderByDesc('hire_date')
                    ->orderByDesc('id'),
            ])
            ->orderBy('full_name');

        if ($search !== '') {
            $employeesQuery->where(function ($q) use ($search): void {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('nickname', 'like', "%{$search}%")
                    ->orWhereHas('employmentPeriods', fn ($pq) => $pq->where('employee_number', 'like', "%{$search}%"));
            });
        }

        if ($companyFilter) {
            $employeesQuery->whereHas('employmentPeriods', fn ($pq) => $pq->where('company_id', (int) $companyFilter));
        }

        $employees = $employeesQuery->get()->map(function (Employee $emp) {
            $latestPeriod = $emp->employmentPeriods->first();
            $assignment = $latestPeriod?->activeAssignment;

            return [
                'public_id' => $emp->public_id,
                'full_name' => $emp->full_name,
                'nickname' => $emp->nickname,
                'gender' => $emp->gender?->label_id,
                'nik_masked' => $this->piiCipher->mask($emp->nik_last4),
                'periods_count' => $emp->employmentPeriods->count(),
                'has_active_period' => $emp->employmentPeriods->contains(fn (EmploymentPeriod $p) => $p->termination_date === null),
                'latest_period' => $latestPeriod ? [
                    'public_id' => $latestPeriod->public_id,
                    'employee_number' => $latestPeriod->employee_number,
                    'company_name' => $latestPeriod->company?->name,
                    'hire_date' => $latestPeriod->hire_date?->toDateString(),
                    'termination_date' => $latestPeriod->termination_date?->toDateString(),
                    'status_code' => $latestPeriod->employmentStatus?->code,
                    'status_label' => $latestPeriod->employmentStatus?->label_id,
                    'is_rehire' => $latestPeriod->is_rehire,
                    'branch_name' => $assignment?->branch?->name,
                    'department_name' => $assignment?->department?->name,
                    'position_name' => $assignment?->position?->name,
                ] : null,
            ];
        });

        $lookups = LookupValue::query()
            ->where('is_active', true)
            ->whereIn('category', [
                'gender', 'religion', 'marital_status',
                'employment_status', 'ptkp_status', 'contract_type',
            ])
            ->orderBy('sort_order')
            ->get()
            ->groupBy('category');

        $activeManagers = DB::table('v_current_assignments')
            ->orderBy('full_name')
            ->get(['employment_period_id', 'company_id', 'employee_number', 'full_name']);

        return Inertia::render('Employees/Index', [
            'canManage' => $user->hasPermission('employee.manage'),
            'filters' => [
                'search' => $search,
                'company_id' => $companyFilter ? (string) $companyFilter : '',
            ],
            'employees' => $employees,
            'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']),
            'positions' => Position::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'department_id', 'code', 'name']),
            'managers' => $activeManagers,
            'lookups' => $lookups,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');

        $validated = $request->validate([
            // Identity (employees)
            'full_name' => ['required', 'string', 'max:180'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'nik' => ['required', 'string', 'min:8', 'max:32'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'religion_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'marital_status_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'blood_type' => ['nullable', Rule::in(['A', 'B', 'AB', 'O'])],
            // Employment Period
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'employee_number' => [
                'required',
                'string',
                'max:50',
                Rule::unique('employment_periods', 'active_employee_number')->where('company_id', $companyId),
            ],
            'hire_date' => ['required', 'date'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:hire_date'],
            'employment_status_id' => ['required', 'integer', 'exists:lookup_values,id'],
            // Initial Placement (employee_assignments)
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'position_id' => ['required', 'integer', 'exists:positions,id'],
            'manager_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            // Optional Initial Tax Profile & Contract
            'ptkp_status_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'tax_method' => ['nullable', Rule::in(['gross', 'gross_up', 'net'])],
            'npwp' => ['nullable', 'string', 'max:30'],
            'contract_type_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'contract_number' => ['nullable', 'string', 'max:80'],
            'contract_end_date' => ['nullable', 'date', 'after_or_equal:hire_date'],
        ]);

        // Check active NIK uniqueness with helpful Rehire hint
        $nikPacked = $this->piiCipher->pack($validated['nik']);
        $existingByNik = Employee::query()
            ->where('active_nik_hash', $nikPacked['hash'])
            ->first();

        if ($existingByNik !== null) {
            throw ValidationException::withMessages([
                'nik' => "NIK sudah terdaftar atas nama {$existingByNik->full_name}. Untuk merekrut kembali mantan karyawan, buka profilnya lalu gunakan fitur Rehire.",
            ]);
        }

        // Cross-company integrity check
        $this->assertOrgBelongsToCompany(
            $companyId,
            (int) $validated['branch_id'],
            (int) $validated['department_id'],
            (int) $validated['position_id']
        );

        $actor = $request->user();

        $employee = DB::transaction(function () use ($validated, $nikPacked, $companyId, $actor): Employee {
            $emp = Employee::query()->create([
                'full_name' => trim($validated['full_name']),
                'nickname' => ! empty($validated['nickname']) ? trim($validated['nickname']) : null,
                'birth_place' => ! empty($validated['birth_place']) ? trim($validated['birth_place']) : null,
                'birth_date' => $validated['birth_date'] ?? null,
                'gender_id' => $validated['gender_id'] ?? null,
                'religion_id' => $validated['religion_id'] ?? null,
                'marital_status_id' => $validated['marital_status_id'] ?? null,
                'blood_type' => $validated['blood_type'] ?? null,
                'nik_encrypted' => $nikPacked['encrypted'],
                'nik_hash' => $nikPacked['hash'],
                'nik_last4' => $nikPacked['last4'],
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $period = EmploymentPeriod::query()->create([
                'company_id' => $companyId,
                'employee_id' => $emp->id,
                'employee_number' => strtoupper(trim($validated['employee_number'])),
                'hire_date' => $validated['hire_date'],
                'probation_end_date' => $validated['probation_end_date'] ?? null,
                'termination_date' => null,
                'employment_status_id' => (int) $validated['employment_status_id'],
                'is_rehire' => false,
                'rehire_from_period_id' => null,
            ]);

            EmployeeAssignment::query()->create([
                'employment_period_id' => $period->id,
                'branch_id' => (int) $validated['branch_id'],
                'department_id' => (int) $validated['department_id'],
                'position_id' => (int) $validated['position_id'],
                'manager_period_id' => $validated['manager_period_id'] ?? null,
                'effective_from' => $validated['hire_date'],
                'effective_to' => null,
                'assignment_reason' => 'Penempatan awal (Onboarding)',
            ]);

            if (! empty($validated['ptkp_status_id'])) {
                $npwpPacked = ['encrypted' => null, 'hash' => null, 'last4' => null];
                if (! empty($validated['npwp'])) {
                    $npwpPacked = $this->piiCipher->pack($validated['npwp']);
                }

                EmployeeTaxProfile::query()->create([
                    'employee_id' => $emp->id,
                    'npwp_encrypted' => $npwpPacked['encrypted'],
                    'npwp_hash' => $npwpPacked['hash'],
                    'npwp_last4' => $npwpPacked['last4'],
                    'ptkp_status_id' => (int) $validated['ptkp_status_id'],
                    'tax_method' => $validated['tax_method'] ?? 'gross',
                    'effective_from' => $validated['hire_date'],
                    'effective_to' => null,
                ]);
            }

            if (! empty($validated['contract_type_id']) && ! empty($validated['contract_number'])) {
                Contract::query()->create([
                    'employment_period_id' => $period->id,
                    'contract_type_id' => (int) $validated['contract_type_id'],
                    'contract_number' => trim($validated['contract_number']),
                    'start_date' => $validated['hire_date'],
                    'end_date' => $validated['contract_end_date'] ?? null,
                    'signed_at' => $validated['hire_date'],
                ]);
            }

            return $emp;
        });

        $this->securityLogger->logAudit(
            actorUserId: $actor->id,
            action: 'create',
            entityTable: 'employees',
            entityId: $employee->id,
            newValues: [
                'full_name' => $employee->full_name,
                'company_id' => $companyId,
                'employee_number' => strtoupper(trim($validated['employee_number'])),
            ],
            companyId: $companyId,
            request: $request,
        );

        return redirect()
            ->route('employees.show', $employee->public_id)
            ->with('success', "Karyawan {$employee->full_name} berhasil didaftarkan.");
    }

    public function show(Request $request, Employee $employee): Response
    {
        $user = $request->user();

        $employee->load([
            'gender:id,code,label_id',
            'religion:id,code,label_id',
            'maritalStatus:id,code,label_id',
            'photoFile:id,public_id,original_name,mime_type',
            'contacts.contactType:id,code,label_id',
            'contacts.relationship:id,code,label_id',
            'addresses.province:id,name',
            'addresses.city:id,name',
            'families.relationship:id,code,label_id',
            'families.gender:id,code,label_id',
            'documents.documentType:id,code,label_id',
            'documents.file:id,public_id,original_name,mime_type,size_bytes',
            'documents.verifier:id,email',
            'educationHistory.educationLevel:id,code,label_id',
            'workExperiences',
            'certifications.file:id,public_id,original_name',
            'taxProfiles' => fn ($q) => $q->with('ptkpStatus:id,code,label_id')->orderByDesc('effective_from'),
            'bpjsRecords' => fn ($q) => $q->orderByDesc('is_active')->orderBy('bpjs_program_code'),
            'bankAccounts' => fn ($q) => $q->with('bank:id,code,name')->orderByDesc('is_primary'),
            'employmentPeriods' => fn ($q) => $q
                ->with([
                    'company:id,code,name',
                    'employmentStatus:id,code,label_id',
                    'rehireFromPeriod:id,employee_number,hire_date,termination_date',
                    'assignments' => fn ($aq) => $aq
                        ->with([
                            'branch:id,code,name',
                            'department:id,code,name',
                            'position:id,code,name',
                            'managerPeriod.employee:id,full_name',
                        ])
                        ->orderByDesc('effective_from'),
                    'contracts' => fn ($cq) => $cq
                        ->with(['contractType:id,code,label_id', 'file:id,public_id,original_name'])
                        ->orderByDesc('start_date'),
                    'disciplinaryActions' => fn ($dq) => $dq
                        ->with(['disciplinaryType:id,code,label_id', 'issuer:id,email', 'file:id,public_id,original_name'])
                        ->orderByDesc('effective_from'),
                ])
                ->orderByDesc('hire_date')
                ->orderByDesc('id'),
        ]);

        $lookups = LookupValue::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->groupBy('category');

        $activeManagers = DB::table('v_current_assignments')
            ->orderBy('full_name')
            ->get(['employment_period_id', 'company_id', 'employee_number', 'full_name']);

        return Inertia::render('Employees/Show', [
            'canManage' => $user->hasPermission('employee.manage'),
            'canViewPii' => $user->hasPermission('employee.pii.view'),
            'employee' => [
                'public_id' => $employee->public_id,
                'full_name' => $employee->full_name,
                'nickname' => $employee->nickname,
                'birth_place' => $employee->birth_place,
                'birth_date' => $employee->birth_date?->toDateString(),
                'gender_id' => $employee->gender_id,
                'gender_label' => $employee->gender?->label_id,
                'religion_id' => $employee->religion_id,
                'religion_label' => $employee->religion?->label_id,
                'marital_status_id' => $employee->marital_status_id,
                'marital_status_label' => $employee->maritalStatus?->label_id,
                'blood_type' => $employee->blood_type,
                'nik_masked' => $this->piiCipher->mask($employee->nik_last4),
                'photo_url' => $employee->photoFile
                    ? "/files/{$employee->photoFile->public_id}/download?inline=1"
                    : null,
                'contacts' => $employee->contacts->map(fn ($c) => [
                    'id' => $c->id,
                    'contact_type_label' => $c->contactType?->label_id,
                    'contact_value' => $c->contact_value,
                    'contact_name' => $c->contact_name,
                    'relationship_label' => $c->relationship?->label_id,
                    'is_primary' => $c->is_primary,
                    'is_emergency_contact' => $c->is_emergency_contact,
                    'emergency_priority' => $c->emergency_priority,
                ]),
                'addresses' => $employee->addresses->map(fn ($a) => [
                    'id' => $a->id,
                    'address_type' => $a->address_type,
                    'address_line' => $a->address_line,
                    'province_name' => $a->province?->name,
                    'city_name' => $a->city?->name,
                    'postal_code' => $a->postal_code,
                    'is_primary' => $a->is_primary,
                ]),
                'families' => $employee->families->map(fn ($f) => [
                    'id' => $f->id,
                    'relationship_label' => $f->relationship?->label_id,
                    'full_name' => $f->full_name,
                    'nik_masked' => $this->piiCipher->mask($f->nik_last4),
                    'birth_date' => $f->birth_date?->toDateString(),
                    'gender_label' => $f->gender?->label_id,
                    'phone' => $f->phone,
                    'is_bpjs_covered' => $f->is_bpjs_covered,
                    'is_ptkp_dependent' => $f->is_ptkp_dependent,
                    'is_emergency_contact' => $f->is_emergency_contact,
                ]),
                'documents' => $employee->documents->map(fn ($d) => [
                    'id' => $d->id,
                    'document_type_label' => $d->documentType?->label_id,
                    'document_number' => $d->document_number,
                    'issued_at' => $d->issued_at?->toDateString(),
                    'expires_at' => $d->expires_at?->toDateString(),
                    'notes' => $d->notes,
                    'verified_by_email' => $d->verifier?->email,
                    'verified_at' => $d->verified_at?->toIso8601String(),
                    'file_name' => $d->file?->original_name,
                    'file_download_url' => $d->file ? "/files/{$d->file->public_id}/download" : null,
                ]),
                'education_history' => $employee->educationHistory->map(fn ($e) => [
                    'id' => $e->id,
                    'level_label' => $e->educationLevel?->label_id,
                    'institution_name' => $e->institution_name,
                    'major' => $e->major,
                    'start_year' => $e->start_year,
                    'end_year' => $e->end_year,
                    'gpa' => $e->gpa,
                ]),
                'work_experiences' => $employee->workExperiences->map(fn ($w) => [
                    'id' => $w->id,
                    'company_name' => $w->company_name,
                    'position_title' => $w->position_title,
                    'start_date' => $w->start_date?->toDateString(),
                    'end_date' => $w->end_date?->toDateString(),
                    'reason_for_leaving' => $w->reason_for_leaving,
                ]),
                'certifications' => $employee->certifications->map(fn ($cert) => [
                    'id' => $cert->id,
                    'name' => $cert->name,
                    'issuer' => $cert->issuer,
                    'credential_number' => $cert->credential_number,
                    'issued_at' => $cert->issued_at?->toDateString(),
                    'expires_at' => $cert->expires_at?->toDateString(),
                    'is_mandatory' => $cert->is_mandatory,
                    'file_name' => $cert->file?->original_name,
                    'file_download_url' => $cert->file ? "/files/{$cert->file->public_id}/download" : null,
                ]),
                'tax_profiles' => $employee->taxProfiles->map(fn (EmployeeTaxProfile $tp) => [
                    'id' => $tp->id,
                    'npwp_masked' => $this->piiCipher->mask($tp->npwp_last4),
                    'has_npwp' => $tp->npwp_encrypted !== null,
                    'ptkp_code' => $tp->ptkpStatus?->code,
                    'ptkp_label' => $tp->ptkpStatus?->label_id,
                    'tax_method' => $tp->tax_method,
                    'effective_from' => $tp->effective_from?->toDateString(),
                    'effective_to' => $tp->effective_to?->toDateString(),
                    'is_active' => $tp->effective_to === null,
                ]),
                'bpjs_records' => $employee->bpjsRecords->map(fn (EmployeeBpjs $b) => [
                    'id' => $b->id,
                    'bpjs_program_code' => $b->bpjs_program_code,
                    'card_masked' => $this->piiCipher->mask($b->card_number_last4),
                    'enrolled_at' => $b->enrolled_at?->toDateString(),
                    'terminated_at' => $b->terminated_at?->toDateString(),
                    'is_active' => $b->is_active,
                ]),
                'bank_accounts' => $employee->bankAccounts->map(fn (EmployeeBankAccount $ba) => [
                    'id' => $ba->id,
                    'bank_name' => $ba->bank?->name,
                    'bank_code' => $ba->bank?->code,
                    'account_holder_name' => $ba->account_holder_name,
                    'account_masked' => $this->piiCipher->mask($ba->account_number_last4),
                    'branch_name' => $ba->branch_name,
                    'is_primary' => $ba->is_primary,
                ]),
                'employment_periods' => $employee->employmentPeriods->map(fn (EmploymentPeriod $p) => [
                    'id' => $p->id,
                    'public_id' => $p->public_id,
                    'company_id' => $p->company_id,
                    'company_name' => $p->company?->name,
                    'employee_number' => $p->employee_number,
                    'hire_date' => $p->hire_date?->toDateString(),
                    'probation_end_date' => $p->probation_end_date?->toDateString(),
                    'termination_date' => $p->termination_date?->toDateString(),
                    'is_active' => $p->termination_date === null,
                    'status_code' => $p->employmentStatus?->code,
                    'status_label' => $p->employmentStatus?->label_id,
                    'is_rehire' => $p->is_rehire,
                    'rehire_from_number' => $p->rehireFromPeriod?->employee_number,
                    'assignments' => $p->assignments->map(fn (EmployeeAssignment $a) => [
                        'id' => $a->id,
                        'branch_name' => $a->branch?->name,
                        'department_name' => $a->department?->name,
                        'position_name' => $a->position?->name,
                        'manager_name' => $a->managerPeriod?->employee?->full_name,
                        'effective_from' => $a->effective_from?->toDateString(),
                        'effective_to' => $a->effective_to?->toDateString(),
                        'assignment_reason' => $a->assignment_reason,
                        'is_active' => $a->effective_to === null,
                    ]),
                    'contracts' => $p->contracts->map(fn (Contract $c) => [
                        'id' => $c->id,
                        'contract_type_label' => $c->contractType?->label_id,
                        'contract_number' => $c->contract_number,
                        'start_date' => $c->start_date?->toDateString(),
                        'end_date' => $c->end_date?->toDateString(),
                        'signed_at' => $c->signed_at?->toDateString(),
                        'notes' => $c->notes,
                        'file_name' => $c->file?->original_name,
                        'file_download_url' => $c->file ? "/files/{$c->file->public_id}/download" : null,
                    ]),
                    'disciplinary_actions' => $p->disciplinaryActions->map(fn ($da) => [
                        'id' => $da->id,
                        'type_code' => $da->disciplinaryType?->code,
                        'type_label' => $da->disciplinaryType?->label_id,
                        'reference_number' => $da->reference_number,
                        'effective_from' => $da->effective_from?->toDateString(),
                        'valid_until' => $da->valid_until?->toDateString(),
                        'reason' => $da->reason,
                        'issued_by_email' => $da->issuer?->email,
                        'file_name' => $da->file?->original_name,
                        'file_download_url' => $da->file ? "/files/{$da->file->public_id}/download" : null,
                    ]),
                ]),
            ],
            'options' => [
                'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
                'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']),
                'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'code', 'name']),
                'positions' => Position::query()->where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'department_id', 'code', 'name']),
                'managers' => $activeManagers,
                'provinces' => Province::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'cities' => City::query()->where('is_active', true)->orderBy('name')->get(['id', 'province_id', 'name']),
                'banks' => Bank::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
                'documentTypes' => DocumentType::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'label_id', 'retention_months']),
                'bpjsPrograms' => DB::table('bpjs_programs')->where('is_active', 1)->orderBy('code')->get(['code', 'name']),
                'lookups' => $lookups,
            ],
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:180'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'religion_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'marital_status_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'blood_type' => ['nullable', Rule::in(['A', 'B', 'AB', 'O'])],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $old = ['full_name' => $employee->full_name, 'marital_status_id' => $employee->marital_status_id];

        if ($request->hasFile('photo')) {
            $companyId = $employee->employmentPeriods()->orderByDesc('id')->value('company_id');
            $stored = $this->fileService->store(
                file: $request->file('photo'),
                category: 'employee_photo',
                companyId: $companyId,
                uploadedBy: $request->user()->id,
            );
            $employee->photo_file_id = $stored->id;
        }

        $employee->fill([
            'full_name' => trim($validated['full_name']),
            'nickname' => ! empty($validated['nickname']) ? trim($validated['nickname']) : null,
            'birth_place' => ! empty($validated['birth_place']) ? trim($validated['birth_place']) : null,
            'birth_date' => $validated['birth_date'] ?? null,
            'gender_id' => $validated['gender_id'] ?? null,
            'religion_id' => $validated['religion_id'] ?? null,
            'marital_status_id' => $validated['marital_status_id'] ?? null,
            'blood_type' => $validated['blood_type'] ?? null,
            'updated_by' => $request->user()->id,
        ]);
        $employee->save();

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'update',
            entityTable: 'employees',
            entityId: $employee->id,
            oldValues: $old,
            newValues: ['full_name' => $employee->full_name, 'marital_status_id' => $employee->marital_status_id],
            request: $request,
        );

        return back()->with('success', 'Profil identitas karyawan berhasil diperbarui.');
    }

    /**
     * Decrypts a specific PII attribute on demand (requires `employee.pii.view`)
     * and records an immutable `access_logs` entry for UU PDP compliance.
     */
    public function revealPii(Request $request, Employee $employee, string $field, ?int $recordId = null): JsonResponse
    {
        $companyId = $employee->employmentPeriods()->orderByDesc('id')->value('company_id');

        $value = match ($field) {
            'nik' => $this->piiCipher->decrypt($employee->nik_encrypted),
            'npwp' => (function () use ($employee, $recordId): ?string {
                $profile = $employee->taxProfiles()->findOrFail($recordId);

                return $profile->npwp_encrypted ? $this->piiCipher->decrypt($profile->npwp_encrypted) : null;
            })(),
            'bpjs' => (function () use ($employee, $recordId): string {
                $bpjs = $employee->bpjsRecords()->findOrFail($recordId);

                return $this->piiCipher->decrypt($bpjs->card_number_encrypted);
            })(),
            'bank' => (function () use ($employee, $recordId): string {
                $bank = $employee->bankAccounts()->findOrFail($recordId);

                return $this->piiCipher->decrypt($bank->account_number_encrypted);
            })(),
            default => abort(404),
        };

        $this->securityLogger->logAccess(
            userId: $request->user()->id,
            resourceType: 'employee_'.$field,
            resourceId: $recordId ?? $employee->id,
            action: 'reveal_pii',
            companyId: $companyId,
            request: $request,
        );

        return response()->json(['value' => $value]);
    }

    private function assertOrgBelongsToCompany(int $companyId, int $branchId, int $departmentId, int $positionId): void
    {
        $branch = Branch::query()->find($branchId);
        if ($branch === null || (int) $branch->company_id !== $companyId) {
            throw ValidationException::withMessages(['branch_id' => 'Cabang bukan milik perusahaan yang dipilih.']);
        }

        $dept = Department::query()->find($departmentId);
        if ($dept === null || (int) $dept->company_id !== $companyId) {
            throw ValidationException::withMessages(['department_id' => 'Departemen bukan milik perusahaan yang dipilih.']);
        }

        $pos = Position::query()->find($positionId);
        if ($pos === null || (int) $pos->company_id !== $companyId || (int) $pos->department_id !== $departmentId) {
            throw ValidationException::withMessages(['position_id' => 'Jabatan tidak sesuai dengan perusahaan/departemen yang dipilih.']);
        }
    }
}
