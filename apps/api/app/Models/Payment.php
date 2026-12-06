<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Support\Tenancy\BelongsToBranch;
use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'company_id', 'branch_id', 'booking_id', 'provider', 'method', 'reference',
    'idempotency_key', 'status', 'amount_minor', 'currency_code', 'provider_ref',
    'return_url', 'failure_reason', 'meta', 'initiated_at', 'paid_at', 'refunded_minor',
])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use BelongsToBranch, BelongsToCompany, HasFactory;

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return HasMany<FraudReview, $this> */
    public function fraudReviews(): HasMany
    {
        return $this->hasMany(FraudReview::class);
    }

    protected function casts(): array
    {
        return [
            'status' => PaymentRecordStatus::class,
            'amount_minor' => 'integer',
            'refunded_minor' => 'integer',
            'meta' => 'array',
            'initiated_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }
}
