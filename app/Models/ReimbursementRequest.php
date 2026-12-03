<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReimbursementRequest extends Model
{
    protected $table = 'reimbursement_requests';

    protected $primaryKey = 'request_id';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'request_id',
        'request_type_code',
        'reimbursement_type_id',
        'business_trip_id',
        'total_claimed_amount',
        'total_approved_amount',
        'payout_status',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'total_claimed_amount' => 'float',
            'total_approved_amount' => 'float',
        ];
    }

    public function parentRequest(): BelongsTo
    {
        return $this->belongsTo(HrRequest::class, 'request_id');
    }

    public function reimbursementType(): BelongsTo
    {
        return $this->belongsTo(ReimbursementType::class, 'reimbursement_type_id');
    }

    public function businessTrip(): BelongsTo
    {
        return $this->belongsTo(BusinessTrip::class, 'business_trip_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReimbursementItem::class, 'reimbursement_request_id', 'request_id');
    }
}
