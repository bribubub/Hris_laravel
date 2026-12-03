<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReimbursementType extends Model
{
    protected $table = 'reimbursement_types';

    protected $fillable = [
        'company_id',
        'code',
        'label_id',
        'label_en',
        'has_annual_limit',
        'payout_method',
        'is_taxable',
        'requires_receipt',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'has_annual_limit' => 'boolean',
            'is_taxable' => 'boolean',
            'requires_receipt' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function policies(): HasMany
    {
        return $this->hasMany(ReimbursementPolicy::class, 'reimbursement_type_id');
    }
}
