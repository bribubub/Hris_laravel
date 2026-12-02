<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Company extends Model
{
    use SoftDeletes;

    protected $table = 'companies';

    protected $fillable = [
        'public_id',
        'code',
        'name',
        'legal_name',
        'npwp_encrypted',
        'npwp_hash',
        'npwp_last4',
        'default_jkk_risk_level',
        'default_tax_method',
        'address',
        'phone',
        'email',
        'is_active',
    ];

    protected $hidden = [
        'npwp_encrypted',
        'npwp_hash',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $company): void {
            if (empty($company->public_id)) {
                $company->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'default_jkk_risk_level' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'company_id');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'company_id');
    }

    public function jobLevels(): HasMany
    {
        return $this->hasMany(JobLevel::class, 'company_id');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class, 'company_id');
    }
}
