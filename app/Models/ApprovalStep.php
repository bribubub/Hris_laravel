<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalStep extends Model
{
    protected $table = 'approval_steps';

    public const UPDATED_AT = null;

    protected $fillable = [
        'approval_flow_id',
        'step_order',
        'approver_source',
        'required_permission_id',
        'specific_user_id',
        'condition_json',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'condition_json' => 'array',
        ];
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(ApprovalFlow::class, 'approval_flow_id');
    }

    public function requiredPermission(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'required_permission_id');
    }

    public function specificUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'specific_user_id');
    }
}
