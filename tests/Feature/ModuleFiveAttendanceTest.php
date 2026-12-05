<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceFlag;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\Holiday;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WorkSystem;
use App\Services\Attendance\AttendanceService;
use App\Services\Security\PiiCipher;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleFiveAttendanceTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'm5-attendance-admin@hris.local',
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        $this->actingAs($user);

        return $user;
    }

    private function createActiveEmployeePeriod(string $empNum, string $nik): EmploymentPeriod
    {
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->firstOrFail();
        $pos = Position::query()->where('company_id', $company->id)->where('department_id', $dept->id)->firstOrFail();
        $activeStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');

        $packed = app(PiiCipher::class)->pack($nik);
        $emp = Employee::query()->create([
            'full_name' => 'Test Attendance '.$empNum,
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

        return $period;
    }

    public function test_attendance_service_metrics_overnight_shift_and_roster_priority(): void
    {
        $this->actingAsAdmin();
        $service = app(AttendanceService::class);
        $period = $this->createActiveEmployeePeriod('ATT-SVC-01', '3174010101900011');

        $regShift = Shift::query()->where('code', 'REG-0817')->firstOrFail();
        $nightShift = Shift::query()->where('code', 'NIGHT-2206')->firstOrFail();
        $ws5d = WorkSystem::query()->where('code', 'WS-5D')->firstOrFail();

        // Assign routine shift via endpoint
        $this->post('/attendance/employee-shifts', [
            'employment_period_id' => $period->id,
            'work_system_id' => $ws5d->id,
            'shift_id' => $regShift->id,
            'effective_from' => '2026-01-01',
        ])->assertRedirect();

        $resolvedNormal = $service->resolveScheduleForDate($period, '2026-12-02');
        $this->assertSame('employee_shift', $resolvedNormal['source']);
        $this->assertSame($regShift->id, $resolvedNormal['shift']->id);

        // Shift roster MUST override employee_shifts
        $this->post('/attendance/rosters', [
            'employment_period_id' => $period->id,
            'work_date' => '2026-12-02',
            'is_day_off' => false,
            'shift_id' => $nightShift->id,
            'notes' => 'Rotasi malam',
        ])->assertRedirect();

        $resolvedRoster = $service->resolveScheduleForDate($period, '2026-12-02');
        $this->assertSame('shift_roster', $resolvedRoster['source']);
        $this->assertSame($nightShift->id, $resolvedRoster['shift']->id);

        // Normal shift 08:30 -> 17:00 WIB (break 12:00-13:00): 30m late, 450m worked
        $inUtc = Carbon::parse('2026-12-02 08:30:00', 'Asia/Jakarta')->setTimezone('UTC');
        $outUtc = Carbon::parse('2026-12-02 17:00:00', 'Asia/Jakarta')->setTimezone('UTC');
        $m1 = $service->calculateMetrics($regShift, '2026-12-02', 'Asia/Jakarta', $inUtc, $outUtc);
        $this->assertSame(30, $m1['late_minutes']);
        $this->assertSame(0, $m1['early_out_minutes']);
        $this->assertSame(450, $m1['worked_minutes']);

        // Overnight shift 22:00 -> 06:00 next day WIB (break 02:00-03:00): 0 late, 420m worked
        $nInUtc = Carbon::parse('2026-12-02 22:00:00', 'Asia/Jakarta')->setTimezone('UTC');
        $nOutUtc = Carbon::parse('2026-12-03 06:00:00', 'Asia/Jakarta')->setTimezone('UTC');
        $m2 = $service->calculateMetrics($nightShift, '2026-12-02', 'Asia/Jakarta', $nInUtc, $nOutUtc);
        $this->assertSame(0, $m2['late_minutes']);
        $this->assertSame(0, $m2['early_out_minutes']);
        $this->assertSame(420, $m2['worked_minutes']);
    }

    public function test_web_clock_in_in_radius_and_clock_out_flow(): void
    {
        $this->actingAsAdmin();
        $period = $this->createActiveEmployeePeriod('ATT-WFO-01', '3174010101900012');
        $officeTypeId = LookupValue::query()->where('category', 'attendance_type')->where('code', 'OFFICE')->value('id');

        $this->get('/attendance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Index')
                ->has('shifts')
                ->has('workSystems')
                ->has('holidays')
                ->has('officeLocations')
                ->has('todayStatuses')
            );

        // Clock-in inside SCBD Tower A geofence (-6.2250138, 106.8095679, radius 150m)
        $this->post('/attendance/clock-in', [
            'employment_period_id' => $period->id,
            'attendance_type_id' => $officeTypeId,
            'latitude' => -6.2250138,
            'longitude' => 106.8095679,
        ])->assertRedirect();

        $att = Attendance::query()->where('employment_period_id', $period->id)->firstOrFail();
        $this->assertFalse($att->is_offsite_in);
        $this->assertLessThanOrEqual(5, $att->distance_in_meters);
        $this->assertSame(Attendance::STATUS_AUTO_APPROVED, $att->approval_status);
        $this->assertNotNull($att->matched_office_in_id);

        // Clock-out inside geofence
        $this->post("/attendance/{$att->id}/clock-out", [
            'latitude' => -6.2250138,
            'longitude' => 106.8095679,
        ])->assertRedirect();

        $att->refresh();
        $this->assertNotNull($att->clock_out_at);
        $this->assertFalse($att->is_offsite_out);
    }

    public function test_offsite_clock_in_requires_selfie_creates_flag_and_supports_adjustment_and_resolve(): void
    {
        Storage::fake('local');

        $this->actingAsAdmin();
        $period = $this->createActiveEmployeePeriod('ATT-OFF-01', '3174010101900013');
        $officeTypeId = LookupValue::query()->where('category', 'attendance_type')->where('code', 'OFFICE')->value('id');

        // ~5km away from SCBD without selfie -> MUST be rejected
        $this->post('/attendance/clock-in', [
            'employment_period_id' => $period->id,
            'attendance_type_id' => $officeTypeId,
            'latitude' => -6.1753924,
            'longitude' => 106.8271528,
        ])->assertSessionHasErrors('selfie');

        // Same location WITH live selfie (real 1x1 PNG bytes, no GD needed) -> accepted as pending + OUT_OF_RADIUS flag
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $selfie = UploadedFile::fake()->createWithContent('selfie-in.png', $pngBytes);
        $this->post('/attendance/clock-in', [
            'employment_period_id' => $period->id,
            'attendance_type_id' => $officeTypeId,
            'latitude' => -6.1753924,
            'longitude' => 106.8271528,
            'selfie' => $selfie,
        ])->assertRedirect();

        $att = Attendance::query()->where('employment_period_id', $period->id)->with('selfieInFile')->firstOrFail();
        $this->assertTrue($att->is_offsite_in);
        $this->assertSame(Attendance::STATUS_PENDING, $att->approval_status);
        $this->assertGreaterThan(1000, $att->distance_in_meters);
        Storage::disk('local')->assertExists($att->selfieInFile->storage_key);

        $flag = AttendanceFlag::query()
            ->where('attendance_id', $att->id)
            ->where('flag_code', AttendanceFlag::FLAG_OUT_OF_RADIUS)
            ->firstOrFail();
        $this->assertFalse($flag->is_resolved);

        // HR adjusts attendance times & resolves flag
        $this->patch("/attendance/{$att->id}/adjust", [
            'clock_in_time' => '08:00',
            'clock_out_time' => '17:00',
            'reason' => 'Kunjungan klien pagi dengan bukti swafoto',
        ])->assertRedirect();

        $att->refresh();
        $this->assertSame(480, $att->worked_minutes);
        $this->assertSame(0, $att->late_minutes);
        $this->assertSame(Attendance::STATUS_APPROVED, $att->approval_status);
        $this->assertTrue(AttendanceAdjustment::query()->where('attendance_id', $att->id)->exists());

        $this->patch("/attendance/flags/{$flag->id}/resolve", [
            'resolution_note' => 'Sudah diverifikasi atasan',
        ])->assertRedirect();

        $this->assertTrue($flag->fresh()->is_resolved);
    }

    public function test_holiday_creation_and_roster_day_off_blocks_clock_in(): void
    {
        $this->actingAsAdmin();
        $period = $this->createActiveEmployeePeriod('ATT-OFF-DAY', '3174010101900014');
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $officeTypeId = LookupValue::query()->where('category', 'attendance_type')->where('code', 'OFFICE')->value('id');
        $todayJkt = now('Asia/Jakarta')->toDateString();

        // Set today as Day Off in roster
        $this->post('/attendance/rosters', [
            'employment_period_id' => $period->id,
            'work_date' => $todayJkt,
            'is_day_off' => true,
            'notes' => 'Libur rotasi',
        ])->assertRedirect();

        $this->post('/attendance/clock-in', [
            'employment_period_id' => $period->id,
            'attendance_type_id' => $officeTypeId,
            'latitude' => -6.2250138,
            'longitude' => 106.8095679,
        ])->assertSessionHasErrors('employment_period_id');

        // Add regional holiday
        $branch = Branch::query()->where('company_id', $company->id)->firstOrFail();
        $this->post('/attendance/holidays', [
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'holiday_date' => '2026-06-22',
            'name' => 'HUT DKI Jakarta (Regional)',
            'is_national' => false,
            'is_mass_leave' => false,
        ])->assertRedirect();

        $this->assertTrue(Holiday::query()->where('name', 'HUT DKI Jakarta (Regional)')->exists());
    }
}
