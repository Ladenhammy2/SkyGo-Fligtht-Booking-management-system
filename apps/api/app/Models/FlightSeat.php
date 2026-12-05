<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fleet\Enums\CabinClass;
use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Fleet\Enums\SeatType;
use App\Domain\Network\Enums\FlightSeatStatus;
use Database\Factories\FlightSeatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'flight_id', 'seat_map_seat_id', 'row_number', 'column_index',
    'seat_letter', 'kind', 'cabin', 'seat_type', 'is_exit',
    'is_accessible', 'is_bassinet', 'status', 'block_label',
])]
class FlightSeat extends Model
{
    /** @use HasFactory<FlightSeatFactory> */
    use HasFactory;

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    public function seatNumber(): ?string
    {
        if ($this->kind !== SeatKind::Seat || $this->seat_letter === null) {
            return null;
        }

        return $this->row_number.$this->seat_letter;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => SeatKind::class,
            'cabin' => CabinClass::class,
            'seat_type' => SeatType::class,
            'status' => FlightSeatStatus::class,
            'row_number' => 'integer',
            'column_index' => 'integer',
            'is_exit' => 'boolean',
            'is_accessible' => 'boolean',
            'is_bassinet' => 'boolean',
        ];
    }
}
