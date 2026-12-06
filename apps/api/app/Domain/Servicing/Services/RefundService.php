<?php

declare(strict_types=1);

namespace App\Domain\Servicing\Services;

use App\Domain\Booking\Enums\PaymentStatus;
use App\Domain\Identity\Services\ApprovalService;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Servicing\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refund engine: fare-family rules + a 24h purchase window decide the
 * refundable amount; over-threshold requests stage through maker-checker;
 * execution reverses across succeeded payments via the provider, manual
 * entry, or a credit voucher — every line hits the ledger.
 */
class RefundService
{
    public function __construct(
        private PaymentService $payments,
        private ApprovalService $approvals,
        private NotificationService $notifications,
    ) {}

    /**
     * Amount still recoverable on a booking + the fee a full refund
     * would carry under fare rules and the 24h window.
     *
     * @return array{paid_minor: int, refundable_minor: int, fee_minor: int,
     *               within_24h: bool, rule_refundable: bool, currency: string}
     */
    public function refundability(Booking $booking): array
    {
        $open = $booking->payments()
            ->whereIn('status', [PaymentRecordStatus::Succeeded->value, PaymentRecordStatus::PartiallyRefunded->value])
            ->get();
        $paid = (int) $open->sum('amount_minor');
        $refunded = (int) $open->sum('refunded_minor');

        $earliestPaid = $open->min('paid_at');
        $within24h = $earliestPaid !== null && $earliestPaid->diffInHours(now('UTC')) < 24;

        // every segment's fare must be refundable for a full return
        $ruleRefundable = $booking->segments
            ->every(fn ($seg): bool => ($seg->fareFamily?->rules['refundable'] ?? false) === true);
        $fee = $within24h
            ? 0
            : (int) $booking->segments->max(fn ($seg) => (int) ($seg->fareFamily?->rules['refund_fee_minor'] ?? 0));

        return [
            'paid_minor' => $paid,
            'refundable_minor' => $paid - $refunded,
            'fee_minor' => $fee,
            'within_24h' => $within24h,
            'rule_refundable' => $ruleRefundable,
            'currency' => $booking->currency_code,
        ];
    }

    /**
     * Open a refund request. `amountMinor = 0` asks for the full
     * rule-computed return; an explicit amount is taken verbatim
     * (change down-fares) and skips the fare-rule fee.
     */
    public function request(
        Booking $booking, ?User $actor, int $amountMinor,
        string $reason, string $kind = 'full',
        string $method = 'provider',
    ): ?RefundRequest {
        $cap = $this->refundability($booking);

        if ($amountMinor === 0) { // "full" — compute per rules
            $eligible = $cap['within_24h'] || $cap['rule_refundable'];
            $amountMinor = $eligible ? max(0, $cap['refundable_minor'] - $cap['fee_minor']) : 0;
            if ($amountMinor === 0) {
                return null; // nothing refundable — caller just cancels
            }
        }
        abort_if($amountMinor > $cap['refundable_minor'], 422,
            'Refund exceeds the refundable balance.');

        $request = DB::transaction(function () use ($booking, $actor, $amountMinor, $reason, $kind, $method, $cap): RefundRequest {
            $r = RefundRequest::query()->create([
                'company_id' => $booking->company_id,
                'branch_id' => $actor?->branch_id,
                'booking_id' => $booking->id,
                'reference' => 'RF-'.Str::upper(Str::random(8)),
                'kind' => $amountMinor >= $cap['refundable_minor'] ? 'full' : 'partial',
                'method' => $method,
                'status' => RefundStatus::Pending,
                'amount_minor' => $amountMinor,
                'fee_minor' => $kind === 'full' ? $cap['fee_minor'] : 0,
                'currency_code' => $cap['currency'],
                'reason' => Str::limit($reason, 190),
                'requested_by' => $actor?->id,
            ]);

            // maker-checker — stage over-threshold refunds for approval
            if ($actor !== null && $amountMinor >= (int) config('payments.refund_threshold_minor', PHP_INT_MAX)) {
                $approval = $this->approvals->request('payments.refund', [
                    'refund_request_id' => $r->id,
                    'booking_id' => $booking->id,
                    'amount_minor' => $amountMinor,
                    'currency_code' => $cap['currency'],
                ], $actor, $r);
                $r->update(['approval_request_id' => $approval->id]);
            } else {
                $this->execute($r);
            }

            return $r->refresh();
        });

        return $request;
    }

    /** Execute an approved/unstaged refund across open payments. */
    public function execute(RefundRequest $request): RefundRequest
    {
        // claim once — a second executor hits the status guard
        $claimed = RefundRequest::query()
            ->where('id', $request->id)
            ->whereIn('status', [RefundStatus::Pending->value, RefundStatus::Approved->value])
            ->update(['status' => RefundStatus::Processed->value, 'processed_at' => now('UTC')]);
        if ($claimed === 0) {
            return $request->refresh();
        }

        try {
            DB::transaction(function () use ($request): void {
                $booking = Booking::query()->withoutGlobalScopes()->findOrFail($request->booking_id);
                $remaining = (int) $request->amount_minor;

                $open = $booking->payments()
                    ->whereIn('status', [PaymentRecordStatus::Succeeded->value, PaymentRecordStatus::PartiallyRefunded->value])
                    ->orderByDesc('paid_at')->get();
                foreach ($open as $payment) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $slice = min($remaining, $payment->amount_minor - (int) $payment->refunded_minor);
                    if ($slice <= 0) {
                        continue;
                    }
                    $this->payments->refund($payment, $request->requester,
                        'refund '.$request->reference, $slice, $request->method);
                    $remaining -= $slice;
                }
                abort_if($remaining > 0, 422, 'Refund exceeds settled payments — short by '.$remaining.'.');

                if ($request->method === 'voucher') {
                    $voucher = Voucher::query()->create([
                        'company_id' => $request->company_id,
                        'booking_id' => $booking->id,
                        'code' => 'VCR-'.Str::upper(Str::random(10)),
                        'amount_minor' => $request->amount_minor,
                        'remaining_minor' => $request->amount_minor,
                        'currency_code' => $request->currency_code,
                        'expires_at' => now('UTC')->addYear()->toDateString(),
                        'issued_by' => $request->requested_by,
                    ]);
                    $request->update(['voucher_id' => $voucher->id]);
                }

                // booking payment_status mirrors what's left
                $cap = $this->refundability($booking->refresh());
                $booking->update(['payment_status' => $cap['refundable_minor'] <= 0
                    ? PaymentStatus::Refunded
                    : PaymentStatus::PartiallyRefunded]);

                $this->notifications->queue(
                    $request->company_id, 'email', (string) $booking->contact_email,
                    'refund_processed', [
                        'pnr' => $booking->pnr, 'ref' => $request->reference,
                        'amount' => number_format($request->amount_minor / 100, 2).' '.$request->currency_code,
                    ], $booking->id,
                );
            });
        } catch (\Throwable $e) {
            $request->update(['status' => RefundStatus::Failed, 'meta' => ['error' => $e->getMessage()]]);
            throw $e;
        }

        return $request->refresh();
    }

    /** Checker approved — run the staged refund (ApplyRefundApproval). */
    public function executeApproved(int $refundRequestId): RefundRequest
    {
        $request = RefundRequest::query()->withoutGlobalScopes()
            ->findOrFail($refundRequestId);
        $request->update(['status' => RefundStatus::Approved]);

        return $this->execute($request);
    }
}
