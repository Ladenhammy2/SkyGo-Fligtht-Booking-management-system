<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fleet\Enums\CabinClass;
use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Fleet\Enums\SeatType;
use Database\Factories\SeatMapSeatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'seat_map_template_id', 'row_number', 'column_index', 'seat_letter',
    'kind', 'cabin', 'seat_type', 'is_exit', 'is_accessible',
    'is_bassinet', 'is_unavailable', 'block_label',
])]
class SeatMapSeat extends Model
{
    /** @use HasFactory<SeatMapSeatFactory> */
    use HasFactory;

    /** @return BelongsTo<SeatMapTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SeatMapTemplate::class, 'seat_map_template_id');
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
            'row_number' => 'integer',
            'column_index' => 'integer',
            'is_exit' => 'boolean',
            'is_accessible' => 'boolean',
            'is_bassinet' => 'boolean',
            'is_unavailable' => 'boolean',
        ];
    }
}
