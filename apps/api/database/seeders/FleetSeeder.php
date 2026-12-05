<?php

namespace Database\Seeders;

use App\Domain\Fleet\Enums\AircraftStatus;
use App\Domain\Fleet\Enums\CabinClass;
use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Fleet\Enums\SeatMapTemplateStatus;
use App\Domain\Fleet\Enums\SeatType;
use App\Models\Aircraft;
use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\Company;
use App\Models\SeatMapTemplate;
use Illuminate\Database\Seeder;

class FleetSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['iata_code' => '738', 'icao_code' => 'B738', 'manufacturer' => 'Boeing', 'name' => 'Boeing 737-800', 'typical_seats' => 189, 'mtow_kg' => 79015, 'range_km' => 5436, 'cruise_speed_kmh' => 842],
            ['iata_code' => '32N', 'icao_code' => 'A20N', 'manufacturer' => 'Airbus', 'name' => 'Airbus A320neo', 'typical_seats' => 186, 'mtow_kg' => 79000, 'range_km' => 6300, 'cruise_speed_kmh' => 839],
            ['iata_code' => 'E95', 'icao_code' => 'E295', 'manufacturer' => 'Embraer', 'name' => 'Embraer E195-E2', 'typical_seats' => 132, 'mtow_kg' => 61500, 'range_km' => 4815, 'cruise_speed_kmh' => 833],
            ['iata_code' => 'AT7', 'icao_code' => 'AT76', 'manufacturer' => 'ATR', 'name' => 'ATR 72-600', 'typical_seats' => 70, 'mtow_kg' => 23000, 'range_km' => 1528, 'cruise_speed_kmh' => 510],
        ];
        foreach ($types as $t) {
            AircraftType::query()->firstOrCreate(['iata_code' => $t['iata_code']], $t);
        }

        // ---- Illustrative templates ---------------------------------------
        $b738 = AircraftType::query()->where('iata_code', '738')->firstOrFail();
        $e295 = AircraftType::query()->where('iata_code', 'E95')->firstOrFail();

        $tpl738 = $this->template($b738, 'Illustrative 3-3 all-region layout', function (): array {
            $cells = [];
            // Business rows 1-3: 2-2 (A C | D F), premium type.
            for ($r = 1; $r <= 3; $r++) {
                $cells = array_merge($cells, $this->row($r, 'ACDF', 2, [
                    'cabin' => CabinClass::Business->value,
                    'seat_type' => SeatType::Premium->value,
                ]));
            }
            // Extra-legroom rows 4-8 + exit rows 12-13: 3-3 ABC | DEF.
            for ($r = 4; $r <= 8; $r++) {
                $cells = array_merge($cells, $this->row($r, 'ABCDEF', 3, [
                    'cabin' => CabinClass::PremiumEconomy->value,
                    'seat_type' => SeatType::ExtraLegroom->value,
                ]));
            }
            for ($r = 9; $r <= 28; $r++) {
                $attrs = ['cabin' => CabinClass::Economy->value, 'seat_type' => SeatType::Regular->value];
                if (in_array($r, [12, 13], true)) {
                    $attrs['seat_type'] = SeatType::ExtraLegroom->value;
                    $attrs['is_exit'] = true;
                }
                $cells = array_merge($cells, $this->row($r, 'ABCDEF', 3, $attrs));
            }
            // Tail blocks.
            foreach (['LAV', 'GLY'] as $i => $label) {
                $cells[] = $this->block(29, $i === 0 ? 1 : 5, $label);
            }

            return $cells;
        });

        $tplE95 = $this->template($e295, 'Illustrative 2-2 regional layout', function (): array {
            $cells = [];
            for ($r = 1; $r <= 26; $r++) {
                $attrs = ['cabin' => CabinClass::Economy->value, 'seat_type' => SeatType::Regular->value];
                if ($r <= 4) {
                    $attrs['seat_type'] = SeatType::Preferred->value;
                }
                if (in_array($r, [12, 13], true)) {
                    $attrs['seat_type'] = SeatType::ExtraLegroom->value;
                    $attrs['is_exit'] = true;
                }
                $cells = array_merge($cells, $this->row($r, 'ABCD', 2, $attrs));
            }
            $cells[] = $this->block(27, 1, 'LAV');

            return $cells;
        });

        // ---- SkyGo fleet ----------------------------------------------------
        $skygo = Company::query()->where('code', 'SKYGO')->first()
            ?? Company::query()->firstOrFail();
        $jub = Airport::query()->where('iata_code', 'JUB')->first();
        $wau = Airport::query()->where('iata_code', 'WUU')->first()
            ?? Airport::query()->where('iata_code', 'WUA')->first();
        $at7 = AircraftType::query()->where('iata_code', 'AT7')->firstOrFail();

        $fleet = [
            ['registration' => '5X-SKY', 'name' => 'Spirit of Juba', 'type' => $b738, 'tpl' => $tpl738, 'base' => $jub, 'status' => AircraftStatus::Active, 'hours' => 18420, 'cycles' => 9210, 'year' => 2016],
            ['registration' => '5X-KWI', 'name' => 'Nile Heron', 'type' => $e295, 'tpl' => $tplE95, 'base' => $jub, 'status' => AircraftStatus::Active, 'hours' => 5210, 'cycles' => 3180, 'year' => 2021],
            ['registration' => '5X-MLK', 'name' => null, 'type' => $at7, 'tpl' => null, 'base' => $wau, 'status' => AircraftStatus::Maintenance, 'hours' => 22140, 'cycles' => 18330, 'year' => 2011],
        ];
        foreach ($fleet as $f) {
            Aircraft::query()->withoutGlobalScopes()->updateOrCreate(
                ['registration' => $f['registration']],
                [
                    'company_id' => $skygo->id,
                    'aircraft_type_id' => $f['type']->id,
                    'seat_map_template_id' => $f['tpl']?->id,
                    'name' => $f['name'],
                    'operator' => 'SkyGo Airways',
                    'base_airport_id' => $f['base']?->id,
                    'status' => $f['status'],
                    'flight_hours_total' => $f['hours'],
                    'flight_cycles_total' => $f['cycles'],
                    'manufacture_year' => $f['year'],
                ],
            );
        }
    }

    /**
     * Build one cabin row: contiguous letters, aisle inserted after
     * $aisleAfter columns.
     *
     * @param  array<string, mixed>  $attrs
     * @return list<array<string, mixed>>
     */
    private function row(int $row, string $letters, int $aisleAfter, array $attrs): array
    {
        $cells = [];
        $letters = str_split($letters);
        foreach ($letters as $i => $letter) {
            if ($aisleAfter > 0 && $i === $aisleAfter) {
                $cells[] = [
                    'row_number' => $row, 'column_index' => $i + 1,
                    'kind' => SeatKind::Aisle->value, 'seat_letter' => null,
                ];
            }
            $cells[] = array_merge([
                'row_number' => $row,
                'column_index' => $aisleAfter > 0 && $i >= $aisleAfter ? $i + 2 : $i + 1,
                'seat_letter' => $letter,
                'kind' => SeatKind::Seat->value,
            ], $attrs);
        }

        return $cells;
    }

    /** @return array<string, mixed> */
    private function block(int $row, int $col, string $label): array
    {
        return [
            'row_number' => $row, 'column_index' => $col,
            'kind' => SeatKind::Block->value, 'block_label' => $label,
            'seat_letter' => null,
        ];
    }

    private function template(AircraftType $type, string $name, \Closure $grid): SeatMapTemplate
    {
        $tpl = SeatMapTemplate::query()->firstOrCreate(
            ['aircraft_type_id' => $type->id, 'name' => $name],
            ['status' => SeatMapTemplateStatus::Active, 'version' => 1],
        );
        if ($tpl->seats()->doesntExist()) {
            $tpl->seats()->createMany($grid());
        }

        return $tpl;
    }
}
