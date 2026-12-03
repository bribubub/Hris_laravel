<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\Appraisal;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmploymentPeriod;
use App\Models\Kpi;
use App\Models\KpiDefinition;
use App\Models\KpiProgress;
use App\Models\KpiTemplate;
use App\Models\KpiTemplateItem;
use App\Models\LookupValue;
use App\Models\Position;
use App\Models\ReviewCycle;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\Security\PiiCipher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleElevenPerformanceTest extends TestCase
{
    use DatabaseTransactions;

    private function actingAsAdmin(): User
    {
        $user = User::query()->create([
            'email' => 'm11-kpi-admin@hris.local',
            'password_hash' => Hash::make('StrongAdmin#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $superRoleId = Role::query()->where('code', 'SUPER_ADMIN')->value('id');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $superRoleId]);

        $this->actingAs($user);

        return $user;
    }

    public function test_kpi_template_activation_is_enforced_at_100_percent_by_mysql_trigger(): void
    {
        $this->actingAsAdmin();

        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $position = Position::query()->where('company_id', $company->id)->where('code', 'HR-STF')->firstOrFail();
        $defs = KpiDefinition::query()->where('company_id', $company->id)->orderBy('id')->take(2)->get();

        $this->get('/performance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Performance/Index'));

        // Create draft template
        $this->post('/performance/kpi-templates', [
            'company_id' => $company->id,
            'position_id' => $position->id,
            'name' => 'Template KPI HR Test Trigger',
            'effective_from' => '2026-04-01',
        ])->assertRedirect()->assertSessionHas('success');

        $tpl = KpiTemplate::query()->where('name', 'Template KPI HR Test Trigger')->firstOrFail();
        $this->assertSame('draft', $tpl->status);

        // Add only 60% weight
        $this->post("/performance/kpi-templates/{$tpl->id}/items", [
            'kpi_definition_id' => $defs[0]->id,
            'default_target' => 95,
            'weight_pct' => 60,
        ])->assertRedirect();

        // Activation MUST be blocked by MySQL trigger trg_kpi_templates_weight_check_bu (60% != 100%)
        $this->patch("/performance/kpi-templates/{$tpl->id}/activate")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('draft', $tpl->fresh()->status);

        // Add remaining 40% weight (total = 100.00%)
        $this->post("/performance/kpi-templates/{$tpl->id}/items", [
            'kpi_definition_id' => $defs[1]->id,
            'default_target' => 2,
            'weight_pct' => 40,
        ])->assertRedirect();

        // Activation NOW succeeds through trigger!
        $this->patch("/performance/kpi-templates/{$tpl->id}/activate")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('active', $tpl->fresh()->status);
    }

    public function test_target_override_priority_polarity_scoring_evidence_probation_pass_and_employee_ack(): void
    {
        Storage::fake('local');
        $this->actingAsAdmin();

        $company = Company::query()->where('code', 'NHS')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'HO-JKT')->firstOrFail();
        $dept = Department::query()->where('company_id', $company->id)->where('code', 'TECH')->firstOrFail();
        $position = Position::query()->where('company_id', $company->id)->where('code', 'SWE-STF')->firstOrFail();

        $probStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'PROBATION')->value('id');
        $activeStatusId = LookupValue::query()->where('category', 'employment_status')->where('code', 'ACTIVE')->value('id');

        // Create PROBATION employee assigned to HO-JKT / TECH / SWE-STF
        $cipher = app(PiiCipher::class);
        $nik = $cipher->pack('3171029911110011');
        $employee = Employee::query()->create([
            'full_name' => 'Rina Probation M11',
            'nik_encrypted' => $nik['encrypted'],
            'nik_hash' => $nik['hash'],
            'nik_last4' => $nik['last4'],
            'birth_date' => '1996-08-15',
            'gender' => 'F',
        ]);
        $period = EmploymentPeriod::query()->create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'employee_number' => 'EMP-M11-' . random_int(1000, 9999),
            'hire_date' => '2026-01-15',
            'probation_end_date' => '2026-04-15',
            'employment_status_id' => $probStatusId,
            'is_rehire' => false,
        ]);
        EmployeeAssignment::query()->create([
            'employment_period_id' => $period->id,
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'position_id' => $position->id,
            'effective_from' => '2026-01-15',
            'change_type' => 'hire',
        ]);

        $empUser = User::query()->create([
            'employee_id' => $employee->id,
            'email' => 'rina.m11.' . random_int(100, 999) . '@hris.local',
            'password_hash' => Hash::make('EmpPass#2026!'),
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
        ]);
        $empRoleId = Role::query()->where('code', 'EMPLOYEE')->value('id');
        UserRole::query()->create(['user_id' => $empUser->id, 'role_id' => $empRoleId]);

        // Add Branch+Dept target override on seeded SWE-STF template's KPI-SLA-DELIVERY item (default 95 -> override 90)
        $sweTemplate = KpiTemplate::query()
            ->with('items.definition')
            ->where('position_id', $position->id)
            ->where('status', 'active')
            ->firstOrFail();

        $slaItem = $sweTemplate->items->first(fn (KpiTemplateItem $i) => $i->definition?->code === 'KPI-SLA-DELIVERY');
        $this->assertNotNull($slaItem);

        // First add branch-only override = 92, then exact branch+dept override = 90 (exact must win!)
        $this->post("/performance/kpi-template-items/{$slaItem->id}/overrides", [
            'branch_id' => $branch->id,
            'override_target' => 92,
            'effective_from' => '2026-01-01',
        ])->assertRedirect();

        $this->post("/performance/kpi-template-items/{$slaItem->id}/overrides", [
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'override_target' => 90,
            'effective_from' => '2026-01-01',
        ])->assertRedirect();

        // Initiate Probation Appraisal
        $probCycle = ReviewCycle::query()->where('company_id', $company->id)->where('code', 'REV-2026-PROB')->firstOrFail();
        $this->post('/performance/appraisals', [
            'review_cycle_id' => $probCycle->id,
            'employment_period_id' => $period->id,
        ])->assertRedirect()->assertSessionHas('success');

        $appraisal = Appraisal::query()
            ->with('kpis.definition')
            ->where('review_cycle_id', $probCycle->id)
            ->where('employment_period_id', $period->id)
            ->firstOrFail();

        $this->assertCount(3, $appraisal->kpis);

        $slaKpi = $appraisal->kpis->first(fn (Kpi $k) => $k->definition->code === 'KPI-SLA-DELIVERY');
        $bugKpi = $appraisal->kpis->first(fn (Kpi $k) => $k->definition->code === 'KPI-BUG-RATE');
        $attKpi = $appraisal->kpis->first(fn (Kpi $k) => $k->definition->code === 'KPI-ATT-DISC');

        // Exact Branch+Dept override (90) won over Branch-only (92) and default (95)
        $this->assertSame(90.0, (float) $slaKpi->target_value_snapshot);

        // Record progress with private PDF evidence on SLA KPI (actual 90 / target 90 => 100%, weight 50% => 50.0)
        $evidence = UploadedFile::fake()->createWithContent('sprint-report.pdf', '%PDF-1.4 sprint metrics');
        $this->post("/performance/kpis/{$slaKpi->id}/progress", [
            'recorded_at' => '2026-04-01',
            'progress_value' => 90,
            'notes' => 'Semua sprint selesai tepat waktu.',
            'evidence_file' => $evidence,
        ])->assertRedirect()->assertSessionHas('success');

        $progress = KpiProgress::query()->where('kpi_id', $slaKpi->id)->firstOrFail();
        $this->assertNotNull($progress->evidence_file_id);
        Storage::disk('local')->assertExists($progress->evidenceFile->storage_key);

        // Score lower_better Bug KPI: target 2, actual 2 => 100%, weight 30% => 30.0
        $this->patch("/performance/kpis/{$bugKpi->id}/score", ['actual_value' => 2])->assertRedirect();

        // Score Attendance KPI: target 98, actual 98 => 100%, weight 20% => 20.0
        $this->patch("/performance/kpis/{$attKpi->id}/score", ['actual_value' => 98])->assertRedirect();

        $appraisal->refresh()->load('ratingScale');
        $this->assertSame(100.0, (float) $appraisal->final_score);
        $this->assertSame('A', $appraisal->ratingScale?->grade_code);

        // Finalize probation appraisal with outcome = 'pass' -> promotes PROBATION -> ACTIVE!
        $this->patch("/performance/appraisals/{$appraisal->id}/finalize", [
            'status' => 'finalized',
            'probation_outcome' => 'pass',
            'manager_feedback' => 'Kinerja sangat baik, lulus masa percobaan.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('finalized', $appraisal->fresh()->status);
        $this->assertSame('pass', $appraisal->fresh()->probation_outcome);
        $this->assertSame($activeStatusId, $period->fresh()->employment_status_id);

        // Switch to EMPLOYEE user -> download own evidence (logged in access_logs) & acknowledge appraisal
        $this->actingAs($empUser);

        $this->get('/performance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Performance/Index')
                ->has('appraisals', 1)
            );

        $this->get("/performance/kpi-progress/{$progress->id}/download")->assertOk();
        $this->assertTrue(
            AccessLog::query()
                ->where('user_id', $empUser->id)
                ->where('resource_type', 'kpi_evidence')
                ->where('resource_id', $progress->evidence_file_id)
                ->exists()
        );

        $this->post("/performance/appraisals/{$appraisal->id}/acknowledge", [
            'employee_feedback' => 'Terima kasih atas bimbingannya selama masa probation.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertNotNull($appraisal->fresh()->acknowledged_at);
        $this->assertSame('Terima kasih atas bimbingannya selama masa probation.', $appraisal->fresh()->employee_feedback);
    }
}
