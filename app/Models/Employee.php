<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Employee extends Model
{
    use SoftDeletes;

    protected $table = 'employees';

    protected $fillable = [
        'public_id',
        'full_name',
        'nickname',
        'birth_place',
        'birth_date',
        'gender_id',
        'religion_id',
        'marital_status_id',
        'blood_type',
        'nik_encrypted',
        'nik_hash',
        'nik_last4',
        'photo_file_id',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'nik_encrypted',
        'nik_hash',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $employee): void {
            if (empty($employee->public_id)) {
                $employee->public_id = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'employee_id');
    }
}
