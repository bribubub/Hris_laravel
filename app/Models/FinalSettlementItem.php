<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinalSettlementItem extends Model
{
    protected $table = 'final_settlement_items';

    public $timestamps = false;

    protected $fillable = [
        'final_settlement_id',
        'salary_component_id',
        'item_category',
        'description',
        'direction',
        'amount',
        'source_table',
        'source_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
        ];
    }

    public function finalSettlement(): BelongsTo
    {
        return $this->belongsTo(FinalSettlement::class, 'final_settlement_id');
    }

    public function salaryComponent(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }
}
