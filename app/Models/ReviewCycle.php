<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReviewCycle extends Model
{
    protected $table = 'review_cycles';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'cycle_type',
        'period_start_date',
        'period_end_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'period_start_date' => 'date',
            'period_end_date' => 'date',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function appraisals(): HasMany
    {
        return $this->hasMany(Appraisal::class, 'review_cycle_id')->orderByDesc('id');
    }
}
