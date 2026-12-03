<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LifecycleChecklistTemplate extends Model
{
    protected $table = 'lifecycle_checklist_templates';

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'stage',
        'title',
        'description',
        'pic_role_id',
        'is_blocking',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_blocking' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function picRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'pic_role_id');
    }
}
