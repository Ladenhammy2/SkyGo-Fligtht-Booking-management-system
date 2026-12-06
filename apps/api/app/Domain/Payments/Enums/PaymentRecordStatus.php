<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/** payments.status machine — distinct from bookings.payment_status. */
enum PaymentRecordStatus: string
{
    case Initiated = 'initiated';
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Initiated => [self::Pending, self::Succeeded, self::Failed, self::Cancelled],
            self::Pending => [self::Succeeded, self::Failed, self::Cancelled],
            self::Succeeded => [self::PartiallyRefunded, self::Refunded],
            self::PartiallyRefunded => [self::PartiallyRefunded, self::Refunded],
            self::Failed, self::Cancelled, self::Refunded => [],
        };
    }
}
