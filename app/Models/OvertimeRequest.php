<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeRequest extends Model
{
    protected $table = 'overtime_requests';

    protected $primaryKey = 'request_id';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'request_type_code',
        'work_date',
        'shift_id',
        'planned_start_at',
        'planned_end_at',
        'planned_minutes',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'planned_start_at' => 'datetime',
            'planned_end_at' => 'datetime',
            'planned_minutes' => 'integer',
        ];
    }

    public function parentRequest(): BelongsTo
    {
        return $this->belongsTo(HrRequest::class, 'request_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }
}
