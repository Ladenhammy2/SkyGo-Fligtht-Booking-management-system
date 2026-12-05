<?php

namespace App\Http\Resources;

use App\Models\SeatMapSeat;
use Illuminate\Http\Request;

/** @mixin SeatMapSeat */
class SeatMapSeatResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'row_number' => $this->row_number,
            'column_index' => $this->column_index,
            'seat_letter' => $this->seat_letter,
            'seat_number' => $this->seatNumber(),
            'kind' => $this->kind->value,
            'cabin' => $this->cabin?->value,
            'seat_type' => $this->seat_type?->value,
            'is_exit' => $this->is_exit,
            'is_accessible' => $this->is_accessible,
            'is_bassinet' => $this->is_bassinet,
            'is_unavailable' => $this->is_unavailable,
            'block_label' => $this->block_label,
        ];
    }
}
