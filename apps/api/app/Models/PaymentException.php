<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Inventory\Enums\PaymentExceptionStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'hold_id', 'flight_id', 'type', 'payload', 'status',
    'resolved_by', 'resolved_at', 'resolution', 'company_id',
])]
class PaymentException extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<Hold, $this> */
    public function hold(): BelongsTo
    {
        return $this->belongsTo(Hold::class);
    }

    /** @return BelongsTo<Flight, $this> */
    public function flight(): BelongsTo
    {
        return $this->belongsTo(Flight::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => PaymentExceptionStatus::class,
            'resolved_at' => 'datetime',
        ];
    }
}
