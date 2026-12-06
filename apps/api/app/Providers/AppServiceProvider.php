<?php

namespace App\Providers;

use App\Domain\Checkin\Services\NullPnrExporter;
use App\Domain\Checkin\Services\PnrExporter;
use App\Domain\Identity\Events\ApprovalApproved;
use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Services\LogSms;
use App\Domain\Payments\Listeners\ApplyOfflinePaymentApproval;
use App\Domain\Payments\Listeners\ApplyRefundApproval;
use App\Domain\Pricing\Listeners\ApplyPricingApproval;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Fresh instance per HTTP request / queue job.
        $this->app->scoped(CompanyContext::class);
        $this->app->bind(SmsGateway::class, LogSms::class);
        $this->app->bind(PnrExporter::class, NullPnrExporter::class);
    }

    public function boot(): void
    {
        // PCI rail guard — the fake/test provider must never be reachable in
        // production. Hard-fail boot so a bad PAYMENTS_ENABLED can't go live.
        if ($this->app->isProduction()) {
            $unsafe = array_intersect(
                ['fake'],
                (array) config('payments.enabled', []),
            );
            if ($unsafe !== []) {
                throw new \RuntimeException(
                    'PAYMENTS_ENABLED includes a test provider ('.implode(',', $unsafe)
                    .') — remove it before running in production.',
                );
            }
        }

        // super-admin bypasses every permission check (RolePermissionSeeder).
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        // maker-checker: pricing payloads execute on approval
        Event::listen(ApprovalApproved::class, ApplyPricingApproval::class);
        Event::listen(ApprovalApproved::class, ApplyOfflinePaymentApproval::class);
        Event::listen(ApprovalApproved::class, ApplyRefundApproval::class);
    }
}
