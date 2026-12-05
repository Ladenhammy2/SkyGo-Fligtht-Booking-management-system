<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Inventory\Enums\HoldStatus;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\HoldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'flight_id', 'user_id', 'reference', 'status', 'expires_at',
    'claimed_by', 'claimed_at', 'meta', 'notes', 'company_id',
])]
class Hold extends Model
{
    use Auditable;
    use BelongsToCompany;

    /** @use HasFactory<HoldFactory> */
    use HasFactory;

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<HoldItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(HoldItem::class);
    }

    /** @return BelongsToMany<FlightSeat, $this> */
    public function seats(): BelongsToMany
    {
        return $this->belongsToMany(FlightSeat::class, 'hold_seats')->withTimestamps();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => HoldStatus::class,
            'expires_at' => 'datetime',
            'claimed_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
