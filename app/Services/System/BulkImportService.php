<?php

namespace App\Services\System;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmploymentPeriod;
use App\Models\Holiday;
use App\Models\ImportJob;
use App\Models\ImportJobError;
use App\Models\LookupValue;
use App\Models\Notification;
use App\Models\User;
use App\Services\Security\PiiCipher;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Modul 12 Bulk CSV Import Engine:
 * - Stores uploaded CSV privately via PrivateFileService
 * - Tracks per-row validation/domain errors in `import_job_errors.source_row_number`
 * - Supports `holidays` and `employees` (with AES-256-GCM NIK encryption & duplicate HMAC guard)
 */
class BulkImportService
{
    public function __construct(
        private readonly PrivateFileService $privateFiles,
        private readonly PiiCipher $piiCipher,
        private readonly SecurityLogger $securityLogger,
    ) {}

    public function runCsvImport(
        Company $company,
        string $importType,
        UploadedFile $csvFile,
        User $actor
    ): ImportJob {
        if (! in_array($importType, ['holidays', 'employees'], true)) {
            throw new DomainException("Tipe import '{$importType}' belum didukung.");
        }

        $stored = $this->privateFiles->store($csvFile, 'bulk_import_csv', $company->id, $actor->id, 24);

        $job = ImportJob::query()->create([
            'company_id' => $company->id,
            'import_type' => $importType,
            'file_id' => $stored->id,
            'status' => 'processing',
            'total_rows' => 0,
            'processed_rows' => 0,
            'failed_rows' => 0,
            'created_by' => $actor->id,
            'started_at' => now(),
        ]);

        $rawPath = $csvFile->getRealPath();
        if (! $rawPath || ! is_readable($rawPath)) {
            $job->update(['status' => 'failed', 'finished_at' => now()]);

            return $job->fresh('errors');
        }

        $handle = fopen($rawPath, 'r');
        if ($handle === false) {
            $job->update(['status' => 'failed', 'finished_at' => now()]);

            return $job->fresh('errors');
        }

        // Detect delimiter (comma vs semicolon) from first line
        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            $job->update(['status' => 'failed', 'finished_at' => now()]);

            return $job->fresh('errors');
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv($firstLine, $delimiter));

        $total = 0;
        $processed = 0;
        $failed = 0;
        $lineNumber = 1; // Header is row 1; first data row is row 2

