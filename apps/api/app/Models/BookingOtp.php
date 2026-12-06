<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'code_hash', 'expires_at', 'attempts', 'consumed_at'])]
class BookingOtp extends Model
{
    use Prunable;

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        $days = (int) config('operations.retention.booking_otps_days', 1);

        return static::query()->where('expires_at', '<', now('UTC')->subDays($days));
    }
}
