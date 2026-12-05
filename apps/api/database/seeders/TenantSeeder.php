<?php

namespace Database\Seeders;

use App\Domain\Identity\Enums\BranchType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->firstOrCreate(
            ['code' => 'SKYGO'],
            ['name' => 'SkyGo Airways', 'status' => 'active']
        );

        foreach ([
            ['code' => 'HQ', 'name' => 'Juba Headquarters', 'type' => BranchType::Headquarters],
            ['code' => 'JUB', 'name' => 'Juba Airport Counter', 'type' => BranchType::AirportCounter],
            ['code' => 'WAU', 'name' => 'Wau Sales Office', 'type' => BranchType::Office],
        ] as $branch) {
            Branch::query()->withoutGlobalScope('company')->firstOrCreate(
                ['company_id' => $company->id, 'code' => $branch['code']],
                ['name' => $branch['name'], 'type' => $branch['type'], 'status' => 'active']
            );
        }

        // Global display defaults — every screen renders via MoneyText /
        // DateTimeText driven by these keys (global rules).
        foreach ([
            'currency' => 'USD',
            'currency_precision' => 2,
            'timezone' => 'Africa/Juba',
            'date_format' => 'd M Y',
            'locale' => 'en',
        ] as $key => $value) {
            Setting::put($key, $value);
        }
    }
}
