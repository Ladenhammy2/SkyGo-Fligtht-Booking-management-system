<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['hold_id', 'flight_inventory_id', 'qty'])]
class HoldItem extends Model
{
    /** @return BelongsTo<Hold, $this> */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(Hold::class);
    }

    /** @return BelongsTo<FlightInventory, $this> */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(FlightInventory::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }
}
