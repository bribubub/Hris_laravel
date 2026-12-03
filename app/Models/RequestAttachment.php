<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestAttachment extends Model
{
    protected $table = 'request_attachments';

    public const UPDATED_AT = null;

    protected $fillable = [
        'request_id',
        'file_id',
        'caption',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
