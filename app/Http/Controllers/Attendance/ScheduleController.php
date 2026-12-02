<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Models\WorkSystem;
use App\Services\Security\SecurityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    public function __construct(
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function storeWorkSystem(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('work_systems', 'code')->where('company_id', $companyId),
            ],
            'name' => ['required', 'string', 'max:120'],
            'weekly_working_minutes' => ['required', 'integer', 'min:60', 'max:6000'],
            'is_mon' => ['boolean'],
            'is_tue' => ['boolean'],
            'is_wed' => ['boolean'],
            'is_thu' => ['boolean'],
            'is_fri' => ['boolean'],
            'is_sat' => ['boolean'],
            'is_sun' => ['boolean'],
        ]);

        $ws = WorkSystem::query()->create([
            'company_id' => $companyId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'weekly_working_minutes' => (int) $validated['weekly_working_minutes'],
            'is_mon' => (bool) ($validated['is_mon'] ?? true),
            'is_tue' => (bool) ($validated['is_tue'] ?? true),
            'is_wed' => (bool) ($validated['is_wed'] ?? true),
            'is_thu' => (bool) ($validated['is_thu'] ?? true),
            'is_fri' => (bool) ($validated['is_fri'] ?? true),
            'is_sat' => (bool) ($validated['is_sat'] ?? false),
            'is_sun' => (bool) ($validated['is_sun'] ?? false),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'work_systems', $ws->id, newValues: $ws->toArray(), companyId: $companyId, request: $request);

        return back()->with('success', "Pola kerja {$ws->name} berhasil ditambahkan.");
    }

    public function storeShift(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'code' => [
                'required',
                'string',
                'max:30',
                Rule::unique('shifts', 'code')->where('company_id', $companyId),
            ],
            'name' => ['required', 'string', 'max:120'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'break_start_time' => ['nullable', 'date_format:H:i'],
            'break_end_time' => ['nullable', 'date_format:H:i'],
            'working_minutes' => ['required', 'integer', 'min:60', 'max:1440'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'is_overnight' => ['boolean'],
            'is_flexible' => ['boolean'],
        ]);

        $shift = Shift::query()->create([
            'company_id' => $companyId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'break_start_time' => ! empty($validated['break_start_time']) ? $validated['break_start_time'].':00' : null,
            'break_end_time' => ! empty($validated['break_end_time']) ? $validated['break_end_time'].':00' : null,
            'working_minutes' => (int) $validated['working_minutes'],
            'grace_minutes' => (int) $validated['grace_minutes'],
            'is_overnight' => (bool) ($validated['is_overnight'] ?? false),
            'is_flexible' => (bool) ($validated['is_flexible'] ?? false),
            'is_active' => true,
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'shifts', $shift->id, newValues: $shift->toArray(), companyId: $companyId, request: $request);

        return back()->with('success', "Shift {$shift->name} berhasil ditambahkan.");
    }

    public function assignEmployeeShift(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'work_system_id' => ['required', 'integer', 'exists:work_systems,id'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'effective_from' => ['required', 'date'],
        ]);

        $period = EmploymentPeriod::query()->findOrFail((int) $validated['employment_period_id']);
        $ws = WorkSystem::query()->findOrFail((int) $validated['work_system_id']);
        $shift = Shift::query()->findOrFail((int) $validated['shift_id']);

        if ((int) $ws->company_id !== (int) $period->company_id || (int) $shift->company_id !== (int) $period->company_id) {
            throw ValidationException::withMessages([
                'shift_id' => 'Work system dan shift harus berasal dari perusahaan yang sama dengan karyawan.',
            ]);
        }

        $newStart = Carbon::parse($validated['effective_from']);
        $currentActive = EmployeeShift::query()
            ->where('employment_period_id', $period->id)
            ->whereNull('effective_to')
            ->first();

        if ($currentActive !== null && $newStart->lte($currentActive->effective_from)) {
            throw ValidationException::withMessages([
                'effective_from' => 'Tanggal efektif harus setelah jadwal aktif saat ini ('.$currentActive->effective_from->toDateString().').',
            ]);
        }

        $empShift = DB::transaction(function () use ($period, $ws, $shift, $currentActive, $newStart): EmployeeShift {
            if ($currentActive !== null) {
                $currentActive->effective_to = $newStart->copy()->subDay()->toDateString();
                $currentActive->save();
            }

            return EmployeeShift::query()->create([
                'employment_period_id' => $period->id,
                'work_system_id' => $ws->id,
                'shift_id' => $shift->id,
                'effective_from' => $newStart->toDateString(),
                'effective_to' => null,
            ]);
        });

        $this->securityLogger->logAudit($request->user()->id, 'assign_shift', 'employee_shifts', $empShift->id, newValues: $empShift->toArray(), companyId: $period->company_id, request: $request);

        return back()->with('success', "Shift rutin {$shift->code} berhasil ditetapkan untuk {$period->employee_number}.");
    }

    public function storeRoster(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employment_period_id' => ['required', 'integer', 'exists:employment_periods,id'],
            'work_date' => ['required', 'date'],
            'is_day_off' => ['boolean'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $isDayOff = (bool) ($validated['is_day_off'] ?? false);
        if (! $isDayOff && empty($validated['shift_id'])) {
            throw ValidationException::withMessages([
                'shift_id' => 'Shift wajib dipilih apabila bukan hari libur (Day Off).',
            ]);
        }

        $period = EmploymentPeriod::query()->findOrFail((int) $validated['employment_period_id']);

        if (! $isDayOff) {
            $shift = Shift::query()->findOrFail((int) $validated['shift_id']);
            if ((int) $shift->company_id !== (int) $period->company_id) {
                throw ValidationException::withMessages([
                    'shift_id' => 'Shift roster harus berasal dari perusahaan yang sama.',
                ]);
            }
        }

        $roster = ShiftRoster::query()->updateOrCreate(
            [
                'employment_period_id' => $period->id,
                'work_date' => $validated['work_date'],
            ],
            [
                'shift_id' => $isDayOff ? null : (int) $validated['shift_id'],
                'is_day_off' => $isDayOff,
                'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
                'created_by' => $request->user()->id,
            ]
        );

        $this->securityLogger->logAudit($request->user()->id, 'upsert_roster', 'shift_rosters', $roster->id, newValues: $roster->toArray(), companyId: $period->company_id, request: $request);

        return back()->with('success', "Roster harian {$validated['work_date']} berhasil disimpan (menimpa jadwal rutin).");
    }

    public function destroyRoster(Request $request, ShiftRoster $roster): RedirectResponse
    {
        $id = $roster->id;
        $roster->delete();
        $this->securityLogger->logAudit($request->user()->id, 'delete', 'shift_rosters', $id, request: $request);

        return back()->with('success', 'Roster harian dihapus.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $companyId = (int) $request->input('company_id');
        $branchId = $request->input('branch_id') ? (int) $request->input('branch_id') : null;

        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'holiday_date' => [
                'required',
                'date',
                Rule::unique('holidays', 'holiday_date')
                    ->where('company_id', $companyId)
                    ->where('scope_branch_id', $branchId ?? 0),
            ],
            'name' => ['required', 'string', 'max:150'],
            'is_national' => ['boolean'],
            'is_mass_leave' => ['boolean'],
        ]);

        if ($branchId !== null) {
            $branch = Branch::query()->find($branchId);
            if ($branch === null || (int) $branch->company_id !== $companyId) {
                throw ValidationException::withMessages(['branch_id' => 'Cabang bukan milik perusahaan yang dipilih.']);
            }
        }

        $holiday = Holiday::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'holiday_date' => $validated['holiday_date'],
            'name' => trim($validated['name']),
            'is_national' => (bool) ($validated['is_national'] ?? ($branchId === null)),
            'is_mass_leave' => (bool) ($validated['is_mass_leave'] ?? false),
        ]);

        $this->securityLogger->logAudit($request->user()->id, 'create', 'holidays', $holiday->id, newValues: $holiday->toArray(), companyId: $companyId, request: $request);

        return back()->with('success', "Hari libur {$holiday->name} berhasil ditambahkan.");
    }

    public function destroyHoliday(Request $request, Holiday $holiday): RedirectResponse
    {
        $id = $holiday->id;
        $companyId = $holiday->company_id;
        $holiday->delete();
        $this->securityLogger->logAudit($request->user()->id, 'delete', 'holidays', $id, companyId: $companyId, request: $request);

        return back()->with('success', 'Hari libur dihapus.');
    }
}
