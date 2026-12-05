<?php

namespace Database\Seeders;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Seeder;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        /** @var User $admin */
        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@skygo.example'],
            [
                'name' => 'SkyGo Administrator',
                'password' => config('skygo.auth.seed_admin_password'),
                'type' => UserType::Staff,
                'status' => UserStatus::Active,
                'company_id' => null,
                'password_changed_at' => now(),
            ]
        );

        if (! $admin->hasRole('super-admin')) {
            $admin->assignRole('super-admin');
        }
    }
}
