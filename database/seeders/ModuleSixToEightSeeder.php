<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent baseline operational seeder for Modul 6, 7 & 8 (hris_tester):
 * - Leave types (Annual, Hourly Short Leave deducting Annual, Sick, Maternity, Unpaid)
 * - Overtime multiplier rules per PP 35/2021 (WS-5D & WS-6D, WORKDAY/WEEKEND/HOLIDAY)
 * - Reimbursement types, job-level policies & per diem rates
 * - Default approval flows + approval steps for core request types
 */
class ModuleSixToEightSeeder extends Seeder
{
    public function run(): void
    {
        $companyId = DB::table('companies')->where('code', 'NHS')->value('id');
        if (! $companyId) {
            return;
        }

        DB::transaction(function () use ($companyId): void {
            $this->seedLeaveTypes((int) $companyId);
            $this->seedOvertimeRules((int) $companyId);
            $this->seedReimbursementAndPerDiem((int) $companyId);
            $this->seedDefaultApprovalFlows((int) $companyId);
        });
    }

    private function seedLeaveTypes(int $companyId): void
    {
        $dayUnitId = DB::table('lookup_values')->where('category', 'unit')->where('code', 'DAY')->value('id');
        $minUnitId = DB::table('lookup_values')->where('category', 'unit')->where('code', 'MINUTE')->value('id');

        if (! $dayUnitId || ! $minUnitId) {
            return;
        }

        DB::table('leave_types')->insertOrIgnore([
            [
                'company_id' => $companyId,
                'code' => 'ANNUAL',
                'label_id' => 'Cuti Tahunan',
                'label_en' => 'Annual Leave',
                'unit_id' => $dayUnitId,
                'is_paid' => 1,
                'partial_allowed' => 0,
                'minimum_duration_minutes' => 480,
                'step_minutes' => 480,
                'deduct_from_leave_type_id' => null,
                'annual_entitlement_minutes' => 5760, // 12 days * 480 min
                'max_carry_over_minutes' => 2880, // max 6 days carry-over
                'carry_over_expiry_months' => 6,
                'soft_limit_monthly_minutes' => null,
                'hard_limit_monthly_minutes' => null,
                'requires_attachment' => 0,
                'allow_unpaid_shortfall' => 0,
                'is_active' => 1,
            ],
            [
                'company_id' => $companyId,
                'code' => 'SICK',
                'label_id' => 'Cuti Sakit',
                'label_en' => 'Sick Leave',
                'unit_id' => $dayUnitId,
                'is_paid' => 1,
                'partial_allowed' => 0,
                'minimum_duration_minutes' => 480,
                'step_minutes' => 480,
                'deduct_from_leave_type_id' => null,
                'annual_entitlement_minutes' => 0,
                'max_carry_over_minutes' => 0,
                'carry_over_expiry_months' => null,
                'soft_limit_monthly_minutes' => null,
                'hard_limit_monthly_minutes' => null,
                'requires_attachment' => 1,
                'allow_unpaid_shortfall' => 0,
                'is_active' => 1,
            ],
            [
                'company_id' => $companyId,
                'code' => 'UNPAID',
                'label_id' => 'Cuti Tanpa Gaji (Unpaid)',
                'label_en' => 'Unpaid Leave',
                'unit_id' => $dayUnitId,
                'is_paid' => 0,
                'partial_allowed' => 0,
                'minimum_duration_minutes' => 480,
                'step_minutes' => 480,
                'deduct_from_leave_type_id' => null,
                'annual_entitlement_minutes' => 0,
                'max_carry_over_minutes' => 0,
                'carry_over_expiry_months' => null,
                'soft_limit_monthly_minutes' => null,
                'hard_limit_monthly_minutes' => null,
                'requires_attachment' => 0,
                'allow_unpaid_shortfall' => 1,
                'is_active' => 1,
            ],
        ]);

        $annualId = DB::table('leave_types')
            ->where('company_id', $companyId)
            ->where('code', 'ANNUAL')
            ->value('id');

        if ($annualId) {
            DB::table('leave_types')->insertOrIgnore([
                'company_id' => $companyId,
                'code' => 'SHORT_LEAVE',
                'label_id' => 'Cuti Jam / Izin Parsial',
                'label_en' => 'Hourly / Short Leave',
                'unit_id' => $minUnitId,
                'is_paid' => 1,
                'partial_allowed' => 1,
                'minimum_duration_minutes' => 60,
                'step_minutes' => 30,
                'deduct_from_leave_type_id' => $annualId,
                'annual_entitlement_minutes' => 0, // Deducts from ANNUAL FIFO ledger
                'max_carry_over_minutes' => 0,
                'carry_over_expiry_months' => null,
                'soft_limit_monthly_minutes' => 240, // 4 jam soft limit
                'hard_limit_monthly_minutes' => 480, // 8 jam hard limit (override needs short_leave.override)
                'requires_attachment' => 0,
                'allow_unpaid_shortfall' => 0,
                'is_active' => 1,
            ]);
        }
    }

