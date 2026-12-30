<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TradeRecord extends Model
{
    protected $fillable = [
        'reporter_country_id',
        'partner_country_id',
        'product_id',
        'year',
        'trade_type',
        'data_source_id',
        'current_version_id',
        'lock_version',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'reporter_country_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'partner_country_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(TradeRecordVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TradeRecordVersion::class)->orderByDesc('version_number');
    }

    public function latestVersion()
    {
        return $this->hasOne(TradeRecordVersion::class)->ofMany('version_number', 'max');
    }

    public function pendingVersion()
    {
        return $this->hasOne(TradeRecordVersion::class)
            ->where('status', 'pending_verification')
            ->latestOfMany('version_number');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('current_version_id')
            ->whereHas('currentVersion', fn (Builder $q) => $q->where('status', 'approved')->where('is_published', true));
    }

    public function scopeForSource(Builder $query, int $dataSourceId): Builder
    {
        return $query->where('data_source_id', $dataSourceId);
    }
}
