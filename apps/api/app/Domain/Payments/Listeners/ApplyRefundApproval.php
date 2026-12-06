<?php

declare(strict_types=1);

namespace App\Domain\Payments\Listeners;

use App\Domain\Identity\Events\ApprovalApproved;
use App\Domain\Servicing\Services\RefundService;

/**
 * Executes staged refunds once the checker approves.
 * Action: payments.refund — payload {refund_request_id}.
 */
class ApplyRefundApproval
{
    public function __construct(private readonly RefundService $refunds) {}

    public function handle(ApprovalApproved $event): void
    {
        if ($event->request->action !== 'payments.refund') {
            return;
        }

        $payload = $event->request->payload;
        $this->refunds->executeApproved((int) $payload['refund_request_id']);
    }
}
