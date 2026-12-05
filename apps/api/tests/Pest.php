<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Feature tests hit the real MariaDB engine (flight_test) — InnoDB locking
 * semantics are part of the spec, so sqlite is not acceptable here.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

require_once __DIR__.'/Support/booking_fixtures.php';

pest()->extend(TestCase::class)->in('Unit');

/*
 * Seed the roles catalogue + SkyGo tenant (company, branches, settings).
 * Needed by almost every identity/tenancy assertion.
 */
function seedIdentity(): void
{
    test()->seed([RolePermissionSeeder::class, TenantSeeder::class]);
}

function skygoCompany(): Company
{
    return Company::query()->where('code', 'SKYGO')->firstOrFail();
}

function staffUser(string $role = 'agent', ?Company $company = null, ?Branch $branch = null): User
{
    $user = User::factory()->staff($company)->create([
        'branch_id' => $branch?->id,
    ]);
    $user->assignRole($role);

    return $user;
}

function superAdmin(): User
{
    $user = User::factory()->staff()->create(['company_id' => null]);
    $user->assignRole('super-admin');

    return $user;
}
