<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Services;

use App\Models\Company;
use App\Models\Payment;
use App\Models\ReconciliationRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Daily reconciliation: settlements recorded on `payments` vs cash
 * debits posted to the ledger — the mismatch list is the admin's
 * investigation queue.
 */
class ReconciliationService
{
    /** @return list<ReconciliationRun> */
    public function run(?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::now('UTC')->subDay();
        $runs = [];

        foreach (Company::query()->withoutGlobalScopes()->pluck('id') as $companyId) {
            $runs[] = $this->runForCompany((int) $companyId, $day);
        }

        return $runs;
    }

    public function runForCompany(int $companyId, CarbonImmutable $day): ReconciliationRun
    {
        $from = $day->startOfDay();
        $to = $day->endOfDay();

        $expected = (int) Payment::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'succeeded')
            ->whereBetween('paid_at', [$from, $to])
            ->sum('amount_minor');

        $posted = (int) DB::table('ledger_entries')
            ->join('ledger_journals', 'ledger_entries.journal_id', '=', 'ledger_journals.id')
            ->join('ledger_accounts', 'ledger_entries.account_id', '=', 'ledger_accounts.id')
            ->where('ledger_journals.company_id', $companyId)
            ->where('ledger_accounts.code', LedgerService::CASH)
            ->whereBetween('ledger_journals.booked_at', [$from, $to])
            ->sum('ledger_entries.debit_minor')
            - (int) DB::table('ledger_entries')
                ->join('ledger_journals', 'ledger_entries.journal_id', '=', 'ledger_journals.id')
                ->join('ledger_accounts', 'ledger_entries.account_id', '=', 'ledger_accounts.id')
                ->where('ledger_journals.company_id', $companyId)
                ->where('ledger_accounts.code', LedgerService::CASH)
                ->whereBetween('ledger_journals.booked_at', [$from, $to])
                ->sum('ledger_entries.credit_minor');

        $detail = $this->mismatchDetail($companyId, $from, $to);

        return ReconciliationRun::query()->withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $companyId, 'day' => $day->toDateString()],
            [
                'expected_minor' => $expected,
                'posted_minor' => $posted,
                'diff_minor' => $expected - $posted,
                'status' => $expected === $posted ? 'matched' : 'mismatch',
                'detail' => $detail,
                'ran_at' => now('UTC'),
            ],
        );
    }

    /**
     * Payments without a matching journal — the actionable part of a run.
     *
     * @return array{unposted_payment_ids: list<int>}
     */
    private function mismatchDetail(int $companyId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $paymentIds = Payment::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'succeeded')
            ->whereBetween('paid_at', [$from, $to])
            ->pluck('id');

        $posted = DB::table('ledger_journals')
            ->where('company_id', $companyId)
            ->whereIn('payment_id', $paymentIds)
            ->pluck('payment_id');

        return ['unposted_payment_ids' => array_values(array_map('intval', $paymentIds->diff($posted)->all()))];
    }
}
