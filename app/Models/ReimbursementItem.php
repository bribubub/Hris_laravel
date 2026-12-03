<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReimbursementItem extends Model
{
    protected $table = 'reimbursement_items';

    public const UPDATED_AT = null;

    protected $fillable = [
        'reimbursement_request_id',
        'expense_date',
        'merchant_name',
        'description',
        'claimed_amount',
        'approved_amount',
        'receipt_file_id',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'claimed_amount' => 'float',
            'approved_amount' => 'float',
        ];
    }

    public function receiptFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'receipt_file_id');
    }
}
