<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Models\Company;
use App\Models\DashboardSnapshot;
use App\Models\Flight;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Dashboard KPI read model. Reads `dashboard_snapshots` — fact tables are
 * only touched by the refresh job, so this endpoint stays far under the
 * 500 ms gate. Today's row is refreshed on read (5 min cache) so the board
 * is never more than a few minutes stale between scheduled refreshes.
 */
final class DashboardService
{
    public function __construct(private readonly MetricsService $metrics) {}

    /** @return array<string, mixed> */
    public function kpis(Company $company): array
    {
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $cid = $company->id;

        $snap = Cache::remember("dashboard.today.{$cid}", 300,
            fn () => $this->metrics->snapshot($company, $today)->toArray());

        $range = fn (int $days): array => DashboardSnapshot::query()
            ->where('company_id', $cid)
            ->whereBetween('stat_date', [$today->subDays($days - 1)->toDateString(), $today->toDateString()])
            ->selectRaw('SUM(bookings) as bookings, SUM(revenue_minor) as revenue,'
                .' SUM(pax) as pax, SUM(departures) as departures, SUM(delayed_deps) as delayed_deps')
            ->first()?->toArray() ?? [];

        $r7 = $range(7);
        $r30 = $range(30);

        $next24 = Flight::query()
            ->where('company_id', $cid)
            ->whereBetween('dep_at_utc', [CarbonImmutable::now('UTC'), CarbonImmutable::now('UTC')->addDay()])
            ->whereNotIn('status', ['cancelled'])
            ->count();

        return [
            'today' => [
                'bookings' => (int) ($snap['bookings'] ?? 0),
                'revenue_minor' => (int) ($snap['revenue_minor'] ?? 0),
                'pax' => (int) ($snap['pax'] ?? 0),
                'departures' => (int) ($snap['departures'] ?? 0),
                'delayed_deps' => (int) ($snap['delayed_deps'] ?? 0),
                'avg_delay_min' => (int) ($snap['avg_delay_min'] ?? 0),
                'payments_pending' => (int) ($snap['payments_pending'] ?? 0),
                'payments_failed' => (int) ($snap['payments_failed'] ?? 0),
            ],
            'trailing' => [
                'bookings_7d' => (int) ($r7['bookings'] ?? 0),
                'revenue_7d_minor' => (int) ($r7['revenue'] ?? 0),
                'bookings_30d' => (int) ($r30['bookings'] ?? 0),
                'revenue_30d_minor' => (int) ($r30['revenue'] ?? 0),
                'departures_7d' => (int) ($r7['departures'] ?? 0),
                'delayed_7d' => (int) ($r7['delayed_deps'] ?? 0),
            ],
            'load_factor' => [
                'capacity_today' => (int) ($snap['capacity'] ?? 0),
                'sold_today' => (int) ($snap['seats_sold'] ?? 0),
                'pct_today' => (int) ($snap['capacity'] ?? 0) > 0
                    ? round((int) ($snap['seats_sold'] ?? 0) / (int) ($snap['capacity'] ?? 1) * 100, 1)
                    : null,
            ],
            'next_24h_departures' => $next24,
            'top_routes' => $snap['top_routes'] ?? [],
            'refreshed_at' => isset($snap['updated_at']) ? (string) $snap['updated_at'] : null,
        ];
    }
}
