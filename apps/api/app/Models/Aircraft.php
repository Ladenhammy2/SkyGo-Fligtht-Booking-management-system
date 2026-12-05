<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fleet\Enums\AircraftStatus;
use App\Support\Tenancy\BelongsToBranch;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\AircraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'registration', 'name', 'operator', 'status', 'base_airport_id',
    'aircraft_type_id', 'seat_map_template_id', 'serial_number',
    'manufacture_year', 'flight_hours_total', 'flight_cycles_total',
    'maintenance_notes', 'branch_id', 'company_id',
])]
class Aircraft extends Model
{
    use BelongsToBranch;

    use BelongsToCompany;
    /** @use HasFactory<AircraftFactory> */
    use HasFactory;

    /** @return BelongsTo<AircraftType, $this> */
    public function aircraftType(): BelongsTo
    {
        return $this->belongsTo(AircraftType::class);
    }

    /** @return BelongsTo<Airport, $this> */
    public function baseAirport(): BelongsTo
    {
        return $this->belongsTo(Airport::class, 'base_airport_id');
    }

    /** @return BelongsTo<SeatMapTemplate, $this> */
    public function seatMapTemplate(): BelongsTo
    {
        return $this->belongsTo(SeatMapTemplate::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => AircraftStatus::class,
            'manufacture_year' => 'integer',
        ];
    }
}
