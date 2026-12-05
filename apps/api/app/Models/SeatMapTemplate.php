<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fleet\Enums\SeatMapTemplateStatus;
use App\Support\Tenancy\TracksCompany;
use Database\Factories\SeatMapTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'aircraft_type_id', 'name', 'version', 'status', 'company_id', 'created_by',
])]
class SeatMapTemplate extends Model
{
    /** @use HasFactory<SeatMapTemplateFactory> */
    use HasFactory;

    use TracksCompany;

    /** @return BelongsTo<AircraftType, $this> */
    public function aircraftType(): BelongsTo
    {
        return $this->belongsTo(AircraftType::class);
    }

    /** @return HasMany<SeatMapSeat, $this> */
    public function seats(): HasMany
    {
        return $this->hasMany(SeatMapSeat::class)
            ->orderBy('row_number')->orderBy('column_index');
    }

    /** @return HasMany<Aircraft, $this> */
    public function aircraft(): HasMany
    {
        return $this->hasMany(Aircraft::class);
    }

    public function isInUse(): bool
    {
        return $this->aircraft()->exists();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SeatMapTemplateStatus::class,
            'version' => 'integer',
        ];
    }
}
