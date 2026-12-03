<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceFlag;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeShift;
use App\Models\EmploymentPeriod;
use App\Models\HrRequest;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\RequestType;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Termination;
use App\Models\TerminationType;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WfhRequest;
use App\Models\WorkSystem;
use App\Services\Security\PiiCipher;
use App\Services\System\DocumentAutomationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityTierP2RegressionTest extends TestCase
{
    use DatabaseTransactions;

    private function createSuperAdmin(string $email = 'p2-admin@hris.local'): User
    {
        $user = User::query()->create([
            'email' => $email,
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        return $user;
    }

    /**
     * @return array{employee: Employee, period: EmploymentPeriod, user: User, company: Company, branch: Branch, dept: Department, pos: Position}
     */
    private function createAssignedEmployee(): array
    {
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'HO-JKT')->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->firstOrFail();
        $pos = Position::query()
            ->where('company_id', $company->id)
            ->where('department_id', $dept->id)
            ->firstOrFail();
        $statusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');

        $nik = app(PiiCipher::class)->pack('317102991234' . random_int(1000, 9999));
        $employee = Employee::query()->create([
            'full_name' => 'P2 Test Employee',
            'nik_encrypted' => $nik['encrypted'],
            'nik_hash' => $nik['hash'],
            'nik_last4' => $nik['last4'],
            'birth_date' => '1993-04-10',
            'gender' => 'M',
        ]);

        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'employee_number' => 'EMP-P2-' . random_int(1000, 9999),
            'hire_date' => '2025-01-01',
            'employment_status_id' => $statusId,
            'is_rehire' => false,
        ]);

        EmployeeAssignment::query()->create([
            'employment_period_id' => $period->id,
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'position_id' => $pos->id,
            'effective_from' => '2025-01-01',
            'assignment_reason' => 'Initial',
        ]);

        $ws = WorkSystem::query()->where('company_id', $company->id)->firstOrFail();
        $shift = Shift::query()->where('company_id', $company->id)->firstOrFail();
        EmployeeShift::query()->create([
            'employment_period_id' => $period->id,
            'work_system_id' => $ws->id,
            'shift_id' => $shift->id,
            'effective_from' => '2025-01-01',
        ]);

        $empUser = User::query()->create([
            'employee_id' => $employee->id,
            'email' => 'p2.emp.' . random_int(1000, 9999) . '@hris.local',
            'password_hash' => Hash::make('EmpPass#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $empRoleId = Role::query()->where('code', 'EMPLOYEE')->value('id');
        UserRole::query()->create(['user_id' => $empUser->id, 'role_id' => $empRoleId]);

        return compact('employee', 'period', 'company', 'branch', 'dept', 'pos') + ['user' => $empUser];
    }

    public function test_attendance_rejects_non_attendance_lookup_and_flags_unapproved_wfh(): void
    {
        Storage::fake('local');
        $ctx = $this->createAssignedEmployee();
        $this->actingAs($ctx['user']);

        $fakePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $wrongLookupId = LookupValue::query()->where('category', 'gender')->value('id');
        $wfhTypeId = LookupValue::query()->where('category', 'attendance_type')->where('code', 'WFH')->value('id');

        // 1. Non-attendance lookup_values.id must be rejected with validation error
        $this->post('/attendance/clock-in', [
            'attendance_type_id' => $wrongLookupId,
            'latitude' => -6.900000,
            'longitude' => 107.600000,
            'selfie' => UploadedFile::fake()->createWithContent('selfie.png', $fakePng),
        ])->assertSessionHasErrors('attendance_type_id');

        // 2. Off-site WFH without approved WfhRequest must become pending_approval + OUT_OF_RADIUS flag
        $this->post('/attendance/clock-in', [
            'attendance_type_id' => $wfhTypeId,
            'latitude' => -6.900000,
            'longitude' => 107.600000,
            'selfie' => UploadedFile::fake()->createWithContent('selfie.png', $fakePng),
        ])->assertRedirect()->assertSessionHas('success');

        $att = Attendance::query()->where('employment_period_id', $ctx['period']->id)->firstOrFail();
        $this->assertSame(Attendance::STATUS_PENDING, $att->approval_status);
        $this->assertTrue(
            AttendanceFlag::query()
                ->where('attendance_id', $att->id)
                ->where('flag_code', AttendanceFlag::FLAG_OUT_OF_RADIUS)
                ->exists()
        );

        // 3. With an approved WfhRequest covering today, off-site WFH is auto_approved without OUT_OF_RADIUS flag
        $ctx2 = $this->createAssignedEmployee();
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $approvedStatusId = LookupValue::query()->where('category', 'request_status')->where('code', 'APPROVED')->value('id');
        $wfhReqTypeCode = RequestType::query()->where('code', 'WFH')->value('code');

        $parentReq = HrRequest::query()->create([
            'company_id' => $ctx2['company']->id,
            'employment_period_id' => $ctx2['period']->id,
            'request_type_code' => $wfhReqTypeCode,
            'request_number' => 'WFH-P2-' . random_int(1000, 9999),
            'status_id' => $approvedStatusId,
            'submitted_by' => $ctx2['user']->id,
            'submitted_at' => now(),
        ]);
        WfhRequest::query()->create([
            'request_id' => $parentReq->id,
            'request_type_code' => $wfhReqTypeCode,
            'start_date' => $today,
            'end_date' => $today,
            'work_location_note' => 'Rumah',
            'reason' => 'Disetujui manager',
        ]);

        $this->actingAs($ctx2['user']);
        $this->post('/attendance/clock-in', [
            'attendance_type_id' => $wfhTypeId,
            'latitude' => -6.900000,
            'longitude' => 107.600000,
            'selfie' => UploadedFile::fake()->createWithContent('selfie2.png', $fakePng),
        ])->assertRedirect()->assertSessionHas('success');

        $att2 = Attendance::query()->where('employment_period_id', $ctx2['period']->id)->firstOrFail();
        $this->assertSame(Attendance::STATUS_AUTO_APPROVED, $att2->approval_status);
        $this->assertFalse(
            AttendanceFlag::query()
                ->where('attendance_id', $att2->id)
                ->where('flag_code', AttendanceFlag::FLAG_OUT_OF_RADIUS)
                ->exists()
        );
    }

    public function test_password_change_invalidates_stale_session_hash_via_authenticate_session(): void
    {
        $user = $this->createSuperAdmin('p2-sess-user@hris.local');
        $oldHash = $user->password_hash;

        // Current session changes password and remains authenticated
        $this->actingAs($user)
            ->put('/password/change', [
                'current_password' => 'StrongAdmin#2026!',
                'password' => 'NewStrongPass#2027!',
                'password_confirmation' => 'NewStrongPass#2027!',
            ])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();

        // Another session still carrying the pre-rotation password_hash_web for this user must be logged out
        $this->withSession([
            'password_hash_user_id_web' => $user->id,
            'password_hash_web' => $oldHash,
        ])
            ->get('/dashboard')
            ->assertRedirect('/login');
    }

    public function test_rehire_enforces_eligibility_and_forces_password_rotation_on_reactivation(): void
    {
        $admin = $this->createSuperAdmin('p2-rehire-admin@hris.local');
        $ctx = $this->createAssignedEmployee();
        $activeStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');
        $termTypeId = TerminationType::query()->where('code', 'MISCONDUCT')->value('id');

        $this->actingAs($admin);

        // End period -> deactivates linked user
        $this->patch("/employees/periods/{$ctx['period']->public_id}/end", [
            'termination_date' => '2026-01-31',
        ])->assertRedirect();
        $this->assertSame(User::STATUS_INACTIVE, $ctx['user']->fresh()->status);

        // Record ineligible termination -> rehire MUST be blocked
        $term = Termination::query()->create([
            'employment_period_id' => $ctx['period']->id,
            'termination_type_id' => $termTypeId,
            'effective_termination_date' => '2026-01-31',
            'reason' => 'Pelanggaran berat',
            'is_eligible_for_rehire' => false,
            'clearance_status' => 'completed',
            'processed_by' => $admin->id,
        ]);

        $this->post("/employees/{$ctx['employee']->public_id}/rehire", [
            'company_id' => $ctx['company']->id,
            'employee_number' => 'EMP-REHIRE-BLK',
            'hire_date' => '2026-06-01',
            'employment_status_id' => $activeStatusId,
            'branch_id' => $ctx['branch']->id,
            'department_id' => $ctx['dept']->id,
            'position_id' => $ctx['pos']->id,
        ])->assertSessionHasErrors('company_id');

        // Mark termination eligible -> rehire succeeds AND forces must_change_password = true
        $term->update(['is_eligible_for_rehire' => true]);

        $this->post("/employees/{$ctx['employee']->public_id}/rehire", [
            'company_id' => $ctx['company']->id,
            'employee_number' => 'EMP-REHIRE-OK',
            'hire_date' => '2026-06-01',
            'employment_status_id' => $activeStatusId,
            'branch_id' => $ctx['branch']->id,
            'department_id' => $ctx['dept']->id,
            'position_id' => $ctx['pos']->id,
        ])->assertRedirect()->assertSessionHas('success');

        $reactivated = $ctx['user']->fresh();
        $this->assertSame(User::STATUS_ACTIVE, $reactivated->status);
        $this->assertTrue($reactivated->must_change_password);
    }

    public function test_document_sequence_padding_width_is_capped_against_memory_exhaustion(): void
    {
        $admin = $this->createSuperAdmin('p2-doc-admin@hris.local');
        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $docTypeId = DocumentType::query()->value('id');

        // Controller validation rejects > 12 digits
        $this->actingAs($admin)
            ->post('/system/document-templates', [
                'company_id' => $company->id,
                'document_type_id' => $docTypeId,
                'code' => 'TPL-BAD-PAD',
                'name' => 'Template Padding Berlebih',
                'number_pattern' => '{SEQ:99999999}/HRD/{YEAR}',
                'body_template' => 'Test body',
            ])
            ->assertSessionHasErrors('number_pattern');

        // Service itself also hard-caps padding at 12 digits
        $svc = app(DocumentAutomationService::class);
        $formatted = $svc->formatDocumentNumber('{SEQ:999999}/HRD/{YEAR}', 7, Carbon::parse('2026-05-01'), 'NHS');
        $this->assertSame('000000000007/HRD/2026', $formatted);
    }
}
