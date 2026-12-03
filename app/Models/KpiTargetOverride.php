<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiTargetOverride extends Model
{
    protected $table = 'kpi_target_overrides';

    public $timestamps = false;

    /**
     * Never include STORED GENERATED columns (scope_branch_id, scope_dept_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'kpi_template_item_id',
        'branch_id',
        'department_id',
        'override_target',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'override_target' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function templateItem(): BelongsTo
    {
        return $this->belongsTo(KpiTemplateItem::class, 'kpi_template_item_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
