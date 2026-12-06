<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Checkin\Enums\FlightCheckinStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Per-flight check-in session — opened by desk staff (or lazily by the
 * first self check-in inside the window), closed by "Complete".
 */
#[Fillable([
    'company_id', 'flight_id', 'status',
    'opened_at', 'opened_by', 'closed_at', 'closed_by',
])]
class FlightCheckin extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    /** @return HasMany<PaxCheckin, $this> */
    public function paxCheckins(): HasMany
    {
        return $this->hasMany(PaxCheckin::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => FlightCheckinStatus::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }
}
