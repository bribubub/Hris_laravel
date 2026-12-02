<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeBankAccount extends Model
{
    use SoftDeletes;

    protected $table = 'employee_bank_accounts';

    /**
     * Never include STORED GENERATED columns (active_account_hash, active_primary_employee_id).
     *
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'bank_id',
        'account_holder_name',
        'account_number_encrypted',
        'account_number_hash',
        'account_number_last4',
        'branch_name',
        'is_primary',
    ];

    protected $hidden = [
        'account_number_encrypted',
        'account_number_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class, 'bank_id');
    }
}
