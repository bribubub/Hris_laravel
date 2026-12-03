<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BusinessTrip;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\HrRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveBalanceTransaction;
use App\Models\LeaveType;
use App\Models\LookupValue;
use App\Models\OvertimeRecord;
use App\Models\Position;
use App\Models\ReimbursementBalance;
use App\Models\ReimbursementType;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WorkSystem;
use App\Services\Security\PiiCipher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class ModuleSixToEightTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'm678-admin@hris.local',
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        $this->actingAs($user);

        return $user;
    }

    private function createEmployeeWithRegShift(string $empNum, string $nik): EmploymentPeriod
    {
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->firstOrFail();
        $pos = Position::query()->where('company_id', $company->id)->where('department_id', $dept->id)->firstOrFail();
        $activeStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');

        $packed = app(PiiCipher::class)->pack($nik);
        $emp = Employee::query()->create([
            'full_name' => 'Test Workflow '.$empNum,
            'nik_encrypted' => $packed['encrypted'],
            'nik_hash' => $packed['hash'],
            'nik_last4' => $packed['last4'],
        ]);

        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $emp->id,
            'employee_number' => $empNum,
            'hire_date' => '2026-01-01',
            'employment_status_id' => $activeStatusId,
        ]);

        EmployeeAssignment::query()->create([
            'employment_period_id' => $period->id,
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        $ws5d = WorkSystem::query()->where('code', 'WS-5D')->firstOrFail();
        $regShift = Shift::query()->where('code', 'REG-0817')->firstOrFail();
        EmployeeShift::query()->create([
            'employment_period_id' => $period->id,
            'work_system_id' => $ws5d->id,
            'shift_id' => $regShift->id,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        return $period;
    }

    public function test_hourly_leave_break_exclusion_fifo_buckets_hard_limit_override_and_reject_release(): void
    {
        $this->actingAsAdmin();
        $period = $this->createEmployeeWithRegShift('WF-LV-01', '3174010101900101');

        $annualType = LeaveType::query()->where('code', 'ANNUAL')->firstOrFail();
        $shortLeaveType = LeaveType::query()->where('code', 'SHORT_LEAVE')->firstOrFail();

        $this->get('/requests')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Requests/Index'));

        // Allocate 2 buckets: 2025 carry-over (180m expiring sooner) & 2026 current year (5760m)
        $this->post('/requests/leave-balances', [
            'employment_period_id' => $period->id,
            'leave_type_id' => $annualType->id,
            'period_year' => 2025,
            'entitled_minutes' => 0,
            'carried_over_minutes' => 180,
            'valid_from' => '2026-01-01',
            'expires_at' => '2026-12-31',
        ])->assertRedirect();

        $this->post('/requests/leave-balances', [
            'employment_period_id' => $period->id,
            'leave_type_id' => $annualType->id,
            'period_year' => 2026,
            'entitled_minutes' => 5760,
            'carried_over_minutes' => 0,
            'valid_from' => '2026-01-01',
            'expires_at' => '2027-06-30',
        ])->assertRedirect();

        // Submit Hourly Leave 10:00-15:00 across 12:00-13:00 break -> net 240 minutes!
        $this->post('/requests/leave', [
            'employment_period_id' => $period->id,
            'leave_type_id' => $shortLeaveType->id,
            'start_date' => '2026-12-03',
            'end_date' => '2026-12-03',
            'is_partial_day' => true,
            'start_time' => '10:00',
            'end_time' => '15:00',
            'reason' => 'Kontrol dokter',
        ])->assertRedirect();

        $req1 = HrRequest::query()
            ->with('leaveRequest.days')
            ->where('employment_period_id', $period->id)
            ->firstOrFail();

        $this->assertSame(240, $req1->leaveRequest->total_minutes);
        $this->assertSame(60, $req1->leaveRequest->days->first()->excluded_break_minutes);

        // Verify FIFO reservation: 180m from 2025 bucket FIRST + 60m from 2026 bucket
        $b2025 = LeaveBalance::query()->where('employment_period_id', $period->id)->where('period_year', 2025)->firstOrFail();
        $b2026 = LeaveBalance::query()->where('employment_period_id', $period->id)->where('period_year', 2026)->firstOrFail();
        $this->assertSame(0, $b2025->balance_minutes);
        $this->assertSame(180, $b2025->reserved_minutes);
        $this->assertSame(5700, $b2026->balance_minutes);
        $this->assertSame(60, $b2026->reserved_minutes);

        // Approve request 1 -> reserved converts to used
        $this->patch("/requests/{$req1->public_id}/decide", [
            'decision' => 'approved',
            'comment' => 'Disetujui',
        ])->assertRedirect();

        $b2025->refresh();
        $b2026->refresh();
        $this->assertSame(0, $b2025->reserved_minutes);
        $this->assertSame(180, $b2025->used_minutes);
        $this->assertSame(0, $b2026->reserved_minutes);
        $this->assertSame(60, $b2026->used_minutes);

        // Submit second hourly leave of 300m in same month (240 + 300 = 540m > 480m hard limit)
        // Without override_reason -> blocked!
        $this->post('/requests/leave', [
            'employment_period_id' => $period->id,
            'leave_type_id' => $shortLeaveType->id,
            'start_date' => '2026-12-04',
            'end_date' => '2026-12-04',
            'is_partial_day' => true,
            'start_time' => '09:00',
            'end_time' => '15:00', // 360 - 60 break = 300m
            'reason' => 'Urusan keluarga mendesak',
        ])->assertSessionHasErrors('override_reason');

        // With override_reason -> accepted as hard breach
        $this->post('/requests/leave', [
            'employment_period_id' => $period->id,
            'leave_type_id' => $shortLeaveType->id,
            'start_date' => '2026-12-04',
            'end_date' => '2026-12-04',
            'is_partial_day' => true,
            'start_time' => '09:00',
            'end_time' => '15:00',
            'reason' => 'Urusan keluarga mendesak',
            'override_reason' => 'Disetujui khusus oleh HR Director',
        ])->assertRedirect();

        $req2 = HrRequest::query()
            ->with('leaveRequest')
            ->where('employment_period_id', $period->id)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame('hard', $req2->leaveRequest->limit_breach_level);
        $this->assertSame(5400, $b2026->fresh()->balance_minutes);
        $this->assertSame(300, $b2026->fresh()->reserved_minutes);

        // Reject req2 -> full 300m released back to 2026 bucket
        $this->patch("/requests/{$req2->public_id}/decide", [
            'decision' => 'rejected',
            'comment' => 'Ditolak sementara',
        ])->assertRedirect();

        $this->assertSame(5700, $b2026->fresh()->balance_minutes);
        $this->assertSame(0, $b2026->fresh()->reserved_minutes);

        // Immutable ledger check
        $tx = LeaveBalanceTransaction::query()->firstOrFail();
        $this->expectException(LogicException::class);
        $tx->update(['delta_minutes' => 999]);
    }

    public function test_overtime_pp35_calculation_reimbursement_ledger_shift_change_and_business_trip(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();
        $period = $this->createEmployeeWithRegShift('WF-OT-01', '3174010101900102');

        // 1. Overtime 3 hours on a weekday (2026-12-02 = Wednesday, WORKDAY)
        $this->post('/requests/overtime', [
            'employment_period_id' => $period->id,
            'work_date' => '2026-12-02',
            'start_time' => '17:00',
            'end_time' => '20:00',
            'reason' => 'Deploy rilis produksi',
        ])->assertRedirect();

        $otReq = HrRequest::query()->where('employment_period_id', $period->id)->where('request_type_code', 'OVERTIME')->firstOrFail();

        // Approve with fixed wage 17,300,000 => hourly = 100,000 => 1.5x + 2.0x + 2.0x = 550,000
        $this->patch("/requests/{$otReq->public_id}/decide", [
            'decision' => 'approved',
            'monthly_wage_override' => 17300000,
        ])->assertRedirect();

        $otRecord = OvertimeRecord::query()->where('overtime_request_id', $otReq->id)->firstOrFail();
        $this->assertSame(100000.0, $otRecord->hourly_wage_snapshot);
        $this->assertSame(550000.0, $otRecord->calculated_amount);

        // 2. Reimbursement policy cap check & partial approval refund
        $medicalType = ReimbursementType::query()->where('code', 'MEDICAL')->firstOrFail();
        $fakeReceipt = UploadedFile::fake()->create('struk-klinik.pdf', 30, 'application/pdf');

        // Exceeds max_per_claim_amount (1,500,000) -> blocked
        $this->post('/requests/reimbursement', [
            'employment_period_id' => $period->id,
            'reimbursement_type_id' => $medicalType->id,
            'items' => [[
                'expense_date' => '2026-12-02',
                'merchant_name' => 'RS Medika',
                'description' => 'Rawat jalan',
                'claimed_amount' => 2000000,
            ]],
        ])->assertSessionHasErrors('items');

        // Valid claim 600,000 with private receipt
        $this->post('/requests/reimbursement', [
            'employment_period_id' => $period->id,
            'reimbursement_type_id' => $medicalType->id,
            'items' => [[
                'expense_date' => '2026-12-02',
                'merchant_name' => 'Klinik Sehat',
                'description' => 'Konsultasi & obat',
                'claimed_amount' => 600000,
                'receipt' => $fakeReceipt,
            ]],
        ])->assertRedirect();

        $reimbReq = HrRequest::query()->where('employment_period_id', $period->id)->where('request_type_code', 'REIMBURSEMENT')->firstOrFail();
        $reimbBal = ReimbursementBalance::query()->where('employment_period_id', $period->id)->where('reimbursement_type_id', $medicalType->id)->firstOrFail();
        $this->assertSame(4400000.0, $reimbBal->remaining_amount);
        $this->assertSame(600000.0, $reimbBal->reserved_amount);

        // Approve partial 500,000 -> refunds 100,000 back to remaining
        $this->patch("/requests/{$reimbReq->public_id}/decide", [
            'decision' => 'approved',
            'approved_amount' => 500000,
        ])->assertRedirect();

        $reimbBal->refresh();
        $this->assertSame(4500000.0, $reimbBal->remaining_amount);
        $this->assertSame(500000.0, $reimbBal->used_amount);
        $this->assertSame(0.0, $reimbBal->reserved_amount);

        // 3. Shift Change approval automatically upserts shift_rosters
        $nightShift = Shift::query()->where('code', 'NIGHT-2206')->firstOrFail();
        $this->post('/requests/shift-change', [
            'employment_period_id' => $period->id,
            'work_date' => '2026-12-10',
            'to_shift_id' => $nightShift->id,
            'reason' => 'Maintenance malam',
        ])->assertRedirect();

        $scReq = HrRequest::query()->where('employment_period_id', $period->id)->where('request_type_code', 'SHIFT_CHANGE')->firstOrFail();
        $this->patch("/requests/{$scReq->public_id}/decide", ['decision' => 'approved'])->assertRedirect();

        $this->assertTrue(
            ShiftRoster::query()
                ->where('employment_period_id', $period->id)
                ->whereDate('work_date', '2026-12-10')
                ->where('shift_id', $nightShift->id)
                ->exists()
        );

        // 4. Business Trip approval creates business_trips with 3-day domestic per diem snapshot (3 * 350,000 = 1,050,000)
        $this->post('/requests/business-trip', [
            'employment_period_id' => $period->id,
            'trip_zone' => 'domestic',
            'destination' => 'Surabaya',
            'purpose' => 'Audit cabang',
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-16',
            'requested_cash_advance' => 500000,
        ])->assertRedirect();

        $btReq = HrRequest::query()->where('employment_period_id', $period->id)->where('request_type_code', 'BUSINESS_TRIP')->firstOrFail();
        $this->patch("/requests/{$btReq->public_id}/decide", ['decision' => 'approved'])->assertRedirect();

        $trip = BusinessTrip::query()->where('business_trip_request_id', $btReq->id)->firstOrFail();
        $this->assertSame(1050000.0, $trip->per_diem_snapshot_total);
        $this->assertSame(500000.0, $trip->cash_advance_amount);
    }
}
