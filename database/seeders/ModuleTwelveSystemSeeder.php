<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\DocumentType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent baseline seeder for Modul 12:
 * - Document Types & Letter Automation Templates (SK Kerja, Paklaring, SK Promosi)
 * - Global & Company System Settings
 * - Initial In-App Notification
 */
class ModuleTwelveSystemSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->where('code', 'NHS')->first();
        if (! $company) {
            return;
        }

        $admin = User::query()->where('email', HrisInitialSeeder::DEFAULT_ADMIN_EMAIL)->first()
            ?? User::query()->first();

        // 1. Ensure HR letter document types exist
        $docTypes = [
            ['SK_KERJA', 'Surat Keterangan Kerja (SKK)', 'Employment Verification Letter', 0, 0, 60],
            ['PAKLARING', 'Surat Pengalaman Kerja (Paklaring)', 'Certificate of Employment', 0, 0, 120],
            ['SK_PROMOSI', 'SK Pengangkatan / Promosi Jabatan', 'Promotion / Appointment Decree', 0, 0, 120],
        ];
        foreach ($docTypes as [$code, $labelId, $labelEn, $mandatory, $expiry, $retention]) {
            DB::table('document_types')->insertOrIgnore([
                'code' => $code,
                'label_id' => $labelId,
                'label_en' => $labelEn,
                'is_mandatory' => $mandatory,
                'has_expiry' => $expiry,
                'retention_months' => $retention,
                'is_active' => 1,
            ]);
        }

        $typeMap = DocumentType::query()->pluck('id', 'code');

        // 2. Document Automation Templates
        $templates = [
            [
                'code' => 'TPL-SK-KERJA',
                'doc_type' => 'SK_KERJA',
                'name' => 'Surat Keterangan Kerja Aktif (SKK)',
                'number_pattern' => '{SEQ:4}/HRD-SKK/{ROMAN_MONTH}/{YEAR}',
                'body_template' => "SURAT KETERANGAN KERJA\nNomor: {{document_number}}\n\nYang bertanda tangan di bawah ini, Manajemen {{company_legal_name}}, menerangkan bahwa:\n\nNama Lengkap   : {{employee_name}}\nNIK Karyawan   : {{employee_number}}\nJabatan        : {{position_name}}\nDepartemen     : {{department_name}}\nLokasi Kerja   : {{branch_name}}\nTanggal Masuk  : {{hire_date}}\n\nAdalah benar karyawan aktif yang bekerja pada {{company_legal_name}} hingga surat ini diterbitkan pada tanggal {{issued_date}}.\n\nDemikian surat keterangan ini dibuat agar dapat dipergunakan sebagaimana mestinya.",
            ],
            [
                'code' => 'TPL-PAKLARING',
                'doc_type' => 'PAKLARING',
                'name' => 'Surat Pengalaman Kerja (Paklaring)',
                'number_pattern' => '{SEQ:4}/HRD-PKL/{ROMAN_MONTH}/{YEAR}',
                'body_template' => "SURAT PENGALAMAN KERJA (PAKLARING)\nNomor: {{document_number}}\n\nDengan ini {{company_legal_name}} menerangkan bahwa:\n\nNama Lengkap    : {{employee_name}}\nNIK Karyawan    : {{employee_number}}\nJabatan Terakhir: {{position_name}}\nDepartemen      : {{department_name}}\nMasa Kerja      : {{hire_date}} s/d {{termination_date}}\n\nSelama bekerja bersama kami, yang bersangkutan telah menunjukkan dedikasi dan kinerja yang baik. Kami mengucapkan terima kasih atas kontribusinya.\n\nDiterbitkan pada {{issued_date}}.",
            ],
            [
                'code' => 'TPL-SK-PROMOSI',
                'doc_type' => 'SK_PROMOSI',
                'name' => 'Surat Keputusan Pengangkatan / Promosi',
                'number_pattern' => '{SEQ:4}/HRD-SKP/{ROMAN_MONTH}/{YEAR}',
                'body_template' => "SURAT KEPUTUSAN MANAJEMEN\nNomor: {{document_number}}\n\nBerdasarkan evaluasi kinerja pada {{company_legal_name}}, ditetapkan bahwa:\n\nNama Lengkap : {{employee_name}}\nNIK Karyawan : {{employee_number}}\nJabatan Baru : {{position_name}}\nDepartemen   : {{department_name}}\nCabang       : {{branch_name}}\n\nTerhitung mulai tanggal {{issued_date}} resmi menduduki jabatan tersebut di atas dengan penuh tanggung jawab.",
            ],
        ];

        foreach ($templates as $tpl) {
            $docTypeId = $typeMap[$tpl['doc_type']] ?? $typeMap->first();
            if (! $docTypeId) {
                continue;
            }

            DB::table('document_templates')->insertOrIgnore([
                'company_id' => $company->id,
                'document_type_id' => $docTypeId,
                'code' => $tpl['code'],
                'name' => $tpl['name'],
                'number_pattern' => $tpl['number_pattern'],
                'body_template' => $tpl['body_template'],
                'is_active' => 1,
            ]);
        }

        // 3. System & Company Settings
        $settings = [
            [null, 'security.session_idle_minutes', '120', 'integer', 'Batas waktu sesi idle sebelum otomatis logout (menit)'],
            [null, 'security.pii_retention_years', '10', 'integer', 'Masa retensi default arsip dokumen & pajak (tahun)'],
            [$company->id, 'attendance.default_geofence_radius_m', '150', 'integer', 'Radius GPS default lokasi kantor cabang (meter)'],
            [$company->id, 'offboarding.require_asset_clearance', 'true', 'boolean', 'Wajib pengembalian seluruh aset perusahaan sebelum finalisasi offboarding'],
            [$company->id, 'payroll.default_working_days_month', '21', 'integer', 'Pembagi hari kerja bulanan untuk prorata & uang penggantian cuti'],
            [$company->id, 'payroll.alpha_deduction_enabled', 'true', 'boolean', 'Aktifkan potongan gaji otomatis untuk hari Alpha / mangkir (prorata 1/21 hari kerja)'],
        ];

        foreach ($settings as [$compId, $key, $val, $type, $desc]) {
            DB::table('settings')->insertOrIgnore([
                'company_id' => $compId,
                'setting_key' => $key,
                'setting_value' => $val,
                'value_type' => $type,
                'description' => $desc,
                'updated_by' => $admin?->id,
            ]);
        }

        // 4. Initial In-App Notification for Admin
        if ($admin && ! DB::table('notifications')->where('user_id', $admin->id)->where('category', 'system_welcome')->exists()) {
            DB::table('notifications')->insert([
                'user_id' => $admin->id,
                'channel' => 'in_app',
                'category' => 'system_welcome',
                'title' => 'HRIS v2.0 Enterprise — Seluruh 12 Modul Siap Digunakan',
                'body' => 'Pusat Otomatisasi Surat, Bulk Import CSV, Notifikasi, Pengaturan Sistem, serta Audit & Access Log Viewer telah aktif.',
                'action_url' => '/system',
                'read_at' => null,
            ]);
        }
    }
}
