<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Holiday extends Model
{
    protected $table = 'holidays';

    /**
     * Never include STORED GENERATED column (scope_branch_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'holiday_date',
        'name',
        'is_national',
        'is_mass_leave',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'date',
            'is_national' => 'boolean',
            'is_mass_leave' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
