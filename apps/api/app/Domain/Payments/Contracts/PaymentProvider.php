<?php

declare(strict_types=1);

namespace App\Domain\Payments\Contracts;

use App\Domain\Payments\DTO\InitiationResult;
use App\Domain\Payments\DTO\ProviderStatus;
use App\Domain\Payments\DTO\WebhookPayload;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * A payment rail. Implementations must never trust client-supplied
 * return parameters — settlement is only recognised via a verified
 * webhook whose status is then confirmed by a provider status-query.
 */
interface PaymentProvider
{
    /** Stable registry key: offline|fake|momo|hosted_card */
    public function key(): string;

    public function method(): string;

    /** Can this provider take this currency for this market? */
    public function supports(string $currency, ?string $country): bool;

    /**
     * Start the payment. Must be side-effect-light — the caller owns the
     * Payment row and idempotency.
     */
    public function initiate(Payment $payment): InitiationResult;

    /**
     * Verify + parse an inbound webhook. Returns null when the signature
     * is invalid — the payload must still be raw-stored by the caller.
     */
    public function parseWebhook(Request $request): ?WebhookPayload;

    /** Authoritative status lookup at the provider ("status-query confirm"). */
    public function fetchStatus(Payment $payment): ProviderStatus;

    /** Shared-secret for this provider's webhook signature (env-configured). */
    public function webhookSecret(): string;
}
