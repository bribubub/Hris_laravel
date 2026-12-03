<?php

namespace Database\Seeders;

use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent baseline seeder for Modul 10:
 * - Lifecycle Checklist Templates (Onboarding & Offboarding with blocking clearance items)
 * - Sample Company Assets (Laptop, Access Card)
 * - Sample Training Program (with Training Bond flag)
 * - Sample Announcements & Mandatory Policy (requires_ack = 1)
 */
class ModuleTenOperationsSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->where('code', 'NHS')->first();
        if (! $company) {
            return;
        }

        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'HO-JKT')->first();
        $admin = User::query()->where('email', HrisInitialSeeder::DEFAULT_ADMIN_EMAIL)->first()
            ?? User::query()->first();
        $hrRoleId = Role::query()->where('code', 'HR_ADMIN')->value('id');
        $payrollRoleId = Role::query()->where('code', 'PAYROLL_ADMIN')->value('id');
        $managerRoleId = Role::query()->where('code', 'MANAGER')->value('id');

        // 1. Lifecycle Checklist Templates (Onboarding & Offboarding)
        $templates = [
            ['onboarding', 'Penyerahan Perangkat Kerja & ID Card', 'Serah terima laptop, kartu akses kantor, dan akun email perusahaan.', $hrRoleId, 1, 1],
            ['onboarding', 'Orientasi Peraturan Perusahaan & K3', 'Pengenalan tata tertib, budaya perusahaan, serta prosedur keselamatan kerja.', $hrRoleId, 0, 2],
            ['onboarding', 'Penetapan KPI Masa Percobaan (Probation)', 'Diskusi target 3 bulan bersama atasan langsung.', $managerRoleId, 0, 3],
            ['offboarding', 'Pengembalian Seluruh Aset Perusahaan (Laptop & ID Card)', 'Verifikasi fisik perangkat, BAST pengembalian, dan pengecekan kerusakan.', $hrRoleId, 1, 1],
            ['offboarding', 'Pencabutan Akses Email, VPN & Sistem Internal', 'Nonaktifkan SSO, repositori kode, dan kartu akses gedung.', $hrRoleId, 1, 2],
            ['offboarding', 'Serah Terima Pekerjaan (Handover Dokumen & Proyek)', 'Berita acara serah terima tanggung jawab ke atasan/pengganti.', $managerRoleId, 1, 3],
            ['offboarding', 'Verifikasi Pelunasan Pinjaman, Kasbon & Ikatan Dinas', 'Rekonsiliasi sisa pinjaman karyawan dan kewajiban training bond untuk Final Settlement.', $payrollRoleId, 1, 4],
            ['offboarding', 'Exit Interview & Surat Pengalaman Kerja (Paklaring)', 'Wawancara keluar bersama HR serta persiapan dokumen paklaring.', $hrRoleId, 0, 5],
        ];

        foreach ($templates as [$stage, $title, $desc, $picRoleId, $isBlocking, $sortOrder]) {
            $exists = DB::table('lifecycle_checklist_templates')
                ->where('company_id', $company->id)
                ->where('stage', $stage)
                ->where('title', $title)
                ->exists();

            if (! $exists) {
                DB::table('lifecycle_checklist_templates')->insert([
                    'company_id' => $company->id,
                    'stage' => $stage,
                    'title' => $title,
                    'description' => $desc,
                    'pic_role_id' => $picRoleId,
                    'is_blocking' => $isBlocking,
                    'sort_order' => $sortOrder,
                    'is_active' => 1,
                ]);
            }
        }

        // 2. Sample Company Assets
        $laptopCatId = AssetCategory::query()->where('code', 'LAPTOP')->value('id');
        $cardCatId = AssetCategory::query()->where('code', 'ACCESS_CARD')->value('id');

        if ($laptopCatId) {
            DB::table('company_assets')->insertOrIgnore([
                [
                    'company_id' => $company->id,
                    'branch_id' => $branch?->id,
                    'asset_category_id' => $laptopCatId,
                    'asset_tag' => 'NHS-LTP-001',
                    'name' => 'MacBook Pro 14 M3 Pro (18GB/512GB)',
                    'serial_number' => 'C02NHS2026001',
                    'purchase_date' => '2026-01-15',
                    'purchase_price' => 31500000.00,
                    'asset_status' => 'available',
                    'notes' => 'Unit standar tim Engineering',
                ],
                [
                    'company_id' => $company->id,
                    'branch_id' => $branch?->id,
                    'asset_category_id' => $laptopCatId,
                    'asset_tag' => 'NHS-LTP-002',
                    'name' => 'Lenovo ThinkPad X1 Carbon Gen 12',
                    'serial_number' => 'PF4NHS2026002',
                    'purchase_date' => '2026-02-01',
                    'purchase_price' => 24500000.00,
                    'asset_status' => 'available',
                    'notes' => 'Unit standar tim HR & Finance',
                ],
            ]);
        }

        if ($cardCatId) {
            DB::table('company_assets')->insertOrIgnore([
                [
                    'company_id' => $company->id,
                    'branch_id' => $branch?->id,
                    'asset_category_id' => $cardCatId,
                    'asset_tag' => 'NHS-ACC-001',
                    'name' => 'Kartu Akses Gedung SCBD Tower A #001',
                    'serial_number' => null,
                    'purchase_date' => '2026-01-10',
                    'purchase_price' => 150000.00,
                    'asset_status' => 'available',
                    'notes' => 'Akses lift lantai 12–18',
                ],
            ]);
        }

        // 3. Sample Trainings
        DB::table('trainings')->insertOrIgnore([
            [
                'company_id' => $company->id,
                'code' => 'TRN-2026-AWS',
                'title' => 'AWS Solutions Architect Professional Bootcamp',
                'provider' => 'AWS Training & Certification Partner',
                'training_type' => 'external',
                'start_date' => '2026-05-11',
                'end_date' => '2026-05-15',
                'cost_per_participant' => 18000000.00,
                'has_bond' => 1,
            ],
            [
                'company_id' => $company->id,
                'code' => 'TRN-2026-PDP',
                'title' => 'Sosialisasi Kepatuhan UU PDP & Keamanan Informasi',
                'provider' => 'Internal Legal & Infosec Team',
                'training_type' => 'internal',
                'start_date' => '2026-06-04',
                'end_date' => '2026-06-04',
                'cost_per_participant' => 0.00,
                'has_bond' => 0,
            ],
        ]);

        // 4. Sample Announcements & Mandatory Policy
        if ($admin) {
            $announcements = [
                [
                    'announcement_type' => 'policy',
                    'title' => 'Peraturan Perusahaan (PP) 2026–2028 & Kebijakan Keamanan Data UU PDP',
                    'content' => "Seluruh karyawan wajib membaca dan menyetujui pembaruan Peraturan Perusahaan periode 2026–2028 termasuk ketentuan perlindungan data pribadi (UU No. 27 Tahun 2022), ketentuan cuti jam, lembur PP 35/2021, serta prosedur pengembalian aset perusahaan saat offboarding.",
                    'policy_version' => 'v2.0-2026',
                    'requires_ack' => 1,
                    'published_at' => '2026-01-05 09:00:00',
                    'expires_at' => null,
                ],
                [
                    'announcement_type' => 'news',
                    'title' => 'Jadwal Pemotongan Pajak PPh 21 TER PP 58/2023 & Bukti Potong 1721-A1',
                    'content' => "Perhitungan PPh 21 bulanan menggunakan tarif efektif rata-rata (TER) sesuai PP 58/2023. Pada masa pajak Desember atau saat karyawan berhenti kerja, dilakukan rekonsiliasi tahunan (Pasal 17 UU HPP) beserta penerbitan bukti potong 1721-A1.",
                    'policy_version' => null,
                    'requires_ack' => 0,
                    'published_at' => '2026-01-10 09:00:00',
                    'expires_at' => null,
                ],
            ];

            foreach ($announcements as $item) {
                $exists = DB::table('announcements')
                    ->where('company_id', $company->id)
                    ->where('title', $item['title'])
                    ->exists();

                if (! $exists) {
                    DB::table('announcements')->insert(array_merge($item, [
                        'company_id' => $company->id,
                        'branch_id' => null,
                        'file_id' => null,
                        'created_by' => $admin->id,
                    ]));
                }
            }
        }
    }
}
