<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Fresh instance per HTTP request / queue job.
        $this->app->scoped(CompanyContext::class);
    }

    public function boot(): void
    {
        // super-admin bypasses every permission check (RolePermissionSeeder).
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);
    }
}
