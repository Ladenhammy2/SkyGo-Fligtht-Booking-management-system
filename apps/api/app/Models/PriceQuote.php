<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\PriceQuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable quote snapshot. Rows are created once and never updated —
 * expiry is read, not written. Bookings consume `lines` verbatim.
 */
#[Fillable(['company_id', 'quote_key', 'currency_code', 'base_minor', 'taxes_minor', 'discount_minor', 'total_minor', 'pax', 'legs', 'lines', 'promo_code_id', 'expires_at'])]
class PriceQuote extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<PriceQuoteFactory> */
    use HasFactory;

    use Prunable;

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $days = (int) config('operations.retention.price_quotes_days', 7);

        return static::query()->withoutGlobalScopes()
            ->where('expires_at', '<', now('UTC')->subDays($days));
    }

    /** @return BelongsTo<PromoCode, $this> */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    protected function casts(): array
    {
        return [
            'base_minor' => 'integer',
            'taxes_minor' => 'integer',
            'discount_minor' => 'integer',
            'total_minor' => 'integer',
            'pax' => 'array',
            'legs' => 'array',
            'lines' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
