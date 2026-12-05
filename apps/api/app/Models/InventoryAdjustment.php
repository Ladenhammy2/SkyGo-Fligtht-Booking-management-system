<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\InventoryAdjustmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'flight_inventory_id', 'user_id', 'delta',
    'authorized_before', 'authorized_after', 'overbooking_allowed', 'reason',
])]
class InventoryAdjustment extends Model
{
    /** @use HasFactory<InventoryAdjustmentFactory> */
    use HasFactory;

    /** @return BelongsTo<FlightInventory, $this> */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(FlightInventory::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'delta' => 'integer',
            'authorized_before' => 'integer',
            'authorized_after' => 'integer',
            'overbooking_allowed' => 'boolean',
        ];
    }
}
