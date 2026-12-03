<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessTripRequest extends Model
{
    protected $table = 'business_trip_requests';

    protected $primaryKey = 'request_id';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'request_type_code',
        'trip_zone',
        'destination',
        'purpose',
        'start_date',
        'end_date',
        'estimated_per_diem',
        'requested_cash_advance',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'estimated_per_diem' => 'float',
            'requested_cash_advance' => 'float',
        ];
    }
}