    private function seedOvertimeRules(int $companyId): void
    {
        $ws5d = DB::table('work_systems')->where('company_id', $companyId)->where('code', 'WS-5D')->value('id');
        $ws6d = DB::table('work_systems')->where('company_id', $companyId)->where('code', 'WS-6D')->value('id');
        $dayTypes = DB::table('lookup_values')->where('category', 'day_type')->pluck('id', 'code');

        if (! $ws5d || $dayTypes->isEmpty()) {
            return;
        }

        $rules = [
            // PP 35/2021 — 5-day workweek
            [$ws5d, $dayTypes['WORKDAY'] ?? null, 1, 1, '1.5000'],
            [$ws5d, $dayTypes['WORKDAY'] ?? null, 2, 4, '2.0000'],
            [$ws5d, $dayTypes['WEEKEND'] ?? null, 1, 8, '2.0000'],
            [$ws5d, $dayTypes['WEEKEND'] ?? null, 9, 9, '3.0000'],
            [$ws5d, $dayTypes['WEEKEND'] ?? null, 10, 12, '4.0000'],
            [$ws5d, $dayTypes['HOLIDAY'] ?? null, 1, 8, '2.0000'],
            [$ws5d, $dayTypes['HOLIDAY'] ?? null, 9, 9, '3.0000'],
            [$ws5d, $dayTypes['HOLIDAY'] ?? null, 10, 12, '4.0000'],
        ];

        if ($ws6d) {
            // PP 35/2021 — 6-day workweek
            $rules = array_merge($rules, [
                [$ws6d, $dayTypes['WORKDAY'] ?? null, 1, 1, '1.5000'],
                [$ws6d, $dayTypes['WORKDAY'] ?? null, 2, 4, '2.0000'],
                [$ws6d, $dayTypes['WEEKEND'] ?? null, 1, 7, '2.0000'],
                [$ws6d, $dayTypes['WEEKEND'] ?? null, 8, 8, '3.0000'],
                [$ws6d, $dayTypes['WEEKEND'] ?? null, 9, 11, '4.0000'],
                [$ws6d, $dayTypes['HOLIDAY'] ?? null, 1, 7, '2.0000'],
                [$ws6d, $dayTypes['HOLIDAY'] ?? null, 8, 8, '3.0000'],
                [$ws6d, $dayTypes['HOLIDAY'] ?? null, 9, 11, '4.0000'],
            ]);
        }

        foreach ($rules as [$wsId, $dayTypeId, $from, $to, $mult]) {
            if (! $dayTypeId) {
                continue;
            }
            $exists = DB::table('overtime_rules')
                ->where('company_id', $companyId)
                ->where('work_system_id', $wsId)
                ->where('day_type_id', $dayTypeId)
                ->where('hour_from', $from)
                ->where('effective_from', '2024-01-01')
                ->exists();

            if (! $exists) {
                DB::table('overtime_rules')->insert([
                    'company_id' => $companyId,
                    'work_system_id' => $wsId,
                    'day_type_id' => $dayTypeId,
                    'hour_from' => $from,
                    'hour_to' => $to,
                    'multiplier' => $mult,
                    'effective_from' => '2024-01-01',
                    'effective_to' => null,
                ]);
            }
        }
    }

