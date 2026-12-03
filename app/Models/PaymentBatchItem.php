<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentBatchItem extends Model
{
    protected $table = 'payment_batch_items';

    public $timestamps = false;

    protected $fillable = [
        'payment_batch_id',
        'employment_period_id',
        'employee_bank_account_id',
        'payslip_id',
        'reimbursement_request_id',
        'business_trip_id',
        'amount',
        'transfer_status',
        'bank_reference_no',
        'transferred_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'transferred_at' => 'datetime',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(EmployeeBankAccount::class, 'employee_bank_account_id');
    }
}
