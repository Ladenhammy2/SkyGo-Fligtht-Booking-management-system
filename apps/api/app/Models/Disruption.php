<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Operations\Enums\DisruptionKind;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id', 'flight_id', 'kind', 'reason', 'delay_minutes',
    'status', 'created_by',
])]
class Disruption extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    /** @return HasMany<DisruptionBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(DisruptionBooking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => DisruptionKind::class,
            'delay_minutes' => 'integer',
        ];
    }
}
