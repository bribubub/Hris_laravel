<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeContact extends Model
{
    use SoftDeletes;

    protected $table = 'employee_contacts';

    protected $fillable = [
        'employee_id',
        'contact_type_id',
        'contact_value',
        'contact_name',
        'relationship_id',
        'is_primary',
        'is_emergency_contact',
        'emergency_priority',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_emergency_contact' => 'boolean',
            'emergency_priority' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function contactType(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'contact_type_id');
    }

    public function relationship(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'relationship_id');
    }
}
