<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RawImportRow extends Model
{
    protected $fillable = [
        'upload_batch_id',
        'source_row_number',
        'reporter_name',
        'partner_name',
        'hs_code',
        'year',
        'trade_type',
        'value_usd',
        'source_name',
        'row_fingerprint',
        'business_key_hash',
        'classification',
        'validation_errors',
        'linked_version_id',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'value_usd' => 'decimal:2',
            'validation_errors' => 'array',
        ];
    }

    public function uploadBatch(): BelongsTo
    {
        return $this->belongsTo(UploadBatch::class);
    }

    public function linkedVersion(): BelongsTo
    {
        return $this->belongsTo(TradeRecordVersion::class, 'linked_version_id');
    }
}
