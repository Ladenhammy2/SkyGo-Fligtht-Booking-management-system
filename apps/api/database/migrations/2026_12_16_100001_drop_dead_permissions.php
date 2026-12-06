<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Remove seeded permissions that no route/policy ever checks — granting them
 * was a no-op. Wired replacements: fleet.view/routes.view on read actions,
 * refunds.process + tickets.void on the refund/void endpoints.
 */
return new class extends Migration
{
    private const DEAD = [
        'users.create',      // staff onboarding goes through staff.invite
        'sessions.view',     // no session-listing endpoint exists
        'refunds.view',      // refunds are viewed via payments.view/bookings.view
        'ancillaries.sell',  // selling is bookings.update on the booking
        'tickets.view',      // tickets surface through bookings.view detail
        'tickets.reissue',   // reissue happens inside disruption rebook
    ];

    public function up(): void
    {
        $ids = DB::table('permissions')->whereIn('name', self::DEAD)->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Re-seed restores the catalogue if ever needed.
    }
};
