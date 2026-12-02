<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeBpjs extends Model
{
    use SoftDeletes;

    protected $table = 'employee_bpjs';

    /**
     * Never include STORED GENERATED column (active_program_key).
     *
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'bpjs_program_code',
        'card_number_encrypted',
        'card_number_hash',
        'card_number_last4',
        'enrolled_at',
        'terminated_at',
        'is_active',
    ];

    protected $hidden = [
        'card_number_encrypted',
        'card_number_hash',
    ];

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'date',
            'terminated_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
