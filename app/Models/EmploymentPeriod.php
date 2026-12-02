<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Employment lifecycle tenure (supports Rehire without colliding NIK or corrupting tax history).
 */
class EmploymentPeriod extends Model
{
    use SoftDeletes;

    protected $table = 'employment_periods';

    /**
     * Never include STORED GENERATED columns (active_employee_number, active_company_emp_key).
     *
     * @var list<string>
     */
    protected $fillable = [
        'public_id',
        'company_id',
        'employee_id',
        'employee_number',
        'hire_date',
        'probation_end_date',
        'termination_date',
        'employment_status_id',
        'is_rehire',
        'rehire_from_period_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $period): void {
            if (empty($period->public_id)) {
                $period->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'probation_end_date' => 'date',
            'termination_date' => 'date',
            'is_rehire' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function employmentStatus(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'employment_status_id');
    }

    public function rehireFromPeriod(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rehire_from_period_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeAssignment::class, 'employment_period_id');
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(EmployeeAssignment::class, 'employment_period_id')
            ->whereNull('effective_to');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'employment_period_id');
    }

    public function disciplinaryActions(): HasMany
    {
        return $this->hasMany(DisciplinaryAction::class, 'employment_period_id');
    }
}
