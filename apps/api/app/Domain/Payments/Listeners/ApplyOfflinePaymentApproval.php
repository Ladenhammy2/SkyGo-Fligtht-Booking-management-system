<?php

declare(strict_types=1);

namespace App\Domain\Payments\Listeners;

use App\Domain\Identity\Events\ApprovalApproved;
use App\Domain\Payments\Services\PaymentService;

/**
 * Executes staged offline captures once the checker approves.
 * Action: payments.offline.capture — payload {booking_id, branch_id, note}.
 */
class ApplyOfflinePaymentApproval
{
    public function __construct(private readonly PaymentService $payments) {}

    public function handle(ApprovalApproved $event): void
    {
        if ($event->request->action !== 'payments.offline.capture') {
            return;
        }

        $payload = $event->request->payload;
        $this->payments->captureApprovedOffline(
            (int) $payload['booking_id'],
            isset($payload['branch_id']) ? (int) $payload['branch_id'] : null,
            $payload['note'] ?? null,
        );
    }
}
