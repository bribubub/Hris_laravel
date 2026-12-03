<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Contract;
use App\Models\Department;
use App\Models\DisciplinaryAction;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmploymentPeriod;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\Termination;
use App\Models\User;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Handles all employment_period_id-bound lifecycle operations:
 * Rehire, Period Termination/Close, Effective-Dated Assignments (Mutasi/Promosi),
 * Contracts, and Disciplinary Actions (SP1-SP3/Skorsing).
 */
class EmployeeLifecycleController extends Controller
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
        private readonly PrivateFileService $fileService,
    ) {}

    public function rehire(Request $request, Employee $employee): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');

        $validated = $request->validate([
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
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'position_id' => ['required', 'integer', 'exists:positions,id'],
            'manager_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
        ]);

        // Enforce one active period per (company_id, employee_id)
        $hasActiveInCompany = $employee->employmentPeriods()
            ->where('company_id', $companyId)
            ->whereNull('termination_date')
            ->exists();

        if ($hasActiveInCompany) {
            throw ValidationException::withMessages([
                'company_id' => 'Karyawan ini masih memiliki masa kerja aktif di perusahaan tersebut. Akhiri masa kerja lama terlebih dahulu sebelum Rehire.',
            ]);
        }

        $this->assertOrgBelongsToCompany(
            $companyId,
            (int) $validated['branch_id'],
            (int) $validated['department_id'],
            (int) $validated['position_id']
        );

        $previousPeriod = $employee->employmentPeriods()
            ->whereNotNull('termination_date')
            ->orderByDesc('termination_date')
            ->first();

        // Enforce rehire eligibility recorded during offboarding
        $ineligibleTermination = Termination::query()
            ->whereIn('employment_period_id', $employee->employmentPeriods()->pluck('id'))
            ->where('is_eligible_for_rehire', false)
            ->exists();

        if ($ineligibleTermination) {
            throw ValidationException::withMessages([
                'company_id' => 'Karyawan ini tercatat tidak memenuhi syarat Rehire (is_eligible_for_rehire = false) pada riwayat terminasi sebelumnya.',
            ]);
        }

        $newPeriod = DB::transaction(function () use ($employee, $validated, $companyId, $previousPeriod): EmploymentPeriod {
            $period = EmploymentPeriod::query()->create([
                'company_id' => $companyId,
                'employee_id' => $employee->id,
                'employee_number' => strtoupper(trim($validated['employee_number'])),
                'hire_date' => $validated['hire_date'],
                'probation_end_date' => $validated['probation_end_date'] ?? null,
                'termination_date' => null,
                'employment_status_id' => (int) $validated['employment_status_id'],
                'is_rehire' => $previousPeriod !== null,
                'rehire_from_period_id' => $previousPeriod?->id,
            ]);

            EmployeeAssignment::query()->create([
                'employment_period_id' => $period->id,
                'branch_id' => (int) $validated['branch_id'],
                'department_id' => (int) $validated['department_id'],
                'position_id' => (int) $validated['position_id'],
                'manager_period_id' => $validated['manager_period_id'] ?? null,
                'effective_from' => $validated['hire_date'],
                'effective_to' => null,
                'assignment_reason' => $previousPeriod ? 'Rehire (Bergabung Kembali)' : 'Penempatan Multi-Company',
            ]);

            // Re-activate linked user account if it was previously inactive, forcing immediate password rotation
            $linkedUser = $employee->user;
            if ($linkedUser && $linkedUser->status === User::STATUS_INACTIVE) {
                $linkedUser->status = User::STATUS_ACTIVE;
                $linkedUser->must_change_password = true;
                $linkedUser->save();
            }

            return $period;
        });

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'rehire',
            entityTable: 'employment_periods',
            entityId: $newPeriod->id,
            newValues: [
                'employee_id' => $employee->id,
                'employee_number' => $newPeriod->employee_number,
                'is_rehire' => $newPeriod->is_rehire,
                'rehire_from_period_id' => $newPeriod->rehire_from_period_id,
            ],
            companyId: $companyId,
            request: $request,
        );

        return back()->with('success', "Masa kerja baru ({$newPeriod->employee_number}) berhasil dibuat.");
    }

    public function endPeriod(Request $request, EmploymentPeriod $period): RedirectResponse
    {
        if ($period->termination_date !== null) {
            return back()->with('error', 'Masa kerja ini sudah berakhir.');
        }

        $validated = $request->validate([
            'termination_date' => ['required', 'date', 'after_or_equal:'.$period->hire_date->toDateString()],
        ]);

        $terminatedStatusId = LookupValue::query()
            ->where('category', 'employment_status')
            ->where('code', 'TERMINATED')
            ->value('id');

        DB::transaction(function () use ($period, $validated, $terminatedStatusId): void {
            $termDate = $validated['termination_date'];

            $activeAssignment = $period->activeAssignment()->first();
            if ($activeAssignment !== null) {
                $effectiveTo = Carbon::parse($termDate)->lt($activeAssignment->effective_from)
                    ? $activeAssignment->effective_from->toDateString()
                    : $termDate;
                $activeAssignment->effective_to = $effectiveTo;
                $activeAssignment->save();
            }

            $period->termination_date = $termDate;
            if ($terminatedStatusId) {
                $period->employment_status_id = $terminatedStatusId;
            }
            $period->save();

            // If employee no longer has any active period, deactivate linked user account
            $stillActive = EmploymentPeriod::query()
                ->where('employee_id', $period->employee_id)
                ->whereNull('termination_date')
                ->exists();

            if (! $stillActive) {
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
        });

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'end_period',
            entityTable: 'employment_periods',
            entityId: $period->id,
            newValues: ['termination_date' => $validated['termination_date']],
            companyId: $period->company_id,
            request: $request,
        );

        return back()->with('success', "Masa kerja {$period->employee_number} telah diakhiri. Karyawan kini dapat di-Rehire jika bergabung kembali.");
    }

    /**
     * Effective-dated Mutasi / Promosi / Transfer.
     * Atomically closes previous active assignment before inserting new active row
     * to satisfy both `uq_emp_assign_single_active` and `trg_emp_assignments_no_overlap_bi`.
     */
    public function storeAssignment(Request $request, EmploymentPeriod $period): RedirectResponse
    {
        if ($period->termination_date !== null) {
            return back()->with('error', 'Tidak dapat menambah penempatan pada masa kerja yang sudah berakhir.');
        }

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'position_id' => ['required', 'integer', 'exists:positions,id'],
            'manager_period_id' => ['nullable', 'integer', 'exists:employment_periods,id'],
            'effective_from' => ['required', 'date', 'after_or_equal:'.$period->hire_date->toDateString()],
            'assignment_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($validated['manager_period_id']) && (int) $validated['manager_period_id'] === $period->id) {
            throw ValidationException::withMessages([
                'manager_period_id' => 'Karyawan tidak dapat menjadi atasan bagi dirinya sendiri.',
            ]);
        }

        $this->assertOrgBelongsToCompany(
            (int) $period->company_id,
            (int) $validated['branch_id'],
            (int) $validated['department_id'],
            (int) $validated['position_id']
        );

        $newStart = Carbon::parse($validated['effective_from']);

        $activeAssignment = $period->activeAssignment()->first();
        if ($activeAssignment !== null && $newStart->lte($activeAssignment->effective_from)) {
            throw ValidationException::withMessages([
                'effective_from' => 'Tanggal efektif baru harus setelah tanggal efektif penempatan aktif saat ini ('.$activeAssignment->effective_from->toDateString().').',
            ]);
        }

        $assignment = DB::transaction(function () use ($period, $activeAssignment, $validated, $newStart): EmployeeAssignment {
            if ($activeAssignment !== null) {
                $activeAssignment->effective_to = $newStart->copy()->subDay()->toDateString();
                $activeAssignment->save();
            }

            return EmployeeAssignment::query()->create([
                'employment_period_id' => $period->id,
                'branch_id' => (int) $validated['branch_id'],
                'department_id' => (int) $validated['department_id'],
                'position_id' => (int) $validated['position_id'],
                'manager_period_id' => $validated['manager_period_id'] ?? null,
                'effective_from' => $newStart->toDateString(),
                'effective_to' => null,
                'assignment_reason' => ! empty($validated['assignment_reason']) ? trim($validated['assignment_reason']) : 'Mutasi / Promosi',
            ]);
        });

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create_assignment',
            entityTable: 'employee_assignments',
            entityId: $assignment->id,
            newValues: $assignment->toArray(),
            companyId: $period->company_id,
            request: $request,
        );

        return back()->with('success', 'Penempatan baru (mutasi/promosi) berhasil dicatat.');
    }

    public function storeContract(Request $request, EmploymentPeriod $period): RedirectResponse
    {
        $validated = $request->validate([
            'contract_type_id' => ['required', 'integer', 'exists:lookup_values,id'],
            'contract_number' => ['required', 'string', 'max:80'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'signed_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $fileId = null;
        if ($request->hasFile('file')) {
            $stored = $this->fileService->store(
                file: $request->file('file'),
                category: 'contract',
                companyId: $period->company_id,
                uploadedBy: $request->user()->id,
                retentionMonths: 120,
            );
            $fileId = $stored->id;
        }

        $contract = Contract::query()->create([
            'employment_period_id' => $period->id,
            'contract_type_id' => (int) $validated['contract_type_id'],
            'contract_number' => trim($validated['contract_number']),
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'signed_at' => $validated['signed_at'] ?? null,
            'file_id' => $fileId,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'contracts',
            entityId: $contract->id,
            newValues: $contract->toArray(),
            companyId: $period->company_id,
            request: $request,
        );

        return back()->with('success', "Kontrak {$contract->contract_number} berhasil ditambahkan.");
    }

    public function storeDisciplinary(Request $request, EmploymentPeriod $period): RedirectResponse
    {
        $validated = $request->validate([
            'disciplinary_type_id' => ['required', 'integer', 'exists:lookup_values,id'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'effective_from' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'reason' => ['required', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $fileId = null;
        if ($request->hasFile('file')) {
            $stored = $this->fileService->store(
                file: $request->file('file'),
                category: 'disciplinary',
                companyId: $period->company_id,
                uploadedBy: $request->user()->id,
                retentionMonths: 60,
            );
            $fileId = $stored->id;
        }

        // Standard Indonesian labor law: SP valid for 6 months unless specified
        $validUntil = $validated['valid_until']
            ?? Carbon::parse($validated['effective_from'])->addMonths(6)->toDateString();

        $action = DisciplinaryAction::query()->create([
            'employment_period_id' => $period->id,
            'disciplinary_type_id' => (int) $validated['disciplinary_type_id'],
            'reference_number' => ! empty($validated['reference_number']) ? trim($validated['reference_number']) : null,
            'effective_from' => $validated['effective_from'],
            'valid_until' => $validUntil,
            'reason' => trim($validated['reason']),
            'issued_by' => $request->user()->id,
            'file_id' => $fileId,
        ]);

        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: 'create',
            entityTable: 'disciplinary_actions',
            entityId: $action->id,
            newValues: [
                'employment_period_id' => $period->id,
                'disciplinary_type_id' => $action->disciplinary_type_id,
                'effective_from' => $action->effective_from->toDateString(),
                'valid_until' => $action->valid_until?->toDateString(),
            ],
            companyId: $period->company_id,
            request: $request,
        );

        return back()->with('success', 'Catatan tindakan disipliner (SP) berhasil dicatat.');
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
