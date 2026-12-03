<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Training extends Model
{
    protected $table = 'trainings';

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'code',
        'title',
        'provider',
        'training_type',
        'start_date',
        'end_date',
        'cost_per_participant',
        'has_bond',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'cost_per_participant' => 'float',
            'has_bond' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(TrainingEnrollment::class, 'training_id')->orderByDesc('id');
    }
}
