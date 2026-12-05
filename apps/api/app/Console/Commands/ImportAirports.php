<?php

namespace App\Console\Commands;

use App\Models\Airport;
use App\Models\City;
use App\Models\Country;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Signature('airports:import
    {path : CSV file (iata_code,icao_code,name,municipality,country_iso2,timezone,latitude,longitude,elevation_ft,terminals,status)}
    {--dry-run : Validate rows without writing}')]
#[Description('Import airports (+ their cities/countries) from CSV — upserts on IATA code')]
class ImportAirports extends Command
{
    public function handle(): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path)) {
            $this->components->error("File not found: {$path}");

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        [$imported, $skipped, $errors] = $this->import($path, $dry);

        $this->components->info(
            ($dry ? '[dry-run] ' : '')."{$imported} airports imported, {$skipped} skipped, ".count($errors).' errors'
        );
        foreach ($errors as $error) {
            $this->components->warn($error);
        }

        return $errors === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{0: int, 1: int, 2: list<string>}
     */
    private function import(string $path, bool $dry): array
    {
        $imported = 0;
        $skipped = 0;
        $errors = [];

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [0, 0, ["Cannot open {$path}"]];
        }
        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);

            return [0, 0, ['Empty or unreadable CSV']];
        }
        /** @var list<string> $header */
        $header = array_map(fn ($h) => trim((string) $h), $header);
        $columns = count($header);
        $rowNo = 1;

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                $rowNo++;
                if (count($row) !== $columns) {
                    $skipped++;

                    continue;
                }
                $data = array_combine($header, $row);
                if (empty($data['iata_code'])) {
                    $skipped++;

                    continue;
                }
                try {
                    $this->importRow($data);
                    $imported++;
                } catch (\Throwable $e) {
                    $errors[] = "Row {$rowNo} [{$data['iata_code']}]: {$e->getMessage()}";
                }
            }
            if ($dry) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $errors[] = "Fatal: {$e->getMessage()}";
        }
        fclose($handle);

        return [$imported, $skipped, $errors];
    }

    /** @param array<string, string|null> $data */
    private function importRow(array $data): void
    {
        $iata = strtoupper(trim((string) $data['iata_code']));
        if (strlen($iata) !== 3) {
            throw new \InvalidArgumentException('IATA code must be 3 letters');
        }

        $iso2 = strtoupper(trim((string) ($data['country_iso2'] ?? '')));
        $country = $iso2 !== '' ? Country::firstWhere('iso2', $iso2) : null;

        $municipality = trim((string) ($data['municipality'] ?? '')) ?: null;
        $city = null;
        if ($municipality !== null && $country !== null) {
            $city = City::firstOrCreate(
                ['name' => $municipality, 'country_id' => $country->id],
                ['timezone' => $data['timezone'] ?? null]
            );
        }

        Airport::updateOrCreate(
            ['iata_code' => $iata],
            [
                'icao_code' => strtoupper(trim((string) ($data['icao_code'] ?? ''))) ?: null,
                'name' => trim((string) $data['name']),
                'municipality' => $municipality,
                'city_id' => $city?->id,
                'timezone' => $data['timezone'] ?: null,
                'latitude' => $this->num($data['latitude'] ?? null),
                'longitude' => $this->num($data['longitude'] ?? null),
                'elevation_ft' => $this->int($data['elevation_ft'] ?? null),
                'terminals' => $this->int($data['terminals'] ?? null),
                'status' => Str::lower(trim((string) ($data['status'] ?? 'active'))) ?: 'active',
            ]
        );
    }

    private function num(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : number_format((float) $v, 6, '.', '');
    }

    private function int(?string $v): ?int
    {
        $v = trim((string) $v);

        return $v === '' ? null : (int) $v;
    }
}
