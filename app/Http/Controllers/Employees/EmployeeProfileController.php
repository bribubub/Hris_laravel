<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\DocumentType;
use App\Models\EducationHistory;
use App\Models\Employee;
use App\Models\EmployeeAddress;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeBpjs;
use App\Models\EmployeeCertification;
use App\Models\EmployeeContact;
use App\Models\EmployeeDocument;
use App\Models\EmployeeFamily;
use App\Models\EmployeeTaxProfile;
use App\Models\WorkExperience;
use App\Services\Security\PiiCipher;
use App\Services\Security\SecurityLogger;
use App\Services\Storage\PrivateFileService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Manages all `employee_id`-bound individual records:
 * contacts, addresses, families, private documents, education, work experiences,
 * certifications, effective-dated tax profiles, BPJS cards, and bank accounts.
 */
class EmployeeProfileController extends Controller
{
    public function __construct(
        private readonly PiiCipher $piiCipher,
        private readonly SecurityLogger $securityLogger,
        private readonly PrivateFileService $fileService,
    ) {}

    public function storeContact(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'contact_type_id' => ['required', 'integer', 'exists:lookup_values,id'],
            'contact_value' => ['required', 'string', 'max:200'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'relationship_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'is_primary' => ['boolean'],
            'is_emergency_contact' => ['boolean'],
            'emergency_priority' => ['nullable', 'integer', 'between:1,10'],
        ]);

        $contact = $employee->contacts()->create([
            'contact_type_id' => (int) $validated['contact_type_id'],
            'contact_value' => trim($validated['contact_value']),
            'contact_name' => ! empty($validated['contact_name']) ? trim($validated['contact_name']) : null,
            'relationship_id' => $validated['relationship_id'] ?? null,
            'is_primary' => (bool) ($validated['is_primary'] ?? false),
            'is_emergency_contact' => (bool) ($validated['is_emergency_contact'] ?? false),
            'emergency_priority' => $validated['emergency_priority'] ?? null,
        ]);

        $this->audit($request, 'create', 'employee_contacts', $contact->id);

