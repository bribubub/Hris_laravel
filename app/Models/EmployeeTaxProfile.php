<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeTaxProfile extends Model
{
    use SoftDeletes;

    protected $table = 'employee_tax_profiles';

    /**
     * Never include STORED GENERATED columns (active_employee_id, active_npwp_hash).
     *
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'npwp_encrypted',
        'npwp_hash',
        'npwp_last4',
        'ptkp_status_id',
        'tax_method',
        'effective_from',
        'effective_to',
    ];

    protected $hidden = [
        'npwp_encrypted',
        'npwp_hash',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function ptkpStatus(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'ptkp_status_id');
    }
}
