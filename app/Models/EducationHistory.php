<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EducationHistory extends Model
{
    use SoftDeletes;

    protected $table = 'education_history';

    protected $fillable = [
        'employee_id',
        'education_level_id',
        'institution_name',
        'major',
        'start_year',
        'end_year',
        'gpa',
        'certificate_file_id',
    ];

    protected function casts(): array
    {
        return [
            'start_year' => 'integer',
            'end_year' => 'integer',
            'gpa' => 'float',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function educationLevel(): BelongsTo
    {
        return $this->belongsTo(LookupValue::class, 'education_level_id');
    }

    public function certificateFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'certificate_file_id');
    }
}
