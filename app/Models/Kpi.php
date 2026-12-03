<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kpi extends Model
{
    protected $table = 'kpis';

    public $timestamps = false;

    protected $fillable = [
        'appraisal_id',
        'kpi_definition_id',
        'kpi_template_item_id',
        'target_value_snapshot',
        'weight_pct_snapshot',
        'actual_value',
        'achievement_pct',
        'weighted_score',
    ];

    protected function casts(): array
    {
        return [
            'target_value_snapshot' => 'float',
            'weight_pct_snapshot' => 'float',
            'actual_value' => 'float',
            'achievement_pct' => 'float',
            'weighted_score' => 'float',
        ];
    }

    public function appraisal(): BelongsTo
    {
        return $this->belongsTo(Appraisal::class, 'appraisal_id');
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(KpiDefinition::class, 'kpi_definition_id');
    }

    public function templateItem(): BelongsTo
    {
        return $this->belongsTo(KpiTemplateItem::class, 'kpi_template_item_id');
    }

    public function progressEntries(): HasMany
    {
        return $this->hasMany(KpiProgress::class, 'kpi_id')->orderByDesc('recorded_at')->orderByDesc('id');
    }
}
