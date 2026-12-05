<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Network\Enums\ScheduleStatus;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\ScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'route_id', 'flight_number', 'aircraft_type_id', 'aircraft_id',
    'days_of_week', 'valid_from', 'valid_to', 'dep_time_local',
    'arr_time_local', 'arr_day_offset', 'turnaround_minutes',
    'status', 'company_id',
])]
class Schedule extends Model
{
    use Auditable;
    use BelongsToCompany;

    /** @use HasFactory<ScheduleFactory> */
    use HasFactory;

    /** @return BelongsTo<Route, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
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

    /** @return HasMany<Flight, $this> */
    public function flights(): HasMany
    {
        return $this->hasMany(Flight::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ScheduleStatus::class,
            'days_of_week' => 'array',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'arr_day_offset' => 'integer',
            'turnaround_minutes' => 'integer',
        ];
    }
}
