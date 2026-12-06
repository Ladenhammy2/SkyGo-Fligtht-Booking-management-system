<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Services;

use App\Domain\Ledger\Enums\LedgerAccountType;
use App\Models\LedgerAccount;
use App\Models\LedgerJournal;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Double-entry ledger — every monetary movement posts a balanced
 * journal (Σ debits = Σ credits) in one transaction. Chart of accounts
 * is a minimal per-company set, firstOrCreate'd on demand.
 */
class LedgerService
{
    public const CASH = '1000';

    public const REVENUE = '4000';

    public const REFUNDS = '5000';

    public const VOUCHERS = '2100';

    /** @var array<int, array{name: string, type: LedgerAccountType}> */
    private const CHART = [
        self::CASH => ['name' => 'Cash & settlements', 'type' => LedgerAccountType::Asset],
        self::VOUCHERS => ['name' => 'Vouchers issued', 'type' => LedgerAccountType::Liability],
        self::REVENUE => ['name' => 'Ticket revenue', 'type' => LedgerAccountType::Revenue],
        self::REFUNDS => ['name' => 'Refunds paid', 'type' => LedgerAccountType::Expense],
    ];

    /** Post a payment capture: debit cash, credit revenue. */
    public function postPaymentReceived(Payment $payment): LedgerJournal
    {
        return $this->post(
            companyId: $payment->company_id,
            lines: [
                ['account' => self::CASH, 'debit' => $payment->amount_minor, 'memo' => 'Payment '.$payment->reference],
                ['account' => self::REVENUE, 'credit' => $payment->amount_minor, 'memo' => 'Booking #'.$payment->booking_id],
            ],
            source: 'payment',
            bookingId: $payment->booking_id,
            paymentId: $payment->id,
            memo: 'Payment captured '.$payment->reference,
        );
    }

    /** Post a refund: debit refunds expense, credit cash back out. */
    /** Post a refund: debit refunds-paid, credit cash (money out) or vouchers-issued (credit out). */
    public function postRefund(Payment $payment, ?int $amountMinor = null, string $method = 'provider'): LedgerJournal
    {
        $amount = $amountMinor ?? $payment->amount_minor;
        $credit = $method === 'voucher' ? self::VOUCHERS : self::CASH;

        return $this->post(
            companyId: $payment->company_id,
            lines: [
                ['account' => self::REFUNDS, 'debit' => $amount, 'memo' => 'Refund '.$payment->reference],
                ['account' => $credit, 'credit' => $amount, 'memo' => 'Refund '.$payment->reference],
            ],
            source: 'payment',
            bookingId: $payment->booking_id,
            paymentId: $payment->id,
            memo: 'Refund issued '.$payment->reference.($amount !== $payment->amount_minor ? ' (partial)' : ''),
        );
    }

    /**
     * @param  list<array{account: string, debit?: int, credit?: int, memo?: string}>  $lines
     */
    public function post(
        int $companyId,
        array $lines,
        string $source,
        ?int $bookingId = null,
        ?int $paymentId = null,
        ?string $memo = null,
    ): LedgerJournal {
        $debits = 0;
        $credits = 0;
        foreach ($lines as $l) {
            $debits += (int) ($l['debit'] ?? 0);
            $credits += (int) ($l['credit'] ?? 0);
        }
        if ($debits !== $credits || $debits === 0) {
            throw ValidationException::withMessages([
                'journal' => ["Unbalanced journal: debits {$debits} ≠ credits {$credits}."],
            ]);
        }

        return DB::transaction(function () use ($companyId, $lines, $source, $bookingId, $paymentId, $memo): LedgerJournal {
            $journal = LedgerJournal::query()->create([
                'company_id' => $companyId,
                'booking_id' => $bookingId,
                'payment_id' => $paymentId,
                'source' => $source,
                'memo' => $memo,
                'booked_at' => now('UTC'),
            ]);

            foreach ($lines as $l) {
                $journal->entries()->create([
                    'account_id' => $this->account($companyId, $l['account'])->id,
                    'debit_minor' => (int) ($l['debit'] ?? 0),
                    'credit_minor' => (int) ($l['credit'] ?? 0),
                    'memo' => $l['memo'] ?? null,
                ]);
            }

            return $journal;
        });
    }

    private function account(int $companyId, string $code): LedgerAccount
    {
        $meta = self::CHART[$code] ?? ['name' => $code, 'type' => LedgerAccountType::Asset];

        return LedgerAccount::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $companyId, 'code' => $code],
            ['name' => $meta['name'], 'type' => $meta['type']],
        );
    }
}
