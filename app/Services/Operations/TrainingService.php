<?php

namespace App\Services\Operations;

use App\Models\EmployeeCertification;
use App\Models\EmploymentPeriod;
use App\Models\Training;
use App\Models\TrainingBond;
use App\Models\TrainingEnrollment;
use App\Models\User;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Training, Enrollment, Auto-Certification & Training Bond Service (Modul 10).
 */
class TrainingService
{
    public function __construct(
        private readonly PrivateFileService $privateFiles,
        private readonly SecurityLogger $securityLogger,
    ) {}

    /**
     * Enroll an employment period into a training program and optionally create a training bond.
     *
     * @param  array<string, mixed>  $bondData
     */
    public function enroll(
        Training $training,
        EmploymentPeriod $period,
        array $bondData,
        User $actor,
        ?UploadedFile $agreementFile = null
    ): TrainingEnrollment {
        if ($period->company_id !== $training->company_id) {
            throw new DomainException('Karyawan tidak berada di perusahaan yang sama dengan program pelatihan ini.');
        }

        if (TrainingEnrollment::query()
            ->where('training_id', $training->id)
            ->where('employment_period_id', $period->id)
            ->exists()) {
            throw new DomainException('Karyawan sudah terdaftar pada pelatihan ini.');
        }

        return DB::transaction(function () use ($training, $period, $bondData, $actor, $agreementFile): TrainingEnrollment {
            $enrollment = TrainingEnrollment::query()->create([
                'training_id' => $training->id,
                'employment_period_id' => $period->id,
                'status' => 'enrolled',
            ]);

            $shouldCreateBond = (bool) ($bondData['create_bond'] ?? $training->has_bond);
            if ($shouldCreateBond) {
                $bondStart = ! empty($bondData['bond_start_date'])
                    ? Carbon::parse($bondData['bond_start_date'])
                    : Carbon::parse($training->end_date)->addDay();

                $bondMonths = max(1, (int) ($bondData['bond_duration_months'] ?? 12));
                $bondEnd = ! empty($bondData['bond_end_date'])
                    ? Carbon::parse($bondData['bond_end_date'])
                    : $bondStart->copy()->addMonths($bondMonths);

                if ($bondEnd->lt($bondStart)) {
                    throw new DomainException('Tanggal akhir ikatan dinas harus sama atau setelah tanggal mulai.');
                }

                $penaltyAmount = isset($bondData['total_penalty_amount']) && $bondData['total_penalty_amount'] !== ''
                    ? (float) $bondData['total_penalty_amount']
                    : (float) $training->cost_per_participant;

                $agreementFileId = null;
                if ($agreementFile !== null) {
                    $stored = $this->privateFiles->store($agreementFile, 'training_bond_agreement', $training->company_id, $actor->id, 84);
                    $agreementFileId = $stored->id;
                }

                TrainingBond::query()->create([
                    'training_enrollment_id' => $enrollment->id,
                    'employment_period_id' => $period->id,
                    'bond_start_date' => $bondStart->toDateString(),
                    'bond_end_date' => $bondEnd->toDateString(),
                    'total_penalty_amount' => round(max(0.0, $penaltyAmount), 2),
                    'is_prorated' => (bool) ($bondData['is_prorated'] ?? true),
                    'agreement_file_id' => $agreementFileId,
                    'status' => 'active',
                ]);
            }

            $this->securityLogger->logAudit(
                $actor->id,
                'create',
                'training_enrollments',
                $enrollment->id,
                null,
                $enrollment->toArray(),
                $training->company_id
            );

            return $enrollment->fresh(['training', 'employmentPeriod.employee', 'bond']);
        });
    }

    /**
     * Update training enrollment completion status, score, and auto-create EmployeeCertification when passed.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateResult(
        TrainingEnrollment $enrollment,
        array $data,
        User $actor,
        ?UploadedFile $certFile = null
    ): TrainingEnrollment {
        $enrollment->loadMissing(['training', 'employmentPeriod.employee']);

        return DB::transaction(function () use ($enrollment, $data, $actor, $certFile): TrainingEnrollment {
            $oldValues = $enrollment->toArray();
            $status = (string) $data['status'];
            $completedAt = $status === 'completed'
                ? (! empty($data['completed_at']) ? $data['completed_at'] : now()->toDateString())
                : null;

            $certificationId = $enrollment->certification_id;

            // Auto-insert EmployeeCertification when completed & certification issuance is requested
            if ($status === 'completed' && ! empty($data['issue_certification']) && $certificationId === null) {
                $certFileId = null;
                if ($certFile !== null) {
                    $stored = $this->privateFiles->store($certFile, 'employee_certification', $enrollment->training->company_id, $actor->id, 120);
                    $certFileId = $stored->id;
                }

                $cert = EmployeeCertification::query()->create([
                    'employee_id' => $enrollment->employmentPeriod->employee_id,
                    'name' => ! empty($data['cert_name']) ? trim((string) $data['cert_name']) : $enrollment->training->title,
                    'issuer' => ! empty($data['cert_issuer'])
                        ? trim((string) $data['cert_issuer'])
                        : ($enrollment->training->provider ?? 'Internal Training'),
                    'credential_number' => ! empty($data['cert_credential_number'])
                        ? trim((string) $data['cert_credential_number'])
                        : null,
                    'issued_at' => $completedAt,
                    'expires_at' => ! empty($data['cert_expires_at']) ? $data['cert_expires_at'] : null,
                    'file_id' => $certFileId,
                    'is_mandatory' => (bool) ($data['cert_is_mandatory'] ?? false),
                ]);

                $certificationId = $cert->id;
            }

            $enrollment->update([
                'status' => $status,
                'score' => isset($data['score']) && $data['score'] !== '' ? (float) $data['score'] : $enrollment->score,
                'completed_at' => $completedAt,
                'certification_id' => $certificationId,
            ]);

            $this->securityLogger->logAudit(
                $actor->id,
                'update',
                'training_enrollments',
                $enrollment->id,
                $oldValues,
                $enrollment->fresh()->toArray(),
                $enrollment->training->company_id
            );

            return $enrollment->fresh(['training', 'employmentPeriod.employee', 'certification', 'bond']);
        });
    }

    /**
     * Calculate applicable training bond penalty as of a given termination date.
     */
    public function calculateBondPenalty(TrainingBond $bond, Carbon $asOfDate): float
    {
        if ($bond->status !== 'active') {
            return 0.0;
        }

        $start = Carbon::parse($bond->bond_start_date)->startOfDay();
        $end = Carbon::parse($bond->bond_end_date)->startOfDay();
        $check = $asOfDate->copy()->startOfDay();

        // Already fulfilled on or after bond_end_date
        if ($check->gte($end)) {
            return 0.0;
        }

        if (! $bond->is_prorated || $check->lte($start)) {
            return round((float) $bond->total_penalty_amount, 2);
        }

        $totalDays = max(1, $start->diffInDays($end));
        $remainingDays = max(0, $check->diffInDays($end));

        return round((float) $bond->total_penalty_amount * ($remainingDays / $totalDays), 2);
    }
}
