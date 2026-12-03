<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAssignment extends Model
{
    protected $table = 'asset_assignments';

    public const UPDATED_AT = null;

    /**
     * Never include STORED GENERATED column (active_asset_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_asset_id',
        'employment_period_id',
        'assigned_at',
        'returned_at',
        'condition_on_assign',
        'condition_on_return',
        'handover_file_id',
        'return_file_id',
        'assigned_by',
        'received_back_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'date',
            'returned_at' => 'date',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(CompanyAsset::class, 'company_asset_id');
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function handoverFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'handover_file_id');
    }

    public function returnFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'return_file_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function receivedBackBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_back_by');
    }
}
