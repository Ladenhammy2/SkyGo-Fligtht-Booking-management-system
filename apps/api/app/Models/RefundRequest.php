<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Servicing\Enums\RefundStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id', 'branch_id', 'booking_id', 'payment_id', 'reference',
    'kind', 'method', 'status', 'amount_minor', 'fee_minor', 'currency_code',
    'reason', 'requested_by', 'approval_request_id', 'voucher_id',
    'processed_at', 'meta',
])]
class RefundRequest extends Model
{
    use BelongsToCompany;

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => RefundStatus::class,
            'amount_minor' => 'integer',
            'fee_minor' => 'integer',
            'processed_at' => 'immutable_datetime',
            'meta' => 'array',
        ];
    }
}