        $activeStatusId = LookupValue::query()
            ->where('category', 'employment_status')
            ->where('code', 'ACTIVE')
            ->value('id');

        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $lineNumber++;
            if ($cells === [null] || count(array_filter($cells, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $total++;
            $row = [];
            foreach ($headers as $idx => $col) {
                if ($col !== '') {
                    $row[$col] = isset($cells[$idx]) ? trim((string) $cells[$idx]) : '';
                }
            }

            try {
                if ($importType === 'holidays') {
                    $this->importHolidayRow($company, $row);
                } else {
                    $this->importEmployeeRow($company, $row, $activeStatusId);
                }
                $processed++;
            } catch (Throwable $e) {
                $failed++;
                $column = null;
                $msg = $e->getMessage();
                if (str_contains($msg, '|')) {
                    [$column, $msg] = explode('|', $msg, 2);
                }

                ImportJobError::query()->create([
                    'import_job_id' => $job->id,
                    'source_row_number' => $lineNumber,
                    'column_name' => $column ? substr($column, 0, 80) : null,
                    'error_message' => substr($msg, 0, 500),
                    'raw_row_json' => $row,
                ]);
            }
        }

        fclose($handle);

        $status = match (true) {
            $total === 0 || $processed === 0 => 'failed',
            default => 'completed',
        };

        $job->update([
            'status' => $status,
            'total_rows' => $total,
            'processed_rows' => $processed,
            'failed_rows' => $failed,
            'finished_at' => now(),
        ]);

        Notification::query()->create([
            'user_id' => $actor->id,
            'channel' => 'in_app',
            'category' => 'bulk_import',
            'title' => "Bulk Import {$importType} Selesai ({$status})",
            'body' => "Total {$total} baris: {$processed} berhasil diproses, {$failed} gagal.",
            'action_url' => '/system?tab=imports',
        ]);

        $this->securityLogger->logAudit(
            $actor->id,
            'import',
            'import_jobs',
            $job->id,
            null,
            $job->fresh()->toArray(),
            $company->id
        );

        return $job->fresh(['errors', 'file']);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function importHolidayRow(Company $company, array $row): void
    {
        $dateStr = $row['holiday_date'] ?? '';
        $name = $row['name'] ?? '';

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            throw new DomainException('holiday_date|Format tanggal wajib YYYY-MM-DD.');
        }

        try {
            Carbon::createFromFormat('Y-m-d', $dateStr);
        } catch (Throwable) {
            throw new DomainException('holiday_date|Tanggal tidak valid.');
        }

        if ($name === '') {
            throw new DomainException('name|Nama hari libur wajib diisi.');
        }

        $exists = Holiday::query()
            ->where('company_id', $company->id)
            ->whereNull('branch_id')
            ->whereDate('holiday_date', $dateStr)
            ->exists();

        if ($exists) {
            throw new DomainException("holiday_date|Hari libur tanggal {$dateStr} sudah terdaftar.");
        }

        Holiday::query()->create([
            'company_id' => $company->id,
            'branch_id' => null,
            'holiday_date' => $dateStr,
            'name' => substr($name, 0, 150),
            'is_national' => ($row['is_national'] ?? '1') === '1',
            'is_mass_leave' => ($row['is_mass_leave'] ?? '0') === '1',
        ]);
    }

    /**
     * @param  array<string, string>  $row
     */
    private function importEmployeeRow(Company $company, array $row, ?int $activeStatusId): void
    {
        $empNo = strtoupper($row['employee_number'] ?? '');
        $fullName = $row['full_name'] ?? '';
        $nikRaw = preg_replace('/\D/', '', $row['nik'] ?? '') ?? '';
        $gender = strtoupper($row['gender'] ?? 'M');
        $birthDate = $row['birth_date'] ?? '';
        $hireDate = $row['hire_date'] ?? '';

        if ($empNo === '') {
            throw new DomainException('employee_number|Nomor induk karyawan wajib diisi.');
        }
        if ($fullName === '') {
            throw new DomainException('full_name|Nama lengkap wajib diisi.');
        }
        if (strlen($nikRaw) !== 16) {
            throw new DomainException('nik|NIK wajib tepat 16 digit angka.');
        }
        if (! in_array($gender, ['M', 'F'], true)) {
            throw new DomainException('gender|Jenis kelamin wajib M atau F.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate)) {
            throw new DomainException('birth_date|Tanggal lahir wajib YYYY-MM-DD.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $hireDate)) {
            throw new DomainException('hire_date|Tanggal masuk wajib YYYY-MM-DD.');
        }

        $nikPack = $this->piiCipher->pack($nikRaw);
        if (Employee::query()->where('nik_hash', $nikPack['hash'])->exists()) {
            throw new DomainException('nik|NIK sudah terdaftar di sistem (duplikat terdeteksi via HMAC).');
        }

        if (EmploymentPeriod::query()
            ->where('company_id', $company->id)
            ->where('employee_number', $empNo)
            ->exists()) {
            throw new DomainException("employee_number|Nomor karyawan {$empNo} sudah digunakan.");
        }

        DB::transaction(function () use ($company, $empNo, $fullName, $nikPack, $gender, $birthDate, $hireDate, $activeStatusId): void {
            $employee = Employee::query()->create([
                'full_name' => substr($fullName, 0, 150),
                'nik_encrypted' => $nikPack['encrypted'],
                'nik_hash' => $nikPack['hash'],
                'nik_last4' => $nikPack['last4'],
                'birth_date' => $birthDate,
                'gender' => $gender,
            ]);

            EmploymentPeriod::query()->create([
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'employee_number' => $empNo,
                'hire_date' => $hireDate,
                'employment_status_id' => $activeStatusId,
                'is_rehire' => false,
            ]);
        });
    }
}
