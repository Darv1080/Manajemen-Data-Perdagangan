<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TradeRecordVersion extends Model
{
    public const STATUS_PENDING = 'pending_verification';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUPERSEDED = 'superseded';

    protected $fillable = [
        'trade_record_id',
        'version_number',
        'value_usd',
        'status',
        'change_type',
        'change_notes',
        'submitted_by',
        'submitted_at',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'upload_batch_id',
        'row_fingerprint',
        'is_published',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'value_usd' => 'decimal:2',
            'is_published' => 'boolean',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function tradeRecord(): BelongsTo
    {
        return $this->belongsTo(TradeRecord::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function uploadBatch(): BelongsTo
    {
        return $this->belongsTo(UploadBatch::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED)->where('is_published', true);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending Verification',
            self::STATUS_APPROVED => 'Approved (Published)',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_SUPERSEDED => 'Superseded',
            default => ucfirst($this->status),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'bg-amber-100 text-amber-800 border-amber-200',
            self::STATUS_APPROVED => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            self::STATUS_REJECTED => 'bg-rose-100 text-rose-800 border-rose-200',
            self::STATUS_SUPERSEDED => 'bg-slate-100 text-slate-600 border-slate-200',
            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }
}
