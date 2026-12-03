<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Setting extends Model
{
    protected $table = 'settings';

    public const CREATED_AT = null;

    /**
     * Never include STORED GENERATED column (scope_company_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'setting_key',
        'setting_value',
        'value_type',
        'description',
        'updated_by',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
