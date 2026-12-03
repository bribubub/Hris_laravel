<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\Company;
use App\Models\DocumentNumberSequence;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Models\EmploymentPeriod;
use App\Models\GeneratedDocument;
use App\Models\Holiday;
use App\Models\ImportJob;
use App\Models\LookupValue;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Security\PiiCipher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleTwelveSystemTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'm12-sys-admin@hris.local',
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        $this->actingAs($user);

        return $user;
    }

    public function test_document_automation_atomic_sequence_private_file_notification_and_download(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();

        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $template = DocumentTemplate::query()->where('company_id', $company->id)->where('code', 'TPL-SK-KERJA')->firstOrFail();

        $cipher = app(PiiCipher::class);
        $nik = $cipher->pack('3171029912120012');
        $statusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');

        $employee = Employee::query()->create([
            'full_name' => 'Andi Surat M12',
            'nik_encrypted' => $nik['encrypted'],
            'nik_hash' => $nik['hash'],
            'nik_last4' => $nik['last4'],
            'birth_date' => '1991-03-12',
            'gender' => 'M',
        ]);
        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'employee_number' => 'EMP-M12-' . random_int(1000, 9999),
            'hire_date' => '2024-02-01',
            'employment_status_id' => $statusId,
            'is_rehire' => false,
        ]);
        $empUser = User::query()->create([
            'employee_id' => $employee->id,
            'email' => 'andi.m12.' . random_int(100, 999) . '@hris.local',
            'password_hash' => Hash::make('EmpPass#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $empRoleId = Role::query()->where('code', 'EMPLOYEE')->value('id');
        UserRole::query()->create(['user_id' => $empUser->id, 'role_id' => $empRoleId]);

        // Generate 2 sequential documents -> sequence increments atomically
        $this->post('/system/documents/generate', [
            'document_template_id' => $template->id,
            'employment_period_id' => $period->id,
        ])->assertRedirect()->assertSessionHas('success');

        $this->post('/system/documents/generate', [
            'document_template_id' => $template->id,
            'employment_period_id' => $period->id,
        ])->assertRedirect()->assertSessionHas('success');

        $docs = GeneratedDocument::query()
            ->with('file')
            ->where('employment_period_id', $period->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $docs);
        $this->assertNotSame($docs[0]->document_number, $docs[1]->document_number);
        $this->assertStringContainsString('/HRD-SKK/', $docs[0]->document_number);

        $seq = DocumentNumberSequence::query()
            ->where('company_id', $company->id)
            ->where('document_template_id', $template->id)
            ->where('seq_year', (int) now()->year)
            ->firstOrFail();
        $this->assertGreaterThanOrEqual(2, $seq->last_number);

        // Private HTML file exists and contains interpolated name & doc number
        Storage::disk('local')->assertExists($docs[0]->file->storage_key);
        $html = Storage::disk('local')->get($docs[0]->file->storage_key);
        $this->assertStringContainsString('Andi Surat M12', $html);
        $this->assertStringContainsString($docs[0]->document_number, $html);

        // Employee received in-app notification & can download own letter (logged in access_logs)
        $notif = Notification::query()->where('user_id', $empUser->id)->where('category', 'document_issued')->first();
        $this->assertNotNull($notif);

        $this->actingAs($empUser);
        $this->get("/system/documents/{$docs[0]->id}/download")->assertOk();
        $this->assertTrue(
            AccessLog::query()
                ->where('user_id', $empUser->id)
                ->where('resource_type', 'generated_document')
                ->where('resource_id', $docs[0]->id)
                ->exists()
        );

        // Employee marks notification read
        $this->patch("/system/notifications/{$notif->id}/read")->assertRedirect();
        $this->assertNotNull($notif->fresh()->read_at);
    }

    public function test_bulk_csv_import_holidays_and_employees_with_row_error_tracking(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();

        $company = Company::query()->where('code', 'NHS')->firstOrFail();

        // 1. Holidays CSV: row 2 valid, row 3 invalid date
        $holidayCsv = "holiday_date,name,is_national,is_mass_leave\n"
            . "2027-03-19,Hari Raya Nyepi 2027,1,0\n"
            . "invalid-date,Tanggal Rusak,1,0\n";
        $holidayFile = UploadedFile::fake()->createWithContent('holidays_2027.csv', $holidayCsv);

        $this->post('/system/imports', [
            'company_id' => $company->id,
            'import_type' => 'holidays',
            'csv_file' => $holidayFile,
        ])->assertRedirect()->assertSessionHas('warning');

        $holidayJob = ImportJob::query()->with('errors')->where('import_type', 'holidays')->latest('id')->firstOrFail();
        $this->assertSame('completed', $holidayJob->status);
        $this->assertSame(2, $holidayJob->total_rows);
        $this->assertSame(1, $holidayJob->processed_rows);
        $this->assertSame(1, $holidayJob->failed_rows);
        $this->assertCount(1, $holidayJob->errors);
        $this->assertSame(3, $holidayJob->errors[0]->source_row_number);
        $this->assertSame('holiday_date', $holidayJob->errors[0]->column_name);
        $this->assertTrue(Holiday::query()->where('company_id', $company->id)->whereDate('holiday_date', '2027-03-19')->exists());

        // 2. Employees CSV: row 2 valid (16-digit NIK encrypted), row 3 invalid NIK length
        $empNo = 'CSV-EMP-' . random_int(1000, 9999);
        $nikValid = '327301150595' . random_int(1000, 9999);
        $empCsv = "employee_number,full_name,nik,gender,birth_date,hire_date\n"
            . "{$empNo},Dina CSV Import,{$nikValid},F,1995-05-15,2026-06-01\n"
            . "CSV-BAD-01,NIK Pendek,12345,M,1990-01-01,2026-06-01\n";
        $empFile = UploadedFile::fake()->createWithContent('employees_batch.csv', $empCsv);

        $this->post('/system/imports', [
            'company_id' => $company->id,
            'import_type' => 'employees',
            'csv_file' => $empFile,
        ])->assertRedirect();

        $empJob = ImportJob::query()->with('errors')->where('import_type', 'employees')->latest('id')->firstOrFail();
        $this->assertSame('completed', $empJob->status);
        $this->assertSame(1, $empJob->processed_rows);
        $this->assertSame(1, $empJob->failed_rows);
        $this->assertSame(3, $empJob->errors[0]->source_row_number);
        $this->assertSame('nik', $empJob->errors[0]->column_name);

        $createdPeriod = EmploymentPeriod::query()->with('employee')->where('employee_number', $empNo)->firstOrFail();
        $this->assertSame(substr($nikValid, -4), $createdPeriod->employee->nik_last4);
    }

    public function test_settings_upsert_audit_viewer_and_rbac_enforcement(): void
    {
        $this->actingAsAdmin();
        $company = Company::query()->where('code', 'NHS')->firstOrFail();

        // Upsert new setting then update same key cleanly
        $this->post('/system/settings', [
            'company_id' => $company->id,
            'setting_key' => 'custom.test_threshold',
            'setting_value' => '45',
            'value_type' => 'integer',
            'description' => 'Ambang batas uji',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post('/system/settings', [
            'company_id' => $company->id,
            'setting_key' => 'custom.test_threshold',
            'setting_value' => '60',
            'value_type' => 'integer',
        ])->assertRedirect()->assertSessionHas('success');

        $setting = Setting::query()->where('company_id', $company->id)->where('setting_key', 'custom.test_threshold')->firstOrFail();
        $this->assertSame('60', $setting->setting_value);

        // Admin views System Center & Audit Log tab
        $this->get('/system?tab=audit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/Index')
                ->where('abilities.canAudit', true)
                ->has('auditLogs')
                ->has('accessLogs')
                ->has('loginLogs')
            );

        // Regular employee cannot access settings or imports (403)
        $empUser = User::query()->create([
            'email' => 'm12-basic-emp@hris.local',
            'password_hash' => Hash::make('EmpPass#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $empRoleId = Role::query()->where('code', 'EMPLOYEE')->value('id');
        UserRole::query()->create(['user_id' => $empUser->id, 'role_id' => $empRoleId]);
        $this->actingAs($empUser);

        $this->post('/system/settings', [
            'setting_key' => 'hack.attempt',
            'setting_value' => '1',
            'value_type' => 'string',
        ])->assertForbidden();

        $this->get('/system')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/Index')
                ->where('abilities.canAudit', false)
                ->where('abilities.canSettings', false)
                ->has('auditLogs', 0)
            );
    }
}
