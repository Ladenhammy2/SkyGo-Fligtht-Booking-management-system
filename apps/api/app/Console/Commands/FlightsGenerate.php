<?php

namespace App\Console\Commands;

use App\Domain\Network\Services\ScheduleService;
use App\Models\Company;
use Illuminate\Console\Command;

class FlightsGenerate extends Command
{
    protected $signature = 'flights:generate
        {--company= : Company id (default: all companies with active schedules)}
        {--horizon=330 : Days ahead to generate (max 400)}';

    protected $description = 'Generate dated flights from active schedules (idempotent gap-fill)';

    public function handle(ScheduleService $service): int
    {
        $horizon = min((int) $this->option('horizon'), 400);

        $companies = $this->option('company') !== null
            ? Company::query()->whereKey((int) $this->option('company'))->get()
            : Company::query()->whereHas(
                'schedules',
                fn ($q) => $q->withoutGlobalScopes()->where('status', 'active'),
            )->get();

        if ($companies->isEmpty()) {
            $this->warn('No companies with active schedules found.');

            return self::SUCCESS;
        }

        foreach ($companies as $company) {
            $result = $service->generateAll($company->id, $horizon);
            $this->info(
                "{$company->code}: {$result['schedules']} schedules, "
                ."{$result['created']} flights created, {$result['skipped']} skipped.",
            );
        }

        return self::SUCCESS;
    }
}
