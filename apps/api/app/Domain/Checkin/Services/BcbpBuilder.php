<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Services;

use App\Models\BookingPassenger;
use App\Models\Flight;
use App\Models\PaxCheckin;
use Carbon\CarbonImmutable;

/**
 * IATA Resolution 792 BCBP ("Bar Coded Boarding Pass") payload builder.
 *
 * Emits the M-type mandatory field string plus a minimal variable field
 * (`>` + version `5` + zero-size conditional block). The produced string is
 * symbology-agnostic: per Reso 792 the printed symbol is PDF417; in this
 * implementation the same payload is rendered as a QR code for the mobile
 * pass (PDF417 rendering is a production-hardware concern — see PLAN §13).
 *
 * Field layout (mandatory, per leg):
 *   M{legs}{name:20}{E-ticket:1}
 *   {pnr:7}{from:3}{to:3}{carrier:3}{flight:5}{julian:3}{cabin:1}{seat:4}{seq:5}{status:1}
 *   then {variable-size:2 hex} + variable field `>5` + `00`
 */
final class BcbpBuilder
{
    /** Build the full BCBP payload for an issued pass. */
    public function build(PaxCheckin $checkin): string
    {
        $pax = $checkin->passenger;
        $segment = $checkin->segment;
        $flight = $segment?->flight;
        $route = $flight?->route;
        abort_if($pax === null || $flight === null || $route === null, 500, 'BCBP requires passenger + flight.');

        $out = 'M1'
            .str_pad($this->name($pax), 20)
            .'E'
            .$this->field((string) $pax->booking?->pnr, 7)
            .$this->field((string) $route->origin?->iata_code, 3)
            .$this->field((string) $route->destination?->iata_code, 3)
            .$this->field((string) $route->airline?->iata_code, 3)
            .$this->flightNumber((string) $flight->flight_number)
            .str_pad((string) CarbonImmutable::instance($flight->dep_at_utc)->dayOfYear, 3, '0', STR_PAD_LEFT)
            .$this->cabin($checkin)
            .$this->seat($checkin)
            .str_pad(substr((string) $checkin->id, -5), 5, '0', STR_PAD_LEFT)
            .' '; // passenger status — blank (not first/last leg flags used)

        $variable = '>500'; // version 5, empty conditional block

        return $out.str_pad(dechex(strlen($variable)), 2, '0', STR_PAD_LEFT).$variable;
    }

    /**
     * Pull the routing keys a gate scanner needs out of a raw payload.
     * The scan itself is always DB-verified — parsing only locates the row.
     *
     * @return array{pnr: string, carrier: string, flight_no: string, seat: string}|null
     */
    public function parse(string $payload): ?array
    {
        $payload = strtoupper(trim($payload));
        if (! preg_match('/^M\d.{21}.{7}(.{3})(.{3})(.{3})(.{5}).{3}.{1}(.{4})/', $payload, $m)) {
            return null;
        }
        // name 20 + eticket 1 consumed by .{21}; pnr is next 7 — re-slice for clarity
        if (! preg_match('/^M\d.{20}.{1}(.{7})/', $payload, $p)) {
            return null;
        }

        return [
            'pnr' => trim($p[1]),
            'from' => $m[1],
            'to' => $m[2],
            'carrier' => trim($m[3]),
            'flight_no' => ltrim(trim($m[4]), '0') ?: '0',
            'seat' => ltrim($m[5], '0') ?: '0',
        ];
    }

    private function name(BookingPassenger $pax): string
    {
        $name = strtoupper($pax->last_name.'/'.$pax->first_name);
        $name = preg_replace('/[^A-Z\/ ]/', '', $name) ?? '';

        return substr($name, 0, 20);
    }

    /** Uppercase, strip non-alpha, right-pad to length. */
    private function field(string $value, int $len): string
    {
        $value = preg_replace('/[^A-Z0-9]/', '', strtoupper($value)) ?? '';

        return str_pad(substr($value, 0, $len), $len);
    }

    /** 4-digit numeric flight + trailing pad to 5. */
    private function flightNumber(string $flightNumber): string
    {
        $num = preg_replace('/\D/', '', $flightNumber) ?? '';

        return str_pad(substr(str_pad($num, 4, '0', STR_PAD_LEFT), 0, 5), 5);
    }

    private function cabin(PaxCheckin $checkin): string
    {
        $seat = $checkin->seat;
        $cabin = $seat?->cabin->value ?? $checkin->segment?->bookingClass?->cabin->value ?? 'Y';

        return substr(strtoupper((string) $cabin), 0, 1);
    }

    /** Seat as {row:3 digits}{letter} — INF/no-seat rows emit blanks. */
    private function seat(PaxCheckin $checkin): string
    {
        $seat = $checkin->seat;
        if ($seat === null || $seat->seat_letter === null) {
            return '    ';
        }

        return str_pad((string) $seat->row_number, 3, '0', STR_PAD_LEFT).$seat->seat_letter;
    }
}
