<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RatingScale extends Model
{
    protected $table = 'rating_scales';

    public $timestamps = false;

    protected $fillable = [
        'company_id',
        'grade_code',
        'label_id',
        'label_en',
        'min_score',
        'max_score',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_score' => 'float',
            'max_score' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
