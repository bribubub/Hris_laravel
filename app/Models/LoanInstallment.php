<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanInstallment extends Model
{
    protected $table = 'loan_installments';

    public $timestamps = false;

    protected $fillable = [
        'loan_id',
        'installment_no',
        'due_month',
        'principal_portion',
        'interest_portion',
        'total_amount',
        'status',
        'payslip_id',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'installment_no' => 'integer',
            'due_month' => 'date',
            'principal_portion' => 'float',
            'interest_portion' => 'float',
            'total_amount' => 'float',
            'paid_at' => 'datetime',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class, 'loan_id');
    }
}
