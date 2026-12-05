<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\ExchangeRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['base_code', 'quote_code', 'rate', 'effective_from', 'effective_to', 'company_id'])]
class ExchangeRate extends Model
{
    /** @use HasFactory<ExchangeRateFactory> */
    use Auditable, HasFactory, TracksCompany;

    /** @return BelongsTo<Currency, $this> */
    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_code', 'code');
    }

    /** @return BelongsTo<Currency, $this> */
    public function quoteCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'quote_code', 'code');
    }

    /**
     * The rate in force at a moment: latest effective_from that has started
     * and (when effective_to is set) not yet ended.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeEffectiveAt(Builder $query, string $base, string $quote, string $at): Builder
    {
        return $query->where('base_code', $base)
            ->where('quote_code', $quote)
            ->where('effective_from', '<=', $at)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $at))
            ->orderByDesc('effective_from');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:8',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }
}
