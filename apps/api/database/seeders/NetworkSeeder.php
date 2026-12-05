<?php

namespace Database\Seeders;

use App\Domain\Network\Enums\ScheduleStatus;
use App\Models\Aircraft;
use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\Company;
use App\Models\Route;
use App\Models\Schedule;
use Illuminate\Database\Seeder;

class NetworkSeeder extends Seeder
{
    public function run(): void
    {
        $skygo = Company::query()->where('code', 'SKYGO')->first()
            ?? Company::query()->firstOrFail();

        $airport = fn (string $iata) => Airport::query()->where('iata_code', $iata)->firstOrFail();
        $type = fn (string $iata) => AircraftType::query()->where('iata_code', $iata)->firstOrFail();
        $ac = fn (string $reg) => Aircraft::query()->withoutGlobalScopes()
            ->where('registration', $reg)->first();

        $mk = function (string $o, string $d, ?int $nm = null) use ($skygo, $airport): Route {
            return Route::query()->withoutGlobalScopes()->updateOrCreate(
                [
                    'company_id' => $skygo->id,
                    'origin_airport_id' => $airport($o)->id,
                    'destination_airport_id' => $airport($d)->id,
                ],
                ['distance_nm' => $nm, 'status' => 'active'],
            );
        };

        $jubAdd = $mk('JUB', 'ADD', 470);
        $jubNbo = $mk('JUB', 'NBO', 545);
        $jubWuu = $mk('JUB', 'WUU', 205);
        $jubEbb = $mk('JUB', 'EBB', 410);
        $jubDxb = $mk('JUB', 'DXB', 1520);

        $today = now()->toDateString();
        $horizon = now()->addMonths(11)->toDateString();

        $schedules = [
            // JUB→ADD daily 09:00→11:15 (CAT→EAT, +1h tz), B738, 5X-SKY
            ['route' => $jubAdd, 'fn' => 'SK101', 'type' => '738', 'ac' => '5X-SKY',
                'dow' => [1, 2, 3, 4, 5, 6, 7], 'dep' => '09:00', 'arr' => '11:15', 'off' => 0, 'ta' => 50],
            // JUB→NBO Mon/Wed/Fri 14:00→16:00, E95, 5X-KWI
            ['route' => $jubNbo, 'fn' => 'SK201', 'type' => 'E95', 'ac' => '5X-KWI',
                'dow' => [1, 3, 5], 'dep' => '14:00', 'arr' => '16:00', 'off' => 0, 'ta' => 40],
            // JUB→WUU Tue/Thu/Sat 08:30→09:20, AT7 (5X-MLK in maintenance → no aircraft)
            ['route' => $jubWuu, 'fn' => 'SK301', 'type' => 'AT7', 'ac' => null,
                'dow' => [2, 4, 6], 'dep' => '08:30', 'arr' => '09:20', 'off' => 0, 'ta' => 35],
            // JUB→EBB Sun/Thu 17:30→18:45, E95
            ['route' => $jubEbb, 'fn' => 'SK401', 'type' => 'E95', 'ac' => '5X-KWI',
                'dow' => [4, 7], 'dep' => '17:30', 'arr' => '18:45', 'off' => 0, 'ta' => 40],
            // JUB→DXB Tue/Fri 22:00→05:30+1 (overnight), B738
            ['route' => $jubDxb, 'fn' => 'SK501', 'type' => '738', 'ac' => '5X-SKY',
                'dow' => [2, 5], 'dep' => '22:00', 'arr' => '05:30', 'off' => 1, 'ta' => 60],
        ];

        foreach ($schedules as $s) {
            Schedule::query()->withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $skygo->id, 'flight_number' => $s['fn']],
                [
                    'route_id' => $s['route']->id,
                    'aircraft_type_id' => $type($s['type'])->id,
                    'aircraft_id' => $s['ac'] !== null ? $ac($s['ac'])?->id : null,
                    'days_of_week' => $s['dow'],
                    'valid_from' => $today,
                    'valid_to' => $horizon,
                    'dep_time_local' => $s['dep'],
                    'arr_time_local' => $s['arr'],
                    'arr_day_offset' => $s['off'],
                    'turnaround_minutes' => $s['ta'],
                    'status' => ScheduleStatus::Active,
                ],
            );
        }
    }
}
