<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\TracksCompany;
use Database\Factories\AircraftTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'iata_code', 'icao_code', 'manufacturer', 'name', 'typical_seats',
    'mtow_kg', 'range_km', 'cruise_speed_kmh', 'status', 'company_id',
])]
class AircraftType extends Model
{
    /** @use HasFactory<AircraftTypeFactory> */
    use HasFactory;

    use TracksCompany;

    /** @return HasMany<Aircraft, $this> */
    public function aircraft(): HasMany
    {
        return $this->hasMany(Aircraft::class);
    }

    /** @return HasMany<SeatMapTemplate, $this> */
    public function seatMapTemplates(): HasMany
    {
        return $this->hasMany(SeatMapTemplate::class);
    }
}
