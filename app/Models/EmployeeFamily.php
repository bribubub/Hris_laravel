<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeFamily extends Model
{
    use SoftDeletes;

    protected $table = 'employee_families';

    protected $fillable = [
        'employee_id',
        'relationship_id',
        'full_name',
        'nik_encrypted',
        'nik_hash',
        'nik_last4',
        'birth_date',
        'gender_id',
        'phone',
        'is_bpjs_covered',
        'is_ptkp_dependent',
        'is_emergency_contact',
        'emergency_priority',
    ];

    protected $hidden = [
        'nik_encrypted',
        'nik_hash',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_bpjs_covered' => 'boolean',
            'is_ptkp_dependent' => 'boolean',
            'is_emergency_contact' => 'boolean',
            'emergency_priority' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function relationship(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'relationship_id');
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'gender_id');
    }
}
