<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            TenantSeeder::class,
            SuperAdminSeeder::class,
            MasterDataSeeder::class,
        ]);

        Artisan::call('airports:import', ['path' => database_path('data/airports.csv')]);

        $this->call(DestinationSeeder::class);
        $this->call(DestinationSectionsSeeder::class);
        $this->call(FleetSeeder::class);
        $this->call(NetworkSeeder::class);
        $this->call(BookingClassSeeder::class);
        $this->call(PricingSeeder::class);
        $this->call(NotificationTemplateSeeder::class);
        $this->call(CmsContentSeeder::class);

        // Dated flights from the seeded schedules (unpublished — admins
        // publish the window they want to sell; the timetable is empty
        // until at least one flight is published).
        Artisan::call('flights:generate');
    }
}
