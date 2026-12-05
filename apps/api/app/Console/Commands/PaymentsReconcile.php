<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ledger\Services\ReconciliationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class PaymentsReconcile extends Command
{
    protected $signature = 'payments:reconcile {--date= : Day to reconcile (Y-m-d), defaults to yesterday}';

    protected $description = 'Compare settled payments vs ledger cash postings per company per day.';

    public function handle(ReconciliationService $recon): int
    {
        $day = $this->option('date')
            ? CarbonImmutable::parse($this->option('date'))
            : CarbonImmutable::now('UTC')->subDay();

        foreach ($recon->run($day) as $run) {
            $this->line(sprintf(
                'company %d %s: expected %d, posted %d, diff %d → %s',
                $run->company_id, $run->day->toDateString(),
                $run->expected_minor, $run->posted_minor, $run->diff_minor, $run->status,
            ));
        }

        return self::SUCCESS;
    }
}
