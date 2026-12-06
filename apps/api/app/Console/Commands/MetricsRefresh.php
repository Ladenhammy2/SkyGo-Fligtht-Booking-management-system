<?php

namespace App\Console\Commands;

use App\Domain\Reporting\Services\MetricsService;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Refreshes dashboard_snapshots for yesterday + today (per company). */
class MetricsRefresh extends Command
{
    protected $signature = 'metrics:refresh
        {--company= : limit to one company id}
        {--days=2 : how many trailing days to resnapshot}';

    protected $description = 'Refresh dashboard metric snapshots';

    public function handle(MetricsService $metrics): int
    {
        $companies = Company::query()->withoutGlobalScopes()
            ->when($this->option('company') !== null,
                fn ($q) => $q->where('id', (int) $this->option('company')))
            ->get();

        $days = max(1, (int) $this->option('days'));
        foreach ($companies as $company) {
            for ($i = 0; $i < $days; $i++) {
                $metrics->snapshot($company, CarbonImmutable::now('UTC')->subDays($i)->startOfDay());
            }
            $this->info("company {$company->id}: {$days} day(s) refreshed");
        }

        return self::SUCCESS;
    }
}
