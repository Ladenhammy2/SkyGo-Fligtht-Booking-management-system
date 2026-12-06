<?php

namespace App\Models;

use Database\Factories\AncillaryPriceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ancillary_id', 'route_id', 'seat_type', 'fare_family_id', 'currency_code', 'amount_minor', 'status'])]
class AncillaryPrice extends Model
{
    /** @use HasFactory<AncillaryPriceFactory> */
    use HasFactory;

    /** @return BelongsTo<Ancillary, $this> */
    public function ancillary(): BelongsTo
    {
        return $this->belongsTo(Ancillary::class);
    }

    /** @return BelongsTo<Route, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /** @return BelongsTo<FareFamily, $this> */
    public function fareFamily(): BelongsTo
    {
        return $this->belongsTo(FareFamily::class);
    }

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }
}
