<?php

declare(strict_types=1);

namespace App\Domain\Payments\Providers;

use App\Domain\Payments\Contracts\PaymentProvider;
use App\Domain\Payments\DTO\InitiationResult;
use App\Domain\Payments\DTO\ProviderStatus;
use App\Domain\Payments\DTO\WebhookPayload;
use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Hosted-card-page scaffold — CONTRACT ONLY. The gateway URL, token
 * exchange and webhook signature must be verified against the acquirer
 * docs before enabling; PAN never touches our servers (hosted page).
 */
class HostedCardPayment implements PaymentProvider
{
    public function key(): string
    {
        return 'hosted_card';
    }

    public function method(): string
    {
        return 'card';
    }

    public function supports(string $currency, ?string $country): bool
    {
        return true;
    }

    public function initiate(Payment $payment): InitiationResult
    {
        Log::warning('hosted_card.initiate scaffold — verify against acquirer docs before enabling');

        return new InitiationResult(
            status: PaymentRecordStatus::Pending,
            instructions: 'Card payment (scaffold) — a hosted page URL would be returned here.',
        );
    }

    public function parseWebhook(Request $request): ?WebhookPayload
    {
        Log::warning('hosted_card.parseWebhook scaffold — signature scheme unverified');

        return null;
    }

    public function fetchStatus(Payment $payment): ProviderStatus
    {
        return ProviderStatus::pending();
    }

    public function webhookSecret(): string
    {
        return (string) config('payments.webhook_secrets.hosted_card', '');
    }
}
