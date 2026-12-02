<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use SoftDeletes;

    protected $table = 'branches';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'time_zone',
        'jkk_risk_level',
        'city_id',
        'address',
        'is_head_office',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'jkk_risk_level' => 'integer',
            'is_head_office' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    public function officeLocations(): HasMany
    {
        return $this->hasMany(OfficeLocation::class, 'branch_id');
    }
}
