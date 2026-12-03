<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\LookupValue;
use App\Models\Position;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent baseline seeder for Modul 11 (KPI, Rating Scales, Review Cycles & Active 100% KPI Template).
 */
class ModuleElevenPerformanceSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->where('code', 'NHS')->first();
        if (! $company) {
            return;
        }

        // 1. Rating Scales (0–100)
        $scales = [
            ['A', 'Istimewa (Outstanding)', 'Outstanding', 90.00, 100.00],
            ['B', 'Melampaui Harapan', 'Exceeds Expectations', 80.00, 89.99],
            ['C', 'Memenuhi Harapan', 'Meets Expectations', 70.00, 79.99],
            ['D', 'Perlu Perbaikan', 'Needs Improvement', 55.00, 69.99],
            ['E', 'Tidak Memenuhi Standar', 'Unsatisfactory', 0.00, 54.99],
        ];
        foreach ($scales as [$grade, $labelId, $labelEn, $min, $max]) {
            DB::table('rating_scales')->insertOrIgnore([
                'company_id' => $company->id,
                'grade_code' => $grade,
                'label_id' => $labelId,
                'label_en' => $labelEn,
                'min_score' => $min,
                'max_score' => $max,
                'is_active' => 1,
            ]);
        }

        // 2. Review Cycles
        DB::table('review_cycles')->insertOrIgnore([
            [
                'company_id' => $company->id,
                'code' => 'REV-2026-ANN',
                'name' => 'Penilaian Kinerja Tahunan 2026',
                'cycle_type' => 'annual',
                'period_start_date' => '2026-01-01',
                'period_end_date' => '2026-12-31',
                'status' => 'active',
            ],
            [
                'company_id' => $company->id,
                'code' => 'REV-2026-PROB',
                'name' => 'Evaluasi Masa Percobaan (Probation) 2026',
                'cycle_type' => 'probation',
                'period_start_date' => '2026-01-01',
                'period_end_date' => '2026-12-31',
                'status' => 'active',
            ],
        ]);

        // 3. KPI Definitions
        $percentUnitId = LookupValue::query()->where('category', 'unit')->where('code', 'PERCENT')->value('id');
        $countUnitId = LookupValue::query()->where('category', 'unit')->where('code', 'COUNT')->value('id') ?? $percentUnitId;

        if (! $percentUnitId) {
            return;
        }

        $definitions = [
            ['KPI-SLA-DELIVERY', 'Ketepatan Penyelesaian Target Kerja / Sprint', 'Persentase tugas/deliverable yang selesai tepat waktu sesuai SLA.', $percentUnitId, 'higher_better'],
            ['KPI-BUG-RATE', 'Jumlah Insiden / Defect Produksi', 'Jumlah bug kritikal di produksi per kuartal (semakin rendah semakin baik).', $countUnitId, 'lower_better'],
            ['KPI-ATT-DISC', 'Kedisiplinan Kehadiran & Kepatuhan SOP', 'Persentase kehadiran tepat waktu dan kepatuhan standar operasional.', $percentUnitId, 'higher_better'],
            ['KPI-PAY-ACC', 'Akurasi Proses Payroll & Kepatuhan Pajak', 'Persentase ketepatan perhitungan gaji, BPJS, dan PPh 21 tanpa koreksi.', $percentUnitId, 'higher_better'],
        ];

        foreach ($definitions as [$code, $name, $desc, $unitId, $polarity]) {
            DB::table('kpi_definitions')->insertOrIgnore([
                'company_id' => $company->id,
                'code' => $code,
                'name' => $name,
                'description' => $desc,
                'unit_id' => $unitId,
                'polarity' => $polarity,
                'is_active' => 1,
            ]);
        }

        // 4. Sample Active KPI Template (100.00% weight — verified by trg_kpi_templates_weight_check_bu!)
        $swePos = Position::query()->where('company_id', $company->id)->where('code', 'SWE-STF')->first();
        if (! $swePos) {
            return;
        }

        $tplExists = DB::table('kpi_templates')
            ->where('position_id', $swePos->id)
            ->where('effective_from', '2026-01-01')
            ->exists();

        if (! $tplExists) {
            $tplId = DB::table('kpi_templates')->insertGetId([
                'company_id' => $company->id,
                'position_id' => $swePos->id,
                'name' => 'Template KPI Software Engineer 2026',
                'status' => 'draft',
                'effective_from' => '2026-01-01',
                'effective_to' => null,
            ]);

            $defIds = DB::table('kpi_definitions')
                ->where('company_id', $company->id)
                ->pluck('id', 'code');

            $items = [
                [$defIds['KPI-SLA-DELIVERY'] ?? null, 95.0000, 50.00],
                [$defIds['KPI-BUG-RATE'] ?? null, 2.0000, 30.00],
                [$defIds['KPI-ATT-DISC'] ?? null, 98.0000, 20.00],
            ];

            foreach ($items as [$defId, $target, $weight]) {
                if ($defId) {
                    DB::table('kpi_template_items')->insert([
                        'kpi_template_id' => $tplId,
                        'kpi_definition_id' => $defId,
                        'default_target' => $target,
                        'weight_pct' => $weight,
                    ]);
                }
            }

            // Activate template (triggers trg_kpi_templates_weight_check_bu verifying SUM = 100.00%)
            DB::table('kpi_templates')->where('id', $tplId)->update(['status' => 'active']);
        }
    }
}
