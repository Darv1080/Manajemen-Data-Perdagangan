<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UploadBatch extends Model
{
    protected $fillable = [
        'uploaded_by',
        'filename',
        'file_hash',
        'format',
        'total_rows',
        'valid_rows',
        'duplicate_rows',
        'revision_rows',
        'invalid_rows',
        'status',
        'validation_summary',
    ];

    protected function casts(): array
    {
        return [
            'validation_summary' => 'array',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function rawRows(): HasMany
    {
        return $this->hasMany(RawImportRow::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TradeRecordVersion::class);
    }
}
