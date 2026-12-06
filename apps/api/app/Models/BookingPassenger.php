<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Booking\Enums\PaxType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'seq', 'type', 'title', 'first_name', 'last_name', 'dob', 'document_no', 'assistance'])]
class BookingPassenger extends Model
{
    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    protected function casts(): array
    {
        return [
            'type' => PaxType::class,
            'dob' => 'date',
            'document_no' => 'encrypted',
        ];
    }
}
