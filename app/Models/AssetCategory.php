<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetCategory extends Model
{
    protected $table = 'asset_categories';

    protected $fillable = [
        'code',
        'label_id',
        'label_en',
        'requires_serial_number',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'requires_serial_number' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
