<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiTemplateItem extends Model
{
    protected $table = 'kpi_template_items';

    public $timestamps = false;

    protected $fillable = [
        'kpi_template_id',
        'kpi_definition_id',
        'default_target',
        'weight_pct',
    ];

    protected function casts(): array
    {
        return [
            'default_target' => 'float',
            'weight_pct' => 'float',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(KpiTemplate::class, 'kpi_template_id');
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(KpiDefinition::class, 'kpi_definition_id');
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(KpiTargetOverride::class, 'kpi_template_item_id')->orderByDesc('effective_from');
    }
}
