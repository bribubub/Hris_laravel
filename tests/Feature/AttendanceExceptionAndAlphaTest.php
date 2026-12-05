<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceFlag;
use App\Models\Branch;
use App\Models\BusinessTrip;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeTaxProfile;
use App\Models\EmploymentPeriod;
use App\Models\Holiday;
use App\Models\HrRequest;
use App\Models\LookupValue;
use App\Models\Notification;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Position;
use App\Models\PtkpValue;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceExceptionAndAlphaTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'att-alpha-admin@hris.local',
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        $this->actingAs($user);

        return $user;
    }

    private function createEmployeeWithPeriod(
        string $empNum,
        string $nik,
        string $hireDate = '2026-10-01',
        bool $withUser = false
    ): array {
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->firstOrFail();
        $pos = Position::query()->where('company_id', $company->id)->where('department_id', $dept->id)->firstOrFail();
        $activeStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');
        $tk0StatusId = PtkpValue::query()->where('code', 'TK/0')->value('ptkp_status_id');

        $packed = app(\App\Services\Security\PiiCipher::class)->pack($nik);
        $emp = Employee::query()->create([
            'full_name' => 'Test Alpha '.$empNum,
            'nik_encrypted' => $packed['encrypted'],
            'nik_hash' => $packed['hash'],
            'nik_last4' => $packed['last4'],
        ]);

        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $emp->id,
            'employee_number' => $empNum,
            'hire_date' => $hireDate,
            'employment_status_id' => $activeStatusId,
        ]);

        EmployeeAssignment::query()->create([
            'employment_period_id' => $period->id,
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'effective_from' => $hireDate,
            'effective_to' => null,
        ]);

        EmployeeTaxProfile::query()->create([
            'employee_id' => $emp->id,
            'ptkp_status_id' => $tk0StatusId,
            'tax_method' => 'gross',
            'effective_from' => $hireDate,
        ]);

        $empUser = null;
        if ($withUser) {
            $empUser = User::query()->create([
                'employee_id' => $emp->id,
                'email' => strtolower($empNum).'@hris.local',
                'password_hash' => Hash::make('StrongEmp#2026!'),
                'status' => User::STATUS_ACTIVE,
                'must_change_password' => false,
            ]);
            $empRoleId = Role::query()->where('code', 'EMPLOYEE')->value('id');
            UserRole::query()->create(['user_id' => $empUser->id, 'role_id' => $empRoleId]);
        }

        return [$company, $branch, $period, $empUser];
    }

    public function test_missing_clock_out_auto_flags_notifies_and_resolves_via_attendance_correction(): void
    {
        $admin = $this->actingAsAdmin();
        [, , $period, $empUser] = $this->createEmployeeWithPeriod('ALPHA-MCO-01', '3174010101900101', '2026-10-01', true);

        $shift = Shift::query()->where('code', 'REG-0817')->firstOrFail();
        $officeTypeId = LookupValue::query()->where('category', 'attendance_type')->where('code', 'OFFICE')->value('id');

        $pastDate = Carbon::now('Asia/Jakarta')->subDays(2)->toDateString();
        $clockInUtc = Carbon::parse("{$pastDate} 08:05:00", 'Asia/Jakarta')->setTimezone('UTC');

        $att = Attendance::query()->create([
            'employment_period_id' => $period->id,
            'work_date' => $pastDate,
            'shift_id' => $shift->id,
            'attendance_type_id' => $officeTypeId,
            'clock_in_at' => $clockInUtc,
            'clock_out_at' => null,
            'is_offsite_in' => false,
            'is_offsite_out' => false,
            'late_minutes' => 0,
            'early_out_minutes' => 0,
            'worked_minutes' => 0,
            'approval_status' => Attendance::STATUS_AUTO_APPROVED,
        ]);

        // 1. Run automatic missing clock-out detector via Artisan command
        $this->artisan('attendance:flag-missing-clockout')->assertExitCode(0);

        $flag = AttendanceFlag::query()
            ->where('attendance_id', $att->id)
            ->where('flag_code', AttendanceFlag::FLAG_MISSING_CLOCK_OUT)
            ->first();
        $this->assertNotNull($flag);
        $this->assertFalse($flag->is_resolved);

        // Employee receives in-app notification
        $this->assertTrue(
            Notification::query()
                ->where('user_id', $empUser->id)
                ->where('category', 'attendance_missing_clockout')
                ->exists()
        );

        // 2. Employee submits Attendance Correction (missing_out)
        $this->actingAs($empUser);
        $this->post('/requests/attendance-correction', [
            'work_date' => $pastDate,
            'correction_mode' => 'missing_out',
            'requested_clock_out_time' => '17:00',
            'reason' => 'Lupa klik clock-out saat pulang kantor',
        ])->assertRedirect();

        $corrReq = HrRequest::query()
            ->where('employment_period_id', $period->id)
            ->where('request_type_code', 'ATTENDANCE_CORRECTION')
            ->firstOrFail();

        // 3. HR approves correction -> updates attendance, logs adjustment & resolves MISSING_CLOCK_OUT flag
        $this->actingAs($admin);
        $this->patch("/requests/{$corrReq->public_id}/decide", [
            'decision' => 'approved',
        ])->assertRedirect();

        $att->refresh();
        $this->assertNotNull($att->clock_out_at);
        $this->assertGreaterThan(400, $att->worked_minutes);
        $this->assertTrue($flag->fresh()->is_resolved);
        $this->assertTrue(
            AttendanceAdjustment::query()
                ->where('attendance_id', $att->id)
                ->where('correction_request_id', $corrReq->id)
                ->exists()
        );
    }

    public function test_manual_hr_entry_correction_for_missed_clock_in_and_automatic_1_21_alpha_payroll_deduction(): void
    {
        $this->actingAsAdmin();
        [$company, $branch, $period] = $this->createEmployeeWithPeriod('ALPHA-PAY-01', '3174010101900102', '2026-10-01');

        $officeTypeId = LookupValue::query()->where('category', 'attendance_type')->where('code', 'OFFICE')->value('id');
        $basicId = SalaryComponent::query()->where('company_id', $company->id)->where('code', 'BASIC')->value('id');

        // Salary = 10,500,000 => 1/21 = 500,000 per Alpha day
        $this->post('/payroll/salary-packages', [
            'employment_period_id' => $period->id,
            'effective_from' => '2026-10-01',
            'components' => [
                ['salary_component_id' => $basicId, 'amount' => 10500000],
            ],
        ])->assertRedirect();

        // Cutoff: Mon 2026-11-02 .. Fri 2026-11-06 (5 past weekdays)
        // Day 1 (2026-11-02): HR Manual Attendance Entry
        $this->post('/attendance/manual', [
            'employment_period_id' => $period->id,
            'work_date' => '2026-11-02',
            'attendance_type_id' => $officeTypeId,
            'clock_in_time' => '08:00',
            'clock_out_time' => '17:00',
            'reason' => 'Hadir penuh, sistem error saat pagi',
        ])->assertRedirect();

        $manualAtt = Attendance::query()
            ->where('employment_period_id', $period->id)
            ->whereDate('work_date', '2026-11-02')
            ->firstOrFail();
        $this->assertSame(480, $manualAtt->worked_minutes);

        // Day 2 (2026-11-03): Holiday -> MUST NOT count as Alpha
        Holiday::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'holiday_date' => '2026-11-03',
            'name' => 'Libur Uji Alpha',
            'is_national' => false,
            'is_mass_leave' => false,
        ]);

        // Day 3 (2026-11-04): Approved Business Trip via real workflow -> MUST NOT count as Alpha
        $this->post('/requests/business-trip', [
            'employment_period_id' => $period->id,
            'trip_zone' => 'domestic',
            'destination' => 'Surabaya',
            'start_date' => '2026-11-04',
            'end_date' => '2026-11-04',
            'purpose' => 'Kunjungan klien uji Alpha',
        ])->assertRedirect();

        $tripReq = HrRequest::query()
            ->where('employment_period_id', $period->id)
            ->where('request_type_code', 'BUSINESS_TRIP')
            ->firstOrFail();

        $this->patch("/requests/{$tripReq->public_id}/decide", [
            'decision' => 'approved',
        ])->assertRedirect();

        // Days 4 & 5 (2026-11-05 & 2026-11-06): Unexcused absent -> 2 Alpha days => 2 * 500,000 = 1,000,000 deduction
        $this->post('/payroll/periods', [
            'company_id' => $company->id,
            'period_year' => 2026,
            'period_month' => 11,
            'attendance_start_date' => '2026-11-02',
            'attendance_end_date' => '2026-11-06',
        ])->assertRedirect();

        $payPeriod = PayrollPeriod::query()->where('company_id', $company->id)->where('period_year', 2026)->where('period_month', 11)->firstOrFail();

        $this->post('/payroll/runs', [
            'payroll_period_id' => $payPeriod->id,
            'run_code' => 'REG-202611-ALPHA',
            'run_type' => 'regular',
            'pay_date' => '2026-11-25',
        ])->assertRedirect();

        $run = PayrollRun::query()->where('run_code', 'REG-202611-ALPHA')->firstOrFail();
        $this->post("/payroll/runs/{$run->public_id}/calculate")->assertRedirect();

        $slip1 = Payslip::query()->with('items')->where('payroll_run_id', $run->id)->where('employment_period_id', $period->id)->firstOrFail();
        $alphaItem1 = $slip1->items->firstWhere('item_code', 'DED_ALPHA');
        $this->assertNotNull($alphaItem1);
        $this->assertSame(2.0, (float) $alphaItem1->quantity);
        $this->assertSame(500000.0, (float) $alphaItem1->rate_snapshot);
        $this->assertSame(1000000.0, (float) $alphaItem1->amount);

        // Now submit & approve Attendance Correction (both) for Day 4 (2026-11-05)
        $this->post('/requests/attendance-correction', [
            'employment_period_id' => $period->id,
            'work_date' => '2026-11-05',
            'correction_mode' => 'both',
            'requested_clock_in_time' => '08:00',
            'requested_clock_out_time' => '17:00',
            'reason' => 'Lupa clock-in dan clock-out karena rapat lapangan',
        ])->assertRedirect();

        $corrReq = HrRequest::query()
            ->where('employment_period_id', $period->id)
            ->where('request_type_code', 'ATTENDANCE_CORRECTION')
            ->firstOrFail();

        $this->patch("/requests/{$corrReq->public_id}/decide", [
            'decision' => 'approved',
        ])->assertRedirect();

        // Attendance record auto-created for 2026-11-05
        $this->assertTrue(
            Attendance::query()
                ->where('employment_period_id', $period->id)
                ->whereDate('work_date', '2026-11-05')
                ->exists()
        );

        // Recalculate draft run -> Alpha drops from 2 days (1,000,000) to 1 day (500,000)
        $this->post("/payroll/runs/{$run->public_id}/calculate")->assertRedirect();

        $slip2 = Payslip::query()->with('items')->where('payroll_run_id', $run->id)->where('employment_period_id', $period->id)->firstOrFail();
        $alphaItem2 = $slip2->items->firstWhere('item_code', 'DED_ALPHA');
        $this->assertNotNull($alphaItem2);
        $this->assertSame(1.0, (float) $alphaItem2->quantity);
        $this->assertSame(500000.0, (float) $alphaItem2->amount);
    }
}
