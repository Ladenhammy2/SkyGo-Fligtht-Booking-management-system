<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Company;
use App\Models\DashboardSnapshot;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes `dashboard_snapshots` rows — one per company per date.
 * The dashboard never scans fact tables: a scheduled job refreshes
 * yesterday + today so reads stay flat and fast.
 */
final class MetricsService
{
    /** Upsert the snapshot for one company on one date. */
    public function snapshot(Company $company, CarbonImmutable $date): DashboardSnapshot
    {
        $start = $date->startOfDay();
        $end = $date->endOfDay();
        $cid = $company->id;

        $departingFlightIds = Flight::query()->withoutGlobalScopes()
            ->where('company_id', $cid)
            ->whereBetween('dep_at_utc', [$start, $end])
            ->pluck('id');

        $delays = Flight::query()->withoutGlobalScopes()
            ->where('company_id', $cid)
            ->whereBetween('dep_at_utc', [$start, $end])
            ->whereNotNull('est_dep_at_utc')
            ->selectRaw(
                'SUM(GREATEST(TIMESTAMPDIFF(MINUTE, dep_at_utc, est_dep_at_utc), 0)) as total_min, '
                .'SUM(GREATEST(TIMESTAMPDIFF(MINUTE, dep_at_utc, est_dep_at_utc), 0) > 15) as over15'
            )->first();

        $bookingIds = Booking::query()->withoutGlobalScopes()
            ->where('company_id', $cid)
            ->whereBetween('created_at', [$start, $end])
            ->pluck('id');

        $netRevenue = Payment::query()->withoutGlobalScopes()
            ->where('company_id', $cid)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw(
                "SUM(CASE WHEN status IN ('succeeded','partially_refunded') THEN amount_minor ELSE 0 END)"
                ." - SUM(CASE WHEN status IN ('partially_refunded','refunded') THEN COALESCE(refunded_minor,0) ELSE 0 END) as net"
            )->value('net');

        $capacity = $departingFlightIds->isEmpty() ? 0
            : (int) FlightInventory::query()->withoutGlobalScopes()
                ->whereIn('flight_id', $departingFlightIds)->sum('authorized');
        $seatsSold = $departingFlightIds->isEmpty() ? 0
            : (int) FlightInventory::query()->withoutGlobalScopes()
                ->whereIn('flight_id', $departingFlightIds)->sum('sold');

        return DashboardSnapshot::query()->withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $cid, 'stat_date' => $date->toDateString()],
            [
                'bookings' => $bookingIds->count(),
                'revenue_minor' => (int) ($netRevenue ?? 0),
                'pax' => (int) BookingPassenger::query()->withoutGlobalScopes()
                    ->whereIn('booking_id', $bookingIds)->count(),
                'seats_sold' => $seatsSold,
                'capacity' => $capacity,
                'departures' => $departingFlightIds->count(),
                'delayed_deps' => (int) ($delays?->getAttribute('over15') ?? 0),
                'avg_delay_min' => $departingFlightIds->isEmpty()
                    ? 0
                    : (int) round(((int) ($delays?->getAttribute('total_min') ?? 0)) / max(1, $departingFlightIds->count())),
                'payments_pending' => (int) Payment::query()->withoutGlobalScopes()
                    ->where('company_id', $cid)
                    ->whereBetween('created_at', [$start, $end])
                    ->whereIn('status', [PaymentRecordStatus::Initiated->value, PaymentRecordStatus::Pending->value])
                    ->count(),
                'payments_failed' => (int) Payment::query()->withoutGlobalScopes()
                    ->where('company_id', $cid)
                    ->whereBetween('created_at', [$start, $end])
                    ->where('status', PaymentRecordStatus::Failed->value)->count(),
                'top_routes' => $this->topRoutes($cid, $date),
            ],
        );
    }

    /** Top 5 routes by revenue across the 30 days ending at $date. */
    /** @return list<array{route: string, bookings: int, revenue_minor: int}> */
    private function topRoutes(int $companyId, CarbonImmutable $date): array
    {
        $from = $date->subDays(30)->startOfDay();

        $rows = DB::table('payments')
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->join('booking_segments', 'booking_segments.booking_id', '=', 'bookings.id')
            ->join('flights', 'flights.id', '=', 'booking_segments.flight_id')
            ->join('routes', 'routes.id', '=', 'flights.route_id')
            ->join('airports as o', 'o.id', '=', 'routes.origin_airport_id')
            ->join('airports as d', 'd.id', '=', 'routes.destination_airport_id')
            ->where('payments.company_id', $companyId)
            ->whereIn('payments.status', ['succeeded', 'partially_refunded'])
            ->whereBetween('payments.created_at', [$from, $date->endOfDay()])
            ->groupBy('routes.id', 'o.iata_code', 'd.iata_code')
            ->selectRaw('o.iata_code as o_code, d.iata_code as d_code')
            ->selectRaw('COUNT(DISTINCT bookings.id) as bookings')
            ->selectRaw('SUM(payments.amount_minor - COALESCE(payments.refunded_minor,0)) as revenue')
            ->orderByDesc('revenue')->limit(5)->get();

        return array_values($rows->map(fn ($r) => [
            'route' => $r->o_code.'-'.$r->d_code,
            'bookings' => (int) $r->bookings,
            'revenue_minor' => (int) $r->revenue,
        ])->all());
    }
}
