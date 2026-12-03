<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyAsset extends Model
{
    use SoftDeletes;

    protected $table = 'company_assets';

    /**
     * Never include STORED GENERATED column (active_asset_tag).
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'asset_category_id',
        'asset_tag',
        'name',
        'serial_number',
        'purchase_date',
        'purchase_price',
        'asset_status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'purchase_price' => 'float',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'company_asset_id')->orderByDesc('id');
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class, 'company_asset_id')->whereNull('returned_at');
    }
}
