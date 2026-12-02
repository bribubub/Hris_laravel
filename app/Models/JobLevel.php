<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobLevel extends Model
{
    use SoftDeletes;

    protected $table = 'job_levels';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'rank_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rank_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class, 'job_level_id');
    }
}
