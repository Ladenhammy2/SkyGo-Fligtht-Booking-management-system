<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fleet\Enums\CabinClass;
use Database\Factories\FlightInventoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['flight_id', 'cabin', 'capacity', 'sold', 'held'])]
class FlightInventory extends Model
{
    /** @use HasFactory<FlightInventoryFactory> */
    use HasFactory;

    protected $table = 'flight_inventory';

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cabin' => CabinClass::class,
            'capacity' => 'integer',
            'sold' => 'integer',
            'held' => 'integer',
            'available' => 'integer',
        ];
    }
}