        return back()->with('success', 'Kontak karyawan berhasil ditambahkan.');
    }

    public function destroyContact(Request $request, EmployeeContact $contact): RedirectResponse
    {
        $id = $contact->id;
        $contact->delete();
        $this->audit($request, 'soft_delete', 'employee_contacts', $id);

        return back()->with('success', 'Kontak dihapus.');
    }

    public function storeAddress(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'address_type' => ['required', Rule::in(['ktp', 'domicile', 'other'])],
            'address_line' => ['required', 'string', 'max:1000'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'postal_code' => ['nullable', 'string', 'max:15'],
            'is_primary' => ['boolean'],
        ]);

        $address = $employee->addresses()->create([
            'address_type' => $validated['address_type'],
            'address_line' => trim($validated['address_line']),
            'province_id' => $validated['province_id'] ?? null,
            'city_id' => $validated['city_id'] ?? null,
            'postal_code' => ! empty($validated['postal_code']) ? trim($validated['postal_code']) : null,
            'is_primary' => (bool) ($validated['is_primary'] ?? false),
        ]);

        $this->audit($request, 'create', 'employee_addresses', $address->id);

        return back()->with('success', 'Alamat karyawan berhasil ditambahkan.');
    }

    public function destroyAddress(Request $request, EmployeeAddress $address): RedirectResponse
    {
        $id = $address->id;
        $address->delete();
        $this->audit($request, 'soft_delete', 'employee_addresses', $id);

        return back()->with('success', 'Alamat dihapus.');
    }

    public function storeFamily(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'relationship_id' => ['required', 'integer', 'exists:lookup_values,id'],
            'full_name' => ['required', 'string', 'max:180'],
            'nik' => ['nullable', 'string', 'max:32'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender_id' => ['nullable', 'integer', 'exists:lookup_values,id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_bpjs_covered' => ['boolean'],
            'is_ptkp_dependent' => ['boolean'],
            'is_emergency_contact' => ['boolean'],
        ]);

        $nikData = ['encrypted' => null, 'hash' => null, 'last4' => null];
        if (! empty($validated['nik'])) {
            $nikData = $this->piiCipher->pack($validated['nik']);
        }

        $family = $employee->families()->create([
            'relationship_id' => (int) $validated['relationship_id'],
            'full_name' => trim($validated['full_name']),
            'nik_encrypted' => $nikData['encrypted'],
            'nik_hash' => $nikData['hash'],
            'nik_last4' => $nikData['last4'],
            'birth_date' => $validated['birth_date'] ?? null,
            'gender_id' => $validated['gender_id'] ?? null,
            'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            'is_bpjs_covered' => (bool) ($validated['is_bpjs_covered'] ?? false),
            'is_ptkp_dependent' => (bool) ($validated['is_ptkp_dependent'] ?? false),
            'is_emergency_contact' => (bool) ($validated['is_emergency_contact'] ?? false),
        ]);

        $this->audit($request, 'create', 'employee_families', $family->id);

        return back()->with('success', 'Anggota keluarga berhasil ditambahkan.');
    }

    public function destroyFamily(Request $request, EmployeeFamily $family): RedirectResponse
    {
        $id = $family->id;
        $family->delete();
        $this->audit($request, 'soft_delete', 'employee_families', $id);

        return back()->with('success', 'Data keluarga dihapus.');
    }

    public function storeDocument(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'document_type_id' => ['required', 'integer', 'exists:document_types,id'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'document_number' => ['nullable', 'string', 'max:100'],
            'issued_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $docType = DocumentType::query()->findOrFail((int) $validated['document_type_id']);
        $companyId = $employee->employmentPeriods()->orderByDesc('id')->value('company_id');

        $stored = $this->fileService->store(
            file: $request->file('file'),
            category: 'employee_document',
            companyId: $companyId,
            uploadedBy: $request->user()->id,
            retentionMonths: $docType->retention_months,
        );

        $doc = $employee->documents()->create([
            'document_type_id' => $docType->id,
            'file_id' => $stored->id,
            'document_number' => ! empty($validated['document_number']) ? trim($validated['document_number']) : null,
            'issued_at' => $validated['issued_at'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit($request, 'upload_document', 'employee_documents', $doc->id, $companyId);

        return back()->with('success', "Dokumen {$docType->label_id} berhasil diunggah ke penyimpanan privat.");
    }

    public function verifyDocument(Request $request, EmployeeDocument $document): RedirectResponse
    {
        $document->verified_by = $request->user()->id;
        $document->verified_at = now();
        $document->save();

        $this->audit($request, 'verify', 'employee_documents', $document->id);

        return back()->with('success', 'Dokumen berhasil diverifikasi.');
    }

    public function destroyDocument(Request $request, EmployeeDocument $document): RedirectResponse
    {
        $id = $document->id;
        $document->delete();
        $this->audit($request, 'soft_delete', 'employee_documents', $id);

        return back()->with('success', 'Dokumen dihapus.');
    }

    public function storeEducation(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'education_level_id' => ['required', 'integer', 'exists:lookup_values,id'],
            'institution_name' => ['required', 'string', 'max:200'],
            'major' => ['nullable', 'string', 'max:150'],
            'start_year' => ['nullable', 'integer', 'between:1950,2100'],
            'end_year' => ['nullable', 'integer', 'between:1950,2100', 'gte:start_year'],
            'gpa' => ['nullable', 'numeric', 'between:0,4'],
        ]);

        $edu = $employee->educationHistory()->create($validated);
        $this->audit($request, 'create', 'education_history', $edu->id);

        return back()->with('success', 'Riwayat pendidikan berhasil ditambahkan.');
    }

    public function destroyEducation(Request $request, EducationHistory $education): RedirectResponse
    {
        $id = $education->id;
        $education->delete();
        $this->audit($request, 'soft_delete', 'education_history', $id);

        return back()->with('success', 'Riwayat pendidikan dihapus.');
    }

    public function storeWorkExperience(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:200'],
            'position_title' => ['required', 'string', 'max:150'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'responsibilities' => ['nullable', 'string', 'max:2000'],
            'reason_for_leaving' => ['nullable', 'string', 'max:255'],
        ]);

        $exp = $employee->workExperiences()->create($validated);
        $this->audit($request, 'create', 'work_experiences', $exp->id);

        return back()->with('success', 'Pengalaman kerja berhasil ditambahkan.');
    }

    public function destroyWorkExperience(Request $request, WorkExperience $experience): RedirectResponse
    {
        $id = $experience->id;
        $experience->delete();
        $this->audit($request, 'soft_delete', 'work_experiences', $id);

        return back()->with('success', 'Pengalaman kerja dihapus.');
    }

    public function storeCertification(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'issuer' => ['required', 'string', 'max:180'],
            'credential_number' => ['nullable', 'string', 'max:100'],
            'issued_at' => ['required', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'is_mandatory' => ['boolean'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $fileId = null;
        if ($request->hasFile('file')) {
            $companyId = $employee->employmentPeriods()->orderByDesc('id')->value('company_id');
            $stored = $this->fileService->store(
                file: $request->file('file'),
                category: 'certification',
                companyId: $companyId,
                uploadedBy: $request->user()->id,
            );
            $fileId = $stored->id;
        }

        $cert = $employee->certifications()->create([
            'name' => trim($validated['name']),
            'issuer' => trim($validated['issuer']),
            'credential_number' => ! empty($validated['credential_number']) ? trim($validated['credential_number']) : null,
            'issued_at' => $validated['issued_at'],
            'expires_at' => $validated['expires_at'] ?? null,
            'is_mandatory' => (bool) ($validated['is_mandatory'] ?? false),
            'file_id' => $fileId,
        ]);

        $this->audit($request, 'create', 'employee_certifications', $cert->id);

        return back()->with('success', 'Sertifikasi karyawan berhasil ditambahkan.');
    }

    public function destroyCertification(Request $request, EmployeeCertification $certification): RedirectResponse
    {
        $id = $certification->id;
        $certification->delete();
        $this->audit($request, 'soft_delete', 'employee_certifications', $id);

        return back()->with('success', 'Sertifikasi dihapus.');
    }

    /**
     * Effective-dated Tax Profile (NPWP encrypted + PTKP + tax_method).
     * Closes previous active profile atomically to honor `uq_emp_tax_active_emp`.
     */
    public function storeTaxProfile(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'npwp' => ['nullable', 'string', 'max:30'],
            'ptkp_status_id' => ['required', 'integer', 'exists:lookup_values,id'],
            'tax_method' => ['required', Rule::in(['gross', 'gross_up', 'net'])],
            'effective_from' => ['required', 'date'],
        ]);

        $newStart = Carbon::parse($validated['effective_from']);

        $activeProfile = $employee->taxProfiles()->whereNull('effective_to')->first();
        if ($activeProfile !== null && $newStart->lte($activeProfile->effective_from)) {
            throw ValidationException::withMessages([
                'effective_from' => 'Tanggal efektif harus setelah profil pajak aktif saat ini ('.$activeProfile->effective_from->toDateString().').',
            ]);
        }

        $npwpPacked = ['encrypted' => null, 'hash' => null, 'last4' => null];
        if (! empty($validated['npwp'])) {
            $npwpPacked = $this->piiCipher->pack($validated['npwp']);

            $duplicateNpwp = EmployeeTaxProfile::query()
                ->where('active_npwp_hash', $npwpPacked['hash'])
                ->where('employee_id', '!=', $employee->id)
                ->exists();

            if ($duplicateNpwp) {
                throw ValidationException::withMessages([
                    'npwp' => 'NPWP tersebut sudah digunakan oleh profil pajak aktif karyawan lain.',
                ]);
            }
        }

        $profile = DB::transaction(function () use ($employee, $activeProfile, $validated, $newStart, $npwpPacked): EmployeeTaxProfile {
            if ($activeProfile !== null) {
                $activeProfile->effective_to = $newStart->copy()->subDay()->toDateString();
                $activeProfile->save();
            }

            return EmployeeTaxProfile::query()->create([
                'employee_id' => $employee->id,
                'npwp_encrypted' => $npwpPacked['encrypted'],
                'npwp_hash' => $npwpPacked['hash'],
                'npwp_last4' => $npwpPacked['last4'],
                'ptkp_status_id' => (int) $validated['ptkp_status_id'],
                'tax_method' => $validated['tax_method'],
                'effective_from' => $newStart->toDateString(),
                'effective_to' => null,
            ]);
        });

        $this->audit($request, 'create', 'employee_tax_profiles', $profile->id);

        return back()->with('success', 'Profil pajak (PTKP/NPWP) berhasil disimpan.');
    }

    /**
     * Enrolls or replaces an active BPJS card for a specific program (JKN/JHT/JP/JKK/JKM).
     */
    public function storeBpjs(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'bpjs_program_code' => ['required', 'string', 'exists:bpjs_programs,code'],
            'card_number' => ['required', 'string', 'min:5', 'max:50'],
            'enrolled_at' => ['required', 'date'],
        ]);

        $packed = $this->piiCipher->pack($validated['card_number']);

        $bpjs = DB::transaction(function () use ($employee, $validated, $packed): EmployeeBpjs {
            // Deactivate any previous active card for the same BPJS program
            $existingActive = $employee->bpjsRecords()
                ->where('bpjs_program_code', $validated['bpjs_program_code'])
                ->where('is_active', true)
                ->first();

            if ($existingActive !== null) {
                $existingActive->is_active = false;
                $existingActive->terminated_at = Carbon::parse($validated['enrolled_at'])->lt($existingActive->enrolled_at)
                    ? $existingActive->enrolled_at->toDateString()
                    : $validated['enrolled_at'];
                $existingActive->save();
            }

            return EmployeeBpjs::query()->create([
                'employee_id' => $employee->id,
                'bpjs_program_code' => $validated['bpjs_program_code'],
                'card_number_encrypted' => $packed['encrypted'],
                'card_number_hash' => $packed['hash'],
                'card_number_last4' => $packed['last4'],
                'enrolled_at' => $validated['enrolled_at'],
                'terminated_at' => null,
                'is_active' => true,
            ]);
        });

        $this->audit($request, 'create', 'employee_bpjs', $bpjs->id);

        return back()->with('success', "Kepesertaan BPJS {$bpjs->bpjs_program_code} berhasil disimpan.");
    }

    /**
     * Adds an encrypted bank account while protecting `uq_emp_bank_single_primary`.
     */
    public function storeBankAccount(Request $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'bank_id' => ['required', 'integer', 'exists:banks,id'],
            'account_holder_name' => ['required', 'string', 'max:180'],
            'account_number' => ['required', 'string', 'min:5', 'max:40'],
            'branch_name' => ['nullable', 'string', 'max:150'],
            'is_primary' => ['boolean'],
        ]);

        $packed = $this->piiCipher->pack($validated['account_number']);

        $duplicate = $employee->bankAccounts()
            ->where('bank_id', (int) $validated['bank_id'])
            ->where('active_account_hash', $packed['hash'])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'account_number' => 'Nomor rekening pada bank tersebut sudah terdaftar.',
            ]);
        }

        $makePrimary = (bool) ($validated['is_primary'] ?? false) || ! $employee->bankAccounts()->exists();

        $account = DB::transaction(function () use ($employee, $validated, $packed, $makePrimary): EmployeeBankAccount {
            if ($makePrimary) {
                $employee->bankAccounts()
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            return EmployeeBankAccount::query()->create([
                'employee_id' => $employee->id,
                'bank_id' => (int) $validated['bank_id'],
                'account_holder_name' => trim($validated['account_holder_name']),
                'account_number_encrypted' => $packed['encrypted'],
                'account_number_hash' => $packed['hash'],
                'account_number_last4' => $packed['last4'],
                'branch_name' => ! empty($validated['branch_name']) ? trim($validated['branch_name']) : null,
                'is_primary' => $makePrimary,
            ]);
        });

        $this->audit($request, 'create', 'employee_bank_accounts', $account->id);

        return back()->with('success', 'Rekening bank karyawan berhasil ditambahkan.');
    }

    public function destroyBankAccount(Request $request, EmployeeBankAccount $bankAccount): RedirectResponse
    {
        $id = $bankAccount->id;
        $bankAccount->delete();
        $this->audit($request, 'soft_delete', 'employee_bank_accounts', $id);

        return back()->with('success', 'Rekening bank dihapus.');
    }

    private function audit(Request $request, string $action, string $table, int $entityId, ?int $companyId = null): void
    {
        $this->securityLogger->logAudit(
            actorUserId: $request->user()->id,
            action: $action,
            entityTable: $table,
            entityId: $entityId,
            companyId: $companyId,
            request: $request,
        );
    }
}
