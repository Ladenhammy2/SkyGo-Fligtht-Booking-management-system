<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\CurrencyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'symbol', 'precision', 'status', 'company_id'])]
class Currency extends Model
{
    /** @use HasFactory<CurrencyFactory> */
    use Auditable, HasFactory, TracksCompany;

    /** @return HasMany<ExchangeRate, $this> */
    public function ratesAsBase(): HasMany
    {
        return $this->hasMany(ExchangeRate::class, 'base_code', 'code');
    }

    /** @return HasMany<ExchangeRate, $this> */
    public function ratesAsQuote(): HasMany
    {
        return $this->hasMany(ExchangeRate::class, 'quote_code', 'code');
    }
}
