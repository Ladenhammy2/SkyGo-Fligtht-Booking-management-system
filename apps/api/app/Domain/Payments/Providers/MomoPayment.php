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
 * Mobile-money scaffold — CONTRACT ONLY. Field names, the signature
 * scheme and the status-query endpoint must be verified against the
 * real MoMo provider documentation before going live; every method
 * currently returns pending/ignored and logs a TODO.
 */
class MomoPayment implements PaymentProvider
{
    public function key(): string
    {
        return 'momo';
    }

    public function method(): string
    {
        return 'mobile_money';
    }

    public function supports(string $currency, ?string $country): bool
    {
        return in_array($currency, ['SSP', 'UGX', 'KES', 'RWF', 'USD'], true);
    }

    public function initiate(Payment $payment): InitiationResult
    {
        Log::warning('momo.initiate scaffold — verify against provider docs before enabling');

        return new InitiationResult(
            status: PaymentRecordStatus::Pending,
            instructions: 'Mobile money (scaffold) — a collection request would be pushed to the payer phone.',
        );
    }

    public function parseWebhook(Request $request): ?WebhookPayload
    {
        Log::warning('momo.parseWebhook scaffold — signature scheme unverified');

        return null;
    }

    public function fetchStatus(Payment $payment): ProviderStatus
    {
        return ProviderStatus::pending();
    }

    public function webhookSecret(): string
    {
        return (string) config('payments.webhook_secrets.momo', '');
    }
}
