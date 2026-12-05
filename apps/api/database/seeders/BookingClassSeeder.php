<?php

namespace Database\Seeders;

use App\Models\BookingClass;
use App\Models\Company;
use Illuminate\Database\Seeder;

class BookingClassSeeder extends Seeder
{
    public function run(): void
    {
        $skygo = Company::query()->where('code', 'SKYGO')->first()
            ?? Company::query()->firstOrFail();

        $classes = [
            // code, name, cabin, sort, primary
            ['F', 'First', 'first', 1, true],
            ['J', 'Business Flex', 'business', 1, true],
            ['C', 'Business Saver', 'business', 2, false],
            ['W', 'Premium Economy', 'premium_economy', 1, true],
            ['Y', 'Economy Flex', 'economy', 1, true],
            ['M', 'Economy Standard', 'economy', 2, false],
            ['B', 'Economy Saver', 'economy', 3, false],
            ['K', 'Economy Promo', 'economy', 4, false],
        ];

        foreach ($classes as [$code, $name, $cabin, $sort, $primary]) {
            BookingClass::query()->withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $skygo->id, 'code' => $code],
                [
                    'name' => $name, 'cabin' => $cabin,
                    'sort_order' => $sort, 'is_primary' => $primary,
                    'status' => 'active',
                ],
            );
        }
    }
}
