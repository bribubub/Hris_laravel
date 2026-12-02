<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DisciplinaryAction extends Model
{
    use SoftDeletes;

    protected $table = 'disciplinary_actions';

    protected $fillable = [
        'employment_period_id',
        'disciplinary_type_id',
        'reference_number',
        'effective_from',
        'valid_until',
        'reason',
        'issued_by',
        'file_id',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    public function employmentPeriod(): BelongsTo
    {
        return $this->belongsTo(EmploymentPeriod::class, 'employment_period_id');
    }

    public function disciplinaryType(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'disciplinary_type_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
