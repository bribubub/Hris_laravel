<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReimbursementPolicy extends Model
{
    protected $table = 'reimbursement_policies';

    protected $fillable = [
        'reimbursement_type_id',
        'job_level_id',
        'annual_limit_amount',
        'max_per_claim_amount',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'annual_limit_amount' => 'float',
            'max_per_claim_amount' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function reimbursementType(): BelongsTo
    {
        return $this->belongsTo(ReimbursementType::class, 'reimbursement_type_id');
    }

    public function jobLevel(): BelongsTo
    {
        return $this->belongsTo(JobLevel::class, 'job_level_id');
    }
}
