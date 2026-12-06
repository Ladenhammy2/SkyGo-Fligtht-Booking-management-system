<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Ancillaries\Services\AncillaryService;
use App\Domain\Booking\Services\BookingService;
use App\Domain\Documents\DocumentService;
use App\Domain\Identity\Services\ApprovalService;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Payments\DTO\InitiationResult;
use App\Domain\Payments\Enums\PaymentEventStatus;
use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Domain\Tickets\TicketService;
use App\Jobs\ProcessPaymentEvent;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Settlement pipeline.
 *
 * initiate(): creates a Payment row (idempotent per booking+provider or
 * idempotency_key) then hands off to the provider — a guest-side return
 * URL is NEVER trusted.
 *
 * webhook(): signature-verify → raw-store → unique(provider,event_id) →
 * 200 fast → ProcessPaymentEvent → provider status-query (authoritative)
 * → markPaid. Duplicates and out-of-order events are harmless: dedupe
 * is the unique key, ordering is resolved by the status-query.
 *
 * markPaid(): conditional UPDATE flips initiated|pending→succeeded —
 * exactly one concurrent fulfiller wins, then bookings confirm, holds
 * consume (§6 hook), tickets issue, the journal posts, notifications
 * + documents queue.
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentRegistry $registry,
        private readonly BookingService $bookings,
        private readonly TicketService $tickets,
        private readonly AncillaryService $ancillaries,
        private readonly LedgerService $ledger,
        private readonly NotificationService $notifications,
        private readonly DocumentService $documents,
        private readonly ApprovalService $approvals,
    ) {}

    /** @return array{0: Payment, 1: InitiationResult} */
    public function initiate(Booking $booking, string $providerKey, ?string $idempotencyKey = null, ?string $returnUrl = null): array
    {
        $provider = $this->registry->get($providerKey);
        abort_if($provider === null, 422, "Unknown payment provider {$providerKey}.");
        abort_unless(
            in_array($booking->status->value, ['payment_pending'], true)
            || ($booking->status->value === 'held' && $booking->payment_status->value === 'unpaid'),
            422, 'Booking is not awaiting payment.'
        );

        // Idempotent replay — same idempotency key or an already-open
        // payment for this booking returns the existing row.
        $existing = Payment::query()->withoutGlobalScopes()
            ->where('booking_id', $booking->id)
            ->where(fn ($q) => $q->whereIn('status', ['initiated', 'pending']))
            ->when($idempotencyKey !== null, fn ($q) => $q->orWhere('idempotency_key', $idempotencyKey))
            ->latest('id')->first();
        if ($existing !== null) {
            return [$existing, $provider->initiate($existing)];
        }

        try {
            $payment = Payment::query()->create([
                'company_id' => $booking->company_id,
                'booking_id' => $booking->id,
                'provider' => $provider->key(),
                'method' => $provider->method(),
                'reference' => 'PAY-'.Str::upper(Str::random(12)),
                'idempotency_key' => $idempotencyKey,
                'status' => PaymentRecordStatus::Initiated,
                'amount_minor' => $booking->total_minor,
                'currency_code' => $booking->currency_code,
                'return_url' => $returnUrl,
                'initiated_at' => now('UTC'),
                'meta' => [],
            ]);
        } catch (QueryException $e) {
            // Losers read — a concurrent initiate with the same key won.
            if (str_contains($e->getMessage(), '1062') && $idempotencyKey !== null) {
                $payment = Payment::query()->withoutGlobalScopes()
                    ->where('idempotency_key', $idempotencyKey)->firstOrFail();
            } else {
                throw $e;
            }
        }

        $result = $provider->initiate($payment);
        $payment->update([
            'status' => $result->status,
            'provider_ref' => $result->providerRef,
            'meta' => $payment->meta + ['instructions' => $result->instructions, 'redirect_url' => $result->redirectUrl],
        ]);

        $this->fraudScreen($booking, $payment);

        return [$payment->refresh(), $result];
    }

    /**
     * Servicing collection — an extra amount on a booking outside the
     * checkout flow (change diff, post-confirm ancillaries). Same rail:
     * provider initiate → redirect/instructions → webhook → markPaid.
     *
     * @return array{0: Payment, 1: object}
     */
    public function initiateServicingPayment(
        Booking $booking, string $providerKey, int $amountMinor, string $kind,
        ?string $returnUrl = null,
    ): array {
        $provider = $this->registry->get($providerKey);
        abort_if($provider === null, 422, "Unknown payment provider {$providerKey}.");
        abort_if($amountMinor <= 0, 422, 'Amount must be positive.');

        $payment = Payment::query()->create([
            'company_id' => $booking->company_id,
            'booking_id' => $booking->id,
            'provider' => $provider->key(),
            'method' => $provider->method(),
            'reference' => 'PAY-'.Str::upper(Str::random(12)),
            'idempotency_key' => 'svc-'.$kind.'-'.$booking->id.'-'.Str::random(8),
            'status' => PaymentRecordStatus::Initiated,
            'amount_minor' => $amountMinor,
            'currency_code' => $booking->currency_code,
            'return_url' => $returnUrl,
            'initiated_at' => now('UTC'),
            'meta' => ['servicing' => $kind],
        ]);

        $result = $provider->initiate($payment);
        $payment->update([
            'status' => $result->status,
            'provider_ref' => $result->providerRef,
            'meta' => $payment->meta + ['instructions' => $result->instructions, 'redirect_url' => $result->redirectUrl],
        ]);

        return [$payment->refresh(), $result];
    }

    /** Inbound webhook — store fast, ack fast, process queued. */
    public function handleWebhook(string $providerKey, Request $request): int
    {
        $provider = $this->registry->get($providerKey);
        if ($provider === null) {
            return 404;
        }

        $payload = $provider->parseWebhook($request); // signature inside
        $raw = $request->getContent();
        $eventId = $payload->eventId ?? 'bad:'.hash('sha256', $raw.$request->ip());

        try {
            $event = PaymentEvent::query()->create([
                'provider' => $provider->key(),
                'event_id' => $eventId,
                'payment_reference' => $payload?->paymentReference,
                'event_type' => $payload->eventType ?? 'unverified',
                'signature_ok' => $payload !== null,
                'payload' => $raw,
                'status' => PaymentEventStatus::Received,
            ]);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), '1062')) {
                return 200; // duplicate delivery — already stored/processed
            }
            throw $e;
        }

        if ($payload !== null) {
            ProcessPaymentEvent::dispatch($event->id);
        }

        return 200;
    }

    /**
     * Queued processing — claims the event, re-queries the provider for
     * the authoritative state, settles idempotently.
     */
    public function processEvent(int $eventId): void
    {
        $claimed = DB::table('payment_events')
            ->where('id', $eventId)
            ->where('status', PaymentEventStatus::Received->value)
            ->update(['status' => PaymentEventStatus::Processing->value, 'updated_at' => now('UTC')]);
        if ($claimed === 0) {
            return; // already claimed/processed
        }

        $event = PaymentEvent::query()->findOrFail($eventId);
        try {
            $this->processEventPayload($event);
            $event->update(['status' => PaymentEventStatus::Processed, 'processed_at' => now('UTC')]);
        } catch (\Throwable $e) {
            $event->update([
                'status' => PaymentEventStatus::Failed,
                'process_error' => mb_substr($e->getMessage(), 0, 2000),
            ]);
            throw $e;
        }
    }

    private function processEventPayload(PaymentEvent $event): void
    {
        if ($event->payment_reference === null) {
            $event->update(['status' => PaymentEventStatus::Ignored]);

            return;
        }

        $payment = Payment::query()->withoutGlobalScopes()
            ->where('provider', $event->provider)
            ->where('reference', $event->payment_reference)
            ->first();
        if ($payment === null) {
            return; // unknown reference — stored for audit, nothing to do
        }

        $provider = $this->registry->get($event->provider);
        $status = $provider?->fetchStatus($payment) ?? null;
        match ($status?->state) {
            'succeeded' => $this->markPaid($payment),
            'failed' => $this->markFailed($payment, $status->reason),
            default => null, // still pending — later events will resolve
        };
    }

    /**
     * Settle a payment — the conditional UPDATE is the single-winner
     * gate; everything after it is idempotent side-effects.
     */
    public function markPaid(Payment $payment): Payment
    {
        $won = DB::table('payments')
            ->where('id', $payment->id)
            ->whereIn('status', [PaymentRecordStatus::Initiated->value, PaymentRecordStatus::Pending->value])
            ->update([
                'status' => PaymentRecordStatus::Succeeded->value,
                'paid_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ]);
        if ($won === 0) {
            return $payment->refresh(); // already settled/failed — idempotent
        }

        $payment->refresh();
        $booking = $payment->booking()->withoutGlobalScopes()
            ->with(['segments.hold'])->firstOrFail();

        // confirm booking + consume holds (§6 late-payment hook)
        $this->bookings->markPaid($booking, $payment);

        // exactly-once side-effects (all internally idempotent)
        $this->tickets->issueForBooking($booking);
        $this->ancillaries->issueForBooking($booking, $payment);
        $this->ledger->postPaymentReceived($payment);
        $this->notifications->queueBooking($booking, 'booking_confirmed');
        $this->notifications->queueBooking($booking, 'payment_receipt');
        $this->documents->generateAsync($booking);

        return $payment;
    }

    public function markFailed(Payment $payment, ?string $reason = null): Payment
    {
        $payment->update([
            'status' => PaymentRecordStatus::Failed,
            'failure_reason' => $reason,
        ]);
        $this->flagRepeatFailures($payment);

        return $payment->refresh();
    }

    /**
     * Staff receipt capture. Over-threshold amounts are staged through
     * maker-checker; the approval listener settles on approval.
     *
     * @return array{0: ?Payment, 1: bool} [payment, wasStaged]
     */
    public function recordOffline(Booking $booking, User $actor, ?string $note = null, ?int $branchId = null): array
    {
        abort_unless($booking->payment_status->value !== 'paid', 422, 'Booking already paid.');

        $amount = $booking->total_minor;
        if ($amount >= (int) config('payments.offline_threshold_minor', 0)) {
            $request = $this->approvals->request('payments.offline.capture', [
                'booking_id' => $booking->id,
                'company_id' => $booking->company_id,
                'amount_minor' => $amount,
                'currency_code' => $booking->currency_code,
                'branch_id' => $branchId ?? $actor->branch_id,
                'note' => $note,
            ], $actor, $booking);

            return [null, true];
        }

        $payment = $this->openPayment($booking, 'offline', $branchId ?? $actor->branch_id);

        return [$this->markPaid($payment), false];
    }

    /** Executed by ApplyOfflinePaymentApproval once the checker approves. */
    public function captureApprovedOffline(int $bookingId, ?int $branchId, ?string $note = null): Payment
    {
        $booking = Booking::query()->withoutGlobalScopes()->findOrFail($bookingId);
        if ($booking->payment_status->value === 'paid') {
            return Payment::query()->withoutGlobalScopes()
                ->where('booking_id', $booking->id)->where('status', PaymentRecordStatus::Succeeded->value)
                ->firstOrFail(); // convergence — a duplicate approval does nothing
        }

        $payment = $this->openPayment($booking, 'offline', $branchId, $note);

        return $this->markPaid($payment);
    }

    private function openPayment(Booking $booking, string $provider, ?int $branchId, ?string $note = null): Payment
    {
        return Payment::query()->create([
            'company_id' => $booking->company_id,
            'branch_id' => $branchId,
            'booking_id' => $booking->id,
            'provider' => $provider,
            'method' => 'offline_cash',
            'reference' => 'OFF-'.Str::upper(Str::random(12)),
            'status' => PaymentRecordStatus::Pending,
            'amount_minor' => $booking->total_minor,
            'currency_code' => $booking->currency_code,
            'initiated_at' => now('UTC'),
            'meta' => ['note' => $note],
        ]);
    }

    /** Amount-mismatch screen at initiation. */
    private function fraudScreen(Booking $booking, Payment $payment): void
    {
        if (! config('payments.fraud.amount_mismatch', true)) {
            return;
        }
        if ($payment->amount_minor !== $booking->total_minor) {
            $payment->fraudReviews()->create([
                'company_id' => $booking->company_id,
                'rule' => 'amount_mismatch',
                'detail' => ['payment' => $payment->amount_minor, 'booking' => $booking->total_minor],
            ]);
        }
    }

    /** N failed attempts on one booking → open a review (once). */
    private function flagRepeatFailures(Payment $payment): void
    {
        $max = (int) config('payments.fraud.max_failed_attempts', 3);
        $fails = Payment::query()->withoutGlobalScopes()
            ->where('booking_id', $payment->booking_id)
            ->where('status', PaymentRecordStatus::Failed->value)
            ->count();
        if ($fails >= $max) {
            $payment->fraudReviews()->firstOrCreate(
                ['rule' => 'repeat_failures'],
                ['company_id' => $payment->company_id, 'detail' => ['failed_attempts' => $fails]],
            );
        }
    }

    /** Staff refund — marks refunded + posts the reversal journal. */
    /**
     * Refund (full or partial). The conditional UPDATE claims the
     * cumulative amount atomically — a second refund racing past the
     * cap loses at the UPDATE, not the math.
     */
    public function refund(
        Payment $payment, ?User $actor, ?string $reason = null,
        ?int $amountMinor = null, string $method = 'provider',
    ): Payment {
        $amount = $amountMinor ?? $payment->amount_minor - (int) $payment->refunded_minor;
        abort_if($amount <= 0, 422, 'Nothing left to refund.');

        $newStatus = $amount >= $payment->amount_minor - (int) $payment->refunded_minor
            ? PaymentRecordStatus::Refunded->value
            : PaymentRecordStatus::PartiallyRefunded->value;
        $won = DB::table('payments')
            ->where('id', $payment->id)
            ->whereIn('status', [PaymentRecordStatus::Succeeded->value, PaymentRecordStatus::PartiallyRefunded->value])
            ->whereRaw('refunded_minor + ? <= amount_minor', [$amount])
            ->increment('refunded_minor', $amount, [
                'status' => $newStatus,
                'updated_at' => now('UTC'),
            ]) ? 1 : 0;
        abort_if($won === 0, 422, 'Only a succeeded payment can be refunded, or the amount exceeds what is left.');

        $payment->refresh();
        $this->ledger->postRefund($payment, $amount, $method);
        $booking = $payment->booking()->firstOrFail();
        $this->notifications->queue(
            $payment->company_id, 'email', (string) $booking->contact_email,
            'payment_refunded', ['pnr' => (string) $booking->pnr, 'ref' => $payment->reference],
            $payment->booking_id,
        );

        return $payment;
    }
}
