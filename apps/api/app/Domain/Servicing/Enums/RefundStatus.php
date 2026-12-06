<?php

declare(strict_types=1);

namespace App\Domain\Servicing\Enums;

/**
 * refund_requests.status machine — pending → approved → processed
 * (or rejected); provider failures land on failed, retries re-approve.
 */
enum RefundStatus: string
{
    case Pending = 'pending';           // awaiting maker-checker (over threshold)
    case Approved = 'approved';         // checkered — execute now
    case Rejected = 'rejected';
    case Processed = 'processed';
    case Failed = 'failed';             // provider/manual execution failed
    case Cancelled = 'cancelled';
}
