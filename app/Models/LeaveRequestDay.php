<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequestDay extends Model
{
    protected $table = 'leave_request_days';

    public $timestamps = false;

    protected $fillable = [
        'leave_request_id',
        'work_date',
        'start_time',
        'end_time',
        'excluded_break_minutes',
        'duration_minutes',
        'is_unpaid',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'excluded_break_minutes' => 'integer',
            'duration_minutes' => 'integer',
            'is_unpaid' => 'boolean',
        ];
    }
}
