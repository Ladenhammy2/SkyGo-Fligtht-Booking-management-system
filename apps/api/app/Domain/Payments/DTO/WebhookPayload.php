<?php

declare(strict_types=1);

namespace App\Domain\Payments\DTO;

/** A signature-verified inbound webhook, normalised per provider. */
final readonly class WebhookPayload
{
    public function __construct(
        public string $eventId,
        public ?string $paymentReference,
        public string $eventType,       // payment.succeeded|payment.failed|...
        public string $rawBody,
    ) {}
}
