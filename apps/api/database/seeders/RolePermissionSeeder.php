<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Full permission catalogue for all modules — later phases attach their
 * policies to these names; the admin shell hides nav groups by them.
 * Naming: <entity>.<action>. super-admin bypasses via Gate::before.
 */
class RolePermissionSeeder extends Seeder
{
    /** @var list<string> */
    private const PERMISSIONS = [
        // identity & tenancy
        'dashboard.view',
        'users.view', 'users.create', 'users.update', 'users.suspend',
        'roles.view', 'roles.manage',
        'staff.invite', 'staff.revoke',
        'sessions.view', 'sessions.revoke',
        'companies.view', 'companies.manage',
        'branches.view', 'branches.manage',
        'settings.view', 'settings.manage',
        'audit.view',
        'approvals.view', 'approvals.request', 'approvals.act',
        // master data
        'airports.manage', 'destinations.manage', 'countries.manage', 'currencies.manage',
        'cities.manage', 'exchange_rates.manage', 'airlines.manage', 'media.upload',
        // fleet & network
        'fleet.view', 'fleet.manage', 'seatmaps.manage',
        'routes.view', 'routes.manage', 'schedules.manage',
        'flights.view', 'flights.manage',
        // inventory & pricing
        'inventory.view', 'inventory.manage',
        'fares.view', 'fares.manage', 'taxes.manage', 'promos.manage', 'ancillaries.manage',
        // booking & servicing
        'bookings.view', 'bookings.create', 'bookings.update', 'bookings.cancel',
        'refunds.view', 'refunds.process',
        'ancillaries.view', 'ancillaries.sell',
        // payments & ticketing
        'payments.view', 'payments.capture', 'payments.refund',
        'ledger.view', 'reconciliation.manage',
        'tickets.view', 'tickets.void', 'tickets.reissue',
        // operations
        'opsboard.view', 'disruptions.manage', 'manifests.view',
        'checkin.desk', 'checkin.gate',
        // reporting & content
        'reports.view', 'reports.export',
        'cms.manage', 'notifications.manage',
    ];

    /** @var array<string, list<string>> */
    private const ROLE_PERMISSIONS = [
        'manager' => [
            'dashboard.view',
            'bookings.view', 'bookings.create', 'bookings.update', 'bookings.cancel',
            'refunds.view', 'refunds.process',
            'ancillaries.view', 'ancillaries.sell',
            'inventory.view', 'inventory.manage', 'flights.view',
            'fares.view', 'fares.manage', 'taxes.manage', 'promos.manage', 'ancillaries.manage',
            'opsboard.view', 'disruptions.manage', 'manifests.view',
            'fleet.view', 'fleet.manage', 'seatmaps.manage',
            'routes.view', 'routes.manage', 'schedules.manage', 'flights.manage',
            'checkin.desk', 'checkin.gate',
            'reports.view',
            'approvals.view', 'approvals.request',
            'users.view', 'staff.invite',
        ],
        'agent' => [
            'dashboard.view',
            'bookings.view', 'bookings.create', 'bookings.update',
            'ancillaries.view', 'ancillaries.sell',
            'inventory.view', 'flights.view',
            'checkin.desk',
            'approvals.request',
        ],
        'finance' => [
            'dashboard.view',
            'payments.view', 'payments.capture', 'payments.refund',
            'refunds.view', 'refunds.process',
            'ledger.view', 'reconciliation.manage',
            'tickets.view', 'tickets.void', 'tickets.reissue',
            'bookings.view',
            'reports.view', 'reports.export',
            'approvals.view', 'approvals.act',
        ],
        'support' => [
            'dashboard.view',
            'bookings.view', 'users.view', 'inventory.view', 'flights.view',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        // super-admin exists for Gate::before; company-admin gets the full set.
        Role::findOrCreate('super-admin', 'web');
        Role::findOrCreate('company-admin', 'web')
            ->syncPermissions(Permission::query()->pluck('name'));

        foreach (self::ROLE_PERMISSIONS as $role => $permissions) {
            Role::findOrCreate($role, 'web')->syncPermissions($permissions);
        }
    }
}
