<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Network\Enums\FlightStatus;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\FlightFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'route_id', 'schedule_id', 'flight_number', 'flight_date',
    'dep_at_utc', 'arr_at_utc', 'est_dep_at_utc', 'est_arr_at_utc',
    'dep_terminal', 'dep_gate',
    'arr_terminal', 'arr_gate', 'aircraft_type_id', 'aircraft_id',
    'seat_map_template_id', 'status', 'published_at', 'is_manual',
    'notes', 'created_by', 'company_id',
])]
class Flight extends Model
{
    use Auditable;
    use BelongsToCompany;

    /** @use HasFactory<FlightFactory> */
    use HasFactory;

    /** @return BelongsTo<Route, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /** @return BelongsTo<Schedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /** @return BelongsTo<AircraftType, $this> */
    public function aircraftType(): BelongsTo
    {
        return $this->belongsTo(AircraftType::class);
    }

    /** @return BelongsTo<Aircraft, $this> */
    public function aircraft(): BelongsTo
    {
        return $this->belongsTo(Aircraft::class);
    }

    /** @return BelongsTo<SeatMapTemplate, $this> */
    public function seatMapTemplate(): BelongsTo
    {
        return $this->belongsTo(SeatMapTemplate::class);
    }

    /** @return HasMany<FlightStatusEvent, $this> */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(FlightStatusEvent::class)->latest('created_at');
    }

    /** @return HasMany<FlightSeat, $this> */
    public function seats(): HasMany
    {
        return $this->hasMany(FlightSeat::class)
            ->orderBy('row_number')->orderBy('column_index');
    }

    /** @return HasMany<FlightInventory, $this> */
    public function inventory(): HasMany
    {
        return $this->hasMany(FlightInventory::class);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => FlightStatus::class,
            'flight_date' => 'date',
            'dep_at_utc' => 'datetime',
            'arr_at_utc' => 'datetime',
            'est_dep_at_utc' => 'datetime',
            'est_arr_at_utc' => 'datetime',
            'published_at' => 'datetime',
            'is_manual' => 'boolean',
        ];
    }
}
