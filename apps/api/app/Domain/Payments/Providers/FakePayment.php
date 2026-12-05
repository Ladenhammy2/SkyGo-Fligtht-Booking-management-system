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
 * Deterministic dev/test rail — behaves like a hosted gateway:
 * initiate → redirect to the simulator page → signed webhook →
 * status-query (meta.sim_outcome) → settle. Enable only outside
 * production; the webhook secret is a public dev value by default.
 */
class FakePayment implements PaymentProvider
{
    public function key(): string
    {
        return 'fake';
    }

    public function method(): string
    {
        return 'card_fake';
    }

    public function supports(string $currency, ?string $country): bool
    {
        return true;
    }

    public function initiate(Payment $payment): InitiationResult
    {
        return new InitiationResult(
            status: PaymentRecordStatus::Pending,
            redirectUrl: '/pay/sim/'.$payment->reference,
            instructions: 'Fake gateway — approve or decline on the simulator page.',
            providerRef: 'sim_'.$payment->reference,
        );
    }

    public function parseWebhook(Request $request): ?WebhookPayload
    {
        $raw = $request->getContent();
        $signature = (string) $request->header('X-Fake-Signature', '');
        $expected = 'sha256='.hash_hmac('sha256', $raw, $this->webhookSecret());
        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $data = json_decode($raw, true);
        if (! is_array($data) || empty($data['event_id']) || empty($data['type'])) {
            return null;
        }

        return new WebhookPayload(
            eventId: (string) $data['event_id'],
            paymentReference: isset($data['reference']) ? (string) $data['reference'] : null,
            eventType: (string) $data['type'],
            rawBody: $raw,
        );
    }

    /** Status-query against the simulated provider state stored on initiate/simulate. */
    public function fetchStatus(Payment $payment): ProviderStatus
    {
        return match ($payment->meta['sim_outcome'] ?? 'pending') {
            'succeeded' => ProviderStatus::succeeded(),
            'failed' => ProviderStatus::failed('Simulated decline'),
            default => ProviderStatus::pending(),
        };
    }

    public function webhookSecret(): string
    {
        return (string) config('payments.webhook_secrets.fake', 'fake-webhook-secret');
    }
}
