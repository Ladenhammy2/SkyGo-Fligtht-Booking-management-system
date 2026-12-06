<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Operations\Services\AlertService;
use App\Models\Company;
use Illuminate\Console\Command;

class CheckOpsAlerts extends Command
{
    protected $signature = 'ops:check-alerts {--company= : limit to one company id}';

    protected $description = 'Sweep ops alert checks (payment spike, queue backlog, hold expiry, missing aircraft) for all companies';

    public function handle(AlertService $alerts): int
    {
        $query = Company::query()->withoutGlobalScopes();
        if ($this->option('company') !== null) {
            $query->whereKey((int) $this->option('company'));
        }

        $raised = 0;
        foreach ($query->get(['id', 'code']) as $company) {
            $n = $alerts->sweep((int) $company->id);
            $raised += $n;
            if ($n > 0) {
                $this->info("{$company->code}: {$n} alert(s) raised");
            }
        }
        $this->info("done — {$raised} alert(s) raised");

        return self::SUCCESS;
    }
}
