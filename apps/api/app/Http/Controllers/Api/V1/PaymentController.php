<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Documents\DocumentService;
use App\Domain\Payments\Services\PaymentRegistry;
use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Document;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customer payment endpoints — token-gated like the rest of the
 * booking flow. Return URLs are NEVER trusted: status is only what
 * the server-side pipeline has settled.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentRegistry $registry,
    ) {}

    /** Payment methods available for the booking's market. */
    public function methods(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);

        return response()->json(['data' => $this->registry->methodsFor(
            $booking->currency_code,
            $booking->meta['country'] ?? null,
        )]);
    }

    /** Initiate (idempotent) — returns the provider hand-off. */
    public function store(string $pnr, Request $request): JsonResponse
    {
        $v = $request->validate([
            'provider' => ['required', 'string', 'max:30'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'return_url' => ['nullable', 'url', 'max:500'],
        ]);
        $booking = $this->resolve($pnr, $request);

        [$payment, $result] = $this->payments->initiate(
            $booking, $v['provider'], $v['idempotency_key'] ?? null, $v['return_url'] ?? null,
        );

        return response()->json(['data' => [
            'reference' => $payment->reference,
            'status' => $payment->status->value,
            'amount_minor' => $payment->amount_minor,
            'currency_code' => $payment->currency_code,
            'redirect_url' => $result->redirectUrl,
            'instructions' => $result->instructions,
        ]], 201);
    }

    /** Poll — authoritative settled state only. */
    public function show(string $reference, Request $request): JsonResponse
    {
        $payment = $this->resolvePayment($reference, $request);
        $booking = $payment->booking()->firstOrFail();

        return response()->json(['data' => [
            'reference' => $payment->reference,
            'status' => $payment->status->value,
            'amount_minor' => $payment->amount_minor,
            'currency_code' => $payment->currency_code,
            'booking_status' => $booking->status->value,
            'pnr' => $booking->pnr,
        ]]);
    }

    /**
     * Dev/test rail: simulates the fake gateway delivering its signed
     * webhook through the real pipeline. No-op for any other provider.
     */
    public function simulate(string $reference, Request $request): JsonResponse
    {
        $payment = $this->resolvePayment($reference, $request);
        abort_unless($payment->provider === 'fake', 404);

        $v = $request->validate(['outcome' => ['required', 'in:succeeded,failed']]);

        // record the simulated provider-side outcome BEFORE the webhook
        // lands so the status-query inside processing sees it
        $meta = $payment->meta ?? [];
        $meta['sim_outcome'] = $v['outcome'];
        $payment->update(['meta' => $meta]);

        $body = json_encode([
            'event_id' => 'sim_'.bin2hex(random_bytes(8)),
            'reference' => $payment->reference,
            'type' => $v['outcome'] === 'succeeded' ? 'payment.succeeded' : 'payment.failed',
        ], JSON_THROW_ON_ERROR);

        $webhook = Request::create('/api/v1/webhooks/fake', 'POST', [], [], [], [], $body);
        $webhook->headers->set('Content-Type', 'application/json');
        $webhook->headers->set('X-Fake-Signature',
            'sha256='.hash_hmac('sha256', $body, (string) config('payments.webhook_secrets.fake')));

        $status = $this->payments->handleWebhook('fake', $webhook);

        return response()->json(['data' => ['webhook_status' => $status]]);
    }

    /** Generated documents (itinerary/e-ticket/receipt) for the booking. */
    public function documents(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $docs = Document::query()->withoutGlobalScopes()
            ->where('booking_id', $booking->id)
            ->get(['id', 'kind', 'bytes', 'generated_at']);

        return response()->json(['data' => $docs]);
    }

    public function document(string $pnr, string $kind, Request $request): mixed
    {
        $booking = $this->resolve($pnr, $request);
        abort_unless(in_array($kind, DocumentService::KINDS, true), 404);

        $doc = Document::query()->withoutGlobalScopes()
            ->where('booking_id', $booking->id)->where('kind', $kind)->firstOrFail();

        return app(DocumentService::class)->stream($doc);
    }

    // ------------------------------------------------------------------

    private function resolvePayment(string $reference, Request $request): Payment
    {
        $payment = Payment::query()->withoutGlobalScopes()
            ->where('reference', strtoupper($reference))
            ->with('booking')
            ->firstOrFail();
        $this->authorizeToken($payment->booking()->firstOrFail(), $request);

        return $payment;
    }

    private function resolve(string $pnr, Request $request): Booking
    {
        $booking = Booking::query()->withoutGlobalScopes()
            ->where('pnr', strtoupper($pnr))
            ->firstOrFail();
        $this->authorizeToken($booking, $request);

        return $booking;
    }

    private function authorizeToken(Booking $booking, Request $request): void
    {
        $token = $request->query('token') ?? $request->header('X-Booking-Token');
        abort_unless(
            ($request->user() !== null && $booking->user_id === $request->user()->id)
                || (is_string($token) && hash_equals($booking->access_token, $token)),
            403, 'Booking token required.'
        );
    }
}
