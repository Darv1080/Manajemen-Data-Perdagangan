<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $fillable = ['iso_code', 'name', 'region'];

    public function reporterRecords(): HasMany
    {
        return $this->hasMany(TradeRecord::class, 'reporter_country_id');
    }

    public function partnerRecords(): HasMany
    {
        return $this->hasMany(TradeRecord::class, 'partner_country_id');
    }
}
