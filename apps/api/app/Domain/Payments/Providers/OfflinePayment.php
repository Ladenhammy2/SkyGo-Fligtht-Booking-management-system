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

/**
 * Cash / bank transfer captured by staff at a branch. No webhook —
 * staff record the receipt; over-threshold captures are staged through
 * maker-checker (see PaymentService::recordOffline).
 */
class OfflinePayment implements PaymentProvider
{
    public function key(): string
    {
        return 'offline';
    }

    public function method(): string
    {
        return 'pay_at_airport';
    }

    public function supports(string $currency, ?string $country): bool
    {
        return true;
    }

    public function initiate(Payment $payment): InitiationResult
    {
        return new InitiationResult(
            status: PaymentRecordStatus::Pending,
            instructions: 'Pay at any SkyGo ticket office before your hold expires.',
        );
    }

    public function parseWebhook(Request $request): ?WebhookPayload
    {
        return null; // offline has no webhook channel
    }

    public function fetchStatus(Payment $payment): ProviderStatus
    {
        return match ($payment->meta['offline_state'] ?? 'pending') {
            'succeeded' => ProviderStatus::succeeded(),
            default => ProviderStatus::pending(),
        };
    }

    public function webhookSecret(): string
    {
        return '';
    }
}