    private function seedReimbursementAndPerDiem(int $companyId): void
    {
        $types = [
            ['MEDICAL', 'Kesehatan / Rawat Jalan', 'Medical Outpatient', 1, 'payroll', 0, 1],
            ['TRANSPORT', 'Transportasi & Parkir', 'Transport & Parking', 0, 'direct_transfer', 0, 1],
            ['MEAL_CLIENT', 'Jamuan Klien & Dinas', 'Client Meal & Travel', 0, 'direct_transfer', 0, 1],
            ['OPTICAL', 'Kacamata', 'Optical Allowance', 1, 'payroll', 0, 1],
        ];

        foreach ($types as [$code, $labelId, $labelEn, $hasLimit, $payout, $taxable, $receipt]) {
            DB::table('reimbursement_types')->insertOrIgnore([
                'company_id' => $companyId,
                'code' => $code,
                'label_id' => $labelId,
                'label_en' => $labelEn,
                'has_annual_limit' => $hasLimit,
                'payout_method' => $payout,
                'is_taxable' => $taxable,
                'requires_receipt' => $receipt,
                'is_active' => 1,
            ]);
        }

        $medicalId = DB::table('reimbursement_types')->where('company_id', $companyId)->where('code', 'MEDICAL')->value('id');
        if ($medicalId) {
            DB::table('reimbursement_policies')->insertOrIgnore([
                'reimbursement_type_id' => $medicalId,
                'job_level_id' => null, // Default company-wide ceiling
                'annual_limit_amount' => 5000000.00,
                'max_per_claim_amount' => 1500000.00,
                'effective_from' => '2024-01-01',
                'effective_to' => null,
            ]);
        }

        DB::table('per_diem_rates')->insertOrIgnore([
            [
                'company_id' => $companyId,
                'job_level_id' => null,
                'trip_zone' => 'domestic',
                'currency_code' => 'IDR',
                'daily_rate' => 350000.00,
                'effective_from' => '2024-01-01',
                'effective_to' => null,
            ],
            [
                'company_id' => $companyId,
                'job_level_id' => null,
                'trip_zone' => 'international',
                'currency_code' => 'IDR',
                'daily_rate' => 1250000.00,
                'effective_from' => '2024-01-01',
                'effective_to' => null,
            ],
        ]);
    }

    private function seedDefaultApprovalFlows(int $companyId): void
    {
        $approvePermId = DB::table('permissions')->where('code', 'request.approve')->value('id');
        $flowTypes = [
            'LEAVE' => 'Alur Persetujuan Cuti & Cuti Jam',
            'OVERTIME' => 'Alur Persetujuan Lembur',
            'ATTENDANCE_CORRECTION' => 'Alur Koreksi Absensi',
            'SHIFT_CHANGE' => 'Alur Tukar / Ubah Shift',
            'WFH' => 'Alur Pengajuan WFH',
            'REIMBURSEMENT' => 'Alur Klaim Reimbursement',
            'BUSINESS_TRIP' => 'Alur Perjalanan Dinas',
        ];

        foreach ($flowTypes as $typeCode => $name) {
            $flowId = DB::table('approval_flows')
                ->where('company_id', $companyId)
                ->where('request_type_code', $typeCode)
                ->whereNull('branch_id')
                ->whereNull('department_id')
                ->value('id');

            if (! $flowId) {
                $flowId = DB::table('approval_flows')->insertGetId([
                    'company_id' => $companyId,
                    'request_type_code' => $typeCode,
                    'name' => $name,
                    'branch_id' => null,
                    'department_id' => null,
                    'priority' => 100,
                    'is_active' => 1,
                ]);
            }

            // Step 1: Approver with request.approve permission (or direct manager)
            DB::table('approval_steps')->insertOrIgnore([
                'approval_flow_id' => $flowId,
                'step_order' => 1,
                'approver_source' => 'permission_holder',
                'required_permission_id' => $approvePermId,
                'specific_user_id' => null,
                'condition_json' => null,
            ]);
        }
    }
}
