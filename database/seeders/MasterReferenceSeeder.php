<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent master reference seeder for Modul 1 & 2 (hris_tester):
 * - 38 Indonesian provinces (BPS standard codes)
 * - Major Indonesian cities across WIB / WITA / WIT
 * - Major Indonesian banks (clearing code, BI-FAST, SWIFT)
 * - Granular RBAC permissions for Modul 1-3
 */
class MasterReferenceSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedProvincesAndCities();
            $this->seedBanks();
            $this->seedModulePermissions();
        });
    }

    private function seedProvincesAndCities(): void
    {
        $provinces = [
            ['11', 'Aceh'],
            ['12', 'Sumatera Utara'],
            ['13', 'Sumatera Barat'],
            ['14', 'Riau'],
            ['15', 'Jambi'],
            ['16', 'Sumatera Selatan'],
            ['17', 'Bengkulu'],
            ['18', 'Lampung'],
            ['19', 'Kepulauan Bangka Belitung'],
            ['21', 'Kepulauan Riau'],
            ['31', 'DKI Jakarta'],
            ['32', 'Jawa Barat'],
            ['33', 'Jawa Tengah'],
            ['34', 'DI Yogyakarta'],
            ['35', 'Jawa Timur'],
            ['36', 'Banten'],
            ['51', 'Bali'],
            ['52', 'Nusa Tenggara Barat'],
            ['53', 'Nusa Tenggara Timur'],
            ['61', 'Kalimantan Barat'],
            ['62', 'Kalimantan Tengah'],
            ['63', 'Kalimantan Selatan'],
            ['64', 'Kalimantan Timur'],
            ['65', 'Kalimantan Utara'],
            ['71', 'Sulawesi Utara'],
            ['72', 'Sulawesi Tengah'],
            ['73', 'Sulawesi Selatan'],
            ['74', 'Sulawesi Tenggara'],
            ['75', 'Gorontalo'],
            ['76', 'Sulawesi Barat'],
            ['81', 'Maluku'],
            ['82', 'Maluku Utara'],
            ['91', 'Papua'],
            ['92', 'Papua Barat'],
            ['93', 'Papua Selatan'],
            ['94', 'Papua Tengah'],
            ['95', 'Papua Pegunungan'],
            ['96', 'Papua Barat Daya'],
        ];

        foreach ($provinces as [$code, $name]) {
            DB::table('provinces')->insertOrIgnore([
                'code' => $code,
                'name' => $name,
                'is_active' => 1,
            ]);
        }

        $provinceMap = DB::table('provinces')->pluck('id', 'code');

        $cities = [
            ['11', '1171', 'Kota Banda Aceh'],
            ['12', '1271', 'Kota Medan'],
            ['13', '1371', 'Kota Padang'],
            ['14', '1471', 'Kota Pekanbaru'],
            ['15', '1571', 'Kota Jambi'],
            ['16', '1671', 'Kota Palembang'],
            ['18', '1871', 'Kota Bandar Lampung'],
            ['21', '2171', 'Kota Batam'],
            ['31', '3171', 'Kota Jakarta Selatan'],
            ['31', '3172', 'Kota Jakarta Timur'],
            ['31', '3173', 'Kota Jakarta Pusat'],
            ['31', '3174', 'Kota Jakarta Barat'],
            ['31', '3175', 'Kota Jakarta Utara'],
            ['32', '3271', 'Kota Bogor'],
            ['32', '3273', 'Kota Bandung'],
            ['32', '3275', 'Kota Bekasi'],
            ['32', '3276', 'Kota Depok'],
            ['32', '3216', 'Kabupaten Bekasi'],
            ['32', '3215', 'Kabupaten Karawang'],
            ['33', '3374', 'Kota Semarang'],
            ['33', '3372', 'Kota Surakarta'],
            ['34', '3471', 'Kota Yogyakarta'],
            ['34', '3404', 'Kabupaten Sleman'],
            ['35', '3578', 'Kota Surabaya'],
            ['35', '3573', 'Kota Malang'],
            ['35', '3515', 'Kabupaten Sidoarjo'],
            ['36', '3671', 'Kota Tangerang'],
            ['36', '3674', 'Kota Tangerang Selatan'],
            ['36', '3673', 'Kota Serang'],
            ['51', '5171', 'Kota Denpasar'],
            ['51', '5103', 'Kabupaten Badung'],
            ['52', '5271', 'Kota Mataram'],
            ['53', '5371', 'Kota Kupang'],
            ['61', '6171', 'Kota Pontianak'],
            ['63', '6371', 'Kota Banjarmasin'],
            ['64', '6471', 'Kota Balikpapan'],
            ['64', '6472', 'Kota Samarinda'],
            ['71', '7171', 'Kota Manado'],
            ['73', '7371', 'Kota Makassar'],
            ['81', '8171', 'Kota Ambon'],
            ['91', '9171', 'Kota Jayapura'],
        ];

        foreach ($cities as [$provCode, $cityCode, $cityName]) {
            $provinceId = $provinceMap[$provCode] ?? null;
            if (! $provinceId) {
                continue;
            }

            DB::table('cities')->insertOrIgnore([
                'province_id' => $provinceId,
                'code' => $cityCode,
                'name' => $cityName,
                'is_active' => 1,
            ]);
        }
    }

    private function seedBanks(): void
    {
        $banks = [
            ['014', 'CENAIDJA', 'CENAIDJA', 'Bank Central Asia (BCA)'],
            ['008', 'BMRIIDJA', 'BMRIIDJA', 'Bank Mandiri'],
            ['002', 'BRINIDJA', 'BRINIDJA', 'Bank Rakyat Indonesia (BRI)'],
            ['009', 'BNINIDJA', 'BNINIDJA', 'Bank Negara Indonesia (BNI)'],
            ['451', 'BSMDIDJA', 'BSMDIDJA', 'Bank Syariah Indonesia (BSI)'],
            ['022', 'BNIAIDJA', 'BNIAIDJA', 'Bank CIMB Niaga'],
            ['011', 'BDINIDJA', 'BDINIDJA', 'Bank Danamon Indonesia'],
            ['013', 'BBBAIDJA', 'BBBAIDJA', 'Bank Permata'],
            ['028', 'NISPIDJA', 'NISPIDJA', 'Bank OCBC Indonesia'],
            ['016', 'IBBKIDJA', 'IBBKIDJA', 'Bank Maybank Indonesia'],
            ['019', 'PINBIDJA', 'PINBIDJA', 'Bank Panin'],
            ['200', 'BTANIDJA', 'BTANIDJA', 'Bank Tabungan Negara (BTN)'],
            ['213', 'SUNIIDJA', 'SUNIIDJA', 'Bank SMBC Indonesia (BTPN)'],
            ['426', 'MEGAIDJA', 'MEGAIDJA', 'Bank Mega'],
            ['153', 'SBJKIDJA', 'SBJKIDJA', 'Bank Sinarmas'],
            ['046', 'DBSBIDJA', 'DBSBIDJA', 'Bank DBS Indonesia'],
            ['023', 'BBIJIDJA', 'BBIJIDJA', 'Bank UOB Indonesia'],
            ['542', 'JAGOIDJA', 'JAGOIDJA', 'Bank Jago'],
            ['535', 'KSEBIDJ1', 'KSEBIDJ1', 'SeaBank Indonesia'],
            ['567', 'ARTHIDJ1', 'ARTHIDJ1', 'Allo Bank Indonesia'],
        ];

        foreach ($banks as [$code, $biFast, $swift, $name]) {
            DB::table('banks')->insertOrIgnore([
                'code' => $code,
                'bi_fast_code' => $biFast,
                'swift_code' => $swift,
                'name' => $name,
                'is_active' => 1,
            ]);
        }
    }

    private function seedModulePermissions(): void
    {
        $permissions = [
            ['master.view', 'master', 'Melihat data master referensi (lookup, wilayah, bank, tipe dokumen)'],
            ['master.manage', 'master', 'Menambah dan mengubah data master referensi'],
            ['rbac.view', 'rbac', 'Melihat daftar akun user, peran, dan hak akses'],
            ['rbac.manage', 'rbac', 'Mengelola akun user, peran, permission, dan penugasan scope'],
            ['org.view', 'organization', 'Melihat struktur perusahaan, cabang, departemen, jabatan, dan lokasi kantor'],
            ['org.manage', 'organization', 'Mengelola struktur perusahaan, cabang, departemen, jabatan, dan lokasi kantor'],
            ['employee.view', 'employee', 'Melihat direktori karyawan, penempatan, kontrak, dan riwayat kerja'],
            ['employee.manage', 'employee', 'Menambah, mengubah, mutasi, rehire, dan mengelola dokumen/SP karyawan'],
            ['attendance.view', 'attendance', 'Melihat rekap absensi, jadwal shift, roster, dan kalender hari libur'],
            ['attendance.manage', 'attendance', 'Mengelola pola kerja, shift, roster, hari libur, koreksi absensi, dan anomali'],
            ['attendance.clock', 'attendance', 'Melakukan clock-in dan clock-out absensi web (GPS & swafoto)'],
            ['request.submit', 'requests', 'Mengajukan cuti, cuti jam, lembur, WFH, koreksi absensi, dan reimbursement'],
            ['request.approve', 'requests', 'Menyetujui atau menolak pengajuan tim / alur approval'],
            ['leave.manage', 'leave', 'Mengelola jenis cuti, alokasi/adjustment saldo menit cuti, dan aturan cuti jam'],
            ['overtime.manage', 'overtime', 'Mengelola aturan pengali lembur PP 35/2021 dan realisasi lembur'],
            ['reimbursement.manage', 'reimbursement', 'Mengelola jenis klaim, plafon kebijakan, dan alokasi saldo reimbursement'],
            ['payroll.manage', 'payroll', 'Mengelola komponen gaji, paket gaji karyawan, periode, simulasi payroll, dan payment batch'],
            ['loan.manage', 'payroll', 'Mengelola pinjaman karyawan dan jadwal cicilan payroll'],
            ['asset.view', 'operations', 'Melihat inventaris aset perusahaan dan riwayat peminjaman aset'],
            ['asset.manage', 'operations', 'Mengelola aset perusahaan, serah terima (BAST), dan pengembalian aset'],
            ['training.view', 'operations', 'Melihat program pelatihan, pendaftaran peserta, dan ikatan dinas'],
            ['training.manage', 'operations', 'Mengelola program pelatihan, peserta, sertifikasi, dan ikatan dinas (training bond)'],
            ['portal.view', 'portal', 'Mengakses portal pengumuman, memo, dan kebijakan perusahaan'],
            ['announcement.manage', 'portal', 'Menerbitkan dan mengelola pengumuman, memo, dan kebijakan perusahaan'],
            ['kpi.view', 'performance', 'Melihat siklus review, katalog KPI, template jabatan, dan penilaian kinerja'],
            ['kpi.manage', 'performance', 'Mengelola siklus review, skala rating, katalog KPI, template bobot, dan target override'],
            ['appraisal.review', 'performance', 'Menilai kinerja karyawan, mencatat progres KPI, dan menetapkan hasil probation'],
            ['document.manage', 'system', 'Mengelola template surat otomatis, penomoran dokumen, dan menerbitkan surat karyawan'],
            ['import.manage', 'system', 'Melakukan bulk import data CSV dan meninjau laporan error validasi baris'],
            ['settings.manage', 'system', 'Mengelola pengaturan global dan konfigurasi per perusahaan'],
        ];

        foreach ($permissions as [$code, $module, $description]) {
            DB::table('permissions')->insertOrIgnore([
                'code' => $code,
                'module' => $module,
                'description' => $description,
            ]);
        }
    }
}
