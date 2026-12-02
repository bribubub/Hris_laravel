<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Permanent individual identity (separated from employment_periods to support Rehire).
 */
class Employee extends Model
{
    use SoftDeletes;

    protected $table = 'employees';

    /**
     * Never include STORED GENERATED column (active_nik_hash).
     *
     * @var list<string>
     */
    protected $fillable = [
        'public_id',
        'full_name',
        'nickname',
        'birth_place',
        'birth_date',
        'gender_id',
        'religion_id',
        'marital_status_id',
        'blood_type',
        'nik_encrypted',
        'nik_hash',
        'nik_last4',
        'photo_file_id',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'nik_encrypted',
        'nik_hash',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $employee): void {
            if (empty($employee->public_id)) {
                $employee->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'employee_id');
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'gender_id');
    }

    public function religion(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'religion_id');
    }

    public function maritalStatus(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'marital_status_id');
    }

    public function photoFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(EmployeeContact::class, 'employee_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(EmployeeAddress::class, 'employee_id');
    }

    public function families(): HasMany
    {
        return $this->hasMany(EmployeeFamily::class, 'employee_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class, 'employee_id');
    }

    public function educationHistory(): HasMany
    {
        return $this->hasMany(EducationHistory::class, 'employee_id');
    }

    public function workExperiences(): HasMany
    {
        return $this->hasMany(WorkExperience::class, 'employee_id');
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(EmployeeCertification::class, 'employee_id');
    }

    public function taxProfiles(): HasMany
    {
        return $this->hasMany(EmployeeTaxProfile::class, 'employee_id');
    }

    public function bpjsRecords(): HasMany
    {
        return $this->hasMany(EmployeeBpjs::class, 'employee_id');
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(EmployeeBankAccount::class, 'employee_id');
    }

    public function employmentPeriods(): HasMany
    {
        return $this->hasMany(EmploymentPeriod::class, 'employee_id');
    }
}
