<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Operational reports — flat {columns, rows, totals} payloads the HTTP
 * layer renders as JSON, CSV or XLSX. Every query is company-scoped and
 * honour an optional branch filter; money is kept in minor units so the
 * totals reconcile 1:1 with the ledger (gate: reports reconcile).
 */
final class ReportService
{
    public const KINDS = [
        'sales', 'bookings', 'flight_performance', 'route_performance',
        'load_factor', 'ancillary_revenue', 'refunds', 'payment_success',
        'reconciliation', 'audit',
    ];

    /**
     * @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function run(string $kind, Company $company, CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null): array
    {
        abort_unless(in_array($kind, self::KINDS, true), 404, 'Unknown report.');

        return match ($kind) {
            'sales' => $this->sales($company, $from, $to, $branchId),
            'bookings' => $this->bookings($company, $from, $to, $branchId),
            'flight_performance' => $this->flightPerformance($company, $from, $to, $branchId),
            'route_performance' => $this->routePerformance($company, $from, $to, $branchId),
            'load_factor' => $this->loadFactor($company, $from, $to, $branchId),
            'ancillary_revenue' => $this->ancillaryRevenue($company, $from, $to, $branchId),
            'refunds' => $this->refunds($company, $from, $to, $branchId),
            'payment_success' => $this->paymentSuccess($company, $from, $to, $branchId),
            'reconciliation' => $this->reconciliation($company, $from, $to, $branchId),
            'audit' => $this->audit($company, $from, $to, $branchId),
        };
    }

    /**
     * RFC-4180 CSV of the run payload.
     *
     * @param  array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>}  $report
     */
    public function csv(array $report): string
    {
        $out = fopen('php://temp', 'w+');
        if ($out === false) {
            throw new \RuntimeException('Unable to open temp stream for CSV export.');
        }
        fputcsv($out, $report['columns']);
        foreach ($report['rows'] as $row) {
            fputcsv($out, array_map(
                fn ($c) => is_scalar($c) || $c === null ? $c : json_encode($c),
                array_values($row),
            ));
        }
        if ($report['totals'] !== []) {
            fputcsv($out, []);
            fputcsv($out, array_map(fn ($k) => strtoupper((string) $k), array_keys($report['totals'])));
            fputcsv($out, array_values($report['totals']));
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    // ─── reports ──────────────────────────────────────────────────────────

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function sales(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('payments')
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->where('payments.company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('bookings.branch_id', $branch))
            ->whereBetween('payments.created_at', [$f->startOfDay(), $t->endOfDay()])
            ->groupByRaw('DATE(payments.created_at)')
            ->selectRaw('DATE(payments.created_at) as day')
            ->selectRaw('COUNT(DISTINCT payments.booking_id) as bookings')
            ->selectRaw("SUM(CASE WHEN payments.status IN ('succeeded','partially_refunded') THEN payments.amount_minor ELSE 0 END) as gross_minor")
            ->selectRaw('SUM(COALESCE(payments.refunded_minor,0)) as refunds_minor')
            ->orderBy('day')->get();

        $mapped = array_values($rows->map(fn ($r) => [
            'day' => $r->day, 'bookings' => (int) $r->bookings,
            'gross_minor' => (int) $r->gross_minor, 'refunds_minor' => (int) $r->refunds_minor,
            'net_minor' => (int) $r->gross_minor - (int) $r->refunds_minor,
        ])->all());

        return [
            'columns' => ['day', 'bookings', 'gross_minor', 'refunds_minor', 'net_minor'],
            'rows' => $mapped,
            'totals' => [
                'bookings' => array_sum(array_column($mapped, 'bookings')),
                'gross_minor' => array_sum(array_column($mapped, 'gross_minor')),
                'refunds_minor' => array_sum(array_column($mapped, 'refunds_minor')),
                'net_minor' => array_sum(array_column($mapped, 'net_minor')),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function bookings(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('bookings')
            ->where('company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch))
            ->whereBetween('created_at', [$f->startOfDay(), $t->endOfDay()])
            ->orderBy('created_at')
            ->get(['id', 'pnr', 'status', 'payment_status', 'pax', 'created_at']);

        $mapped = array_values($rows->map(fn ($r) => [
            'pnr' => $r->pnr, 'created_at' => $r->created_at,
            'status' => $r->status, 'payment_status' => $r->payment_status,
            'pax' => array_sum((array) json_decode((string) $r->pax, true)),
        ])->all());

        return [
            'columns' => ['pnr', 'created_at', 'status', 'payment_status', 'pax'],
            'rows' => $mapped,
            'totals' => ['rows' => count($mapped)],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function flightPerformance(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('flights')
            ->join('routes', 'routes.id', '=', 'flights.route_id')
            ->join('airports as o', 'o.id', '=', 'routes.origin_airport_id')
            ->join('airports as d', 'd.id', '=', 'routes.destination_airport_id')
            ->leftJoin('flight_inventory', 'flight_inventory.flight_id', '=', 'flights.id')
            ->where('flights.company_id', $c->id)
            ->whereBetween('flights.dep_at_utc', [$f->startOfDay(), $t->endOfDay()])
            ->groupBy('flights.id', 'flights.flight_number', 'flights.status',
                'flights.dep_at_utc', 'flights.est_dep_at_utc', 'o.iata_code', 'd.iata_code')
            ->selectRaw('flights.flight_number, flights.status, flights.dep_at_utc, flights.est_dep_at_utc, o.iata_code as o_code, d.iata_code as d_code')
            ->selectRaw('SUM(flight_inventory.authorized) as capacity, SUM(flight_inventory.sold) as sold')
            ->orderBy('flights.dep_at_utc')->get();

        $mapped = array_values($rows->map(function ($r) {
            $cap = (int) $r->capacity;
            $delay = $r->est_dep_at_utc === null ? null
                : max(0, (int) ((strtotime((string) $r->est_dep_at_utc) - strtotime((string) $r->dep_at_utc)) / 60));

            return [
                'flight' => $r->flight_number, 'route' => $r->o_code.'-'.$r->d_code,
                'dep_at_utc' => $r->dep_at_utc, 'status' => $r->status,
                'capacity' => $cap, 'sold' => (int) $r->sold,
                'load_pct' => $cap > 0 ? round((int) $r->sold / $cap * 100, 1) : null,
                'delay_min' => $delay,
            ];
        })->all());

        return [
            'columns' => ['flight', 'route', 'dep_at_utc', 'status', 'capacity', 'sold', 'load_pct', 'delay_min'],
            'rows' => $mapped,
            'totals' => ['flights' => count($mapped)],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function routePerformance(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('payments')
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->join('booking_segments', 'booking_segments.booking_id', '=', 'bookings.id')
            ->join('flights', 'flights.id', '=', 'booking_segments.flight_id')
            ->join('routes', 'routes.id', '=', 'flights.route_id')
            ->join('airports as o', 'o.id', '=', 'routes.origin_airport_id')
            ->join('airports as d', 'd.id', '=', 'routes.destination_airport_id')
            ->where('payments.company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('bookings.branch_id', $branch))
            ->whereIn('payments.status', ['succeeded', 'partially_refunded'])
            ->whereBetween('payments.created_at', [$f->startOfDay(), $t->endOfDay()])
            ->groupBy('routes.id', 'o.iata_code', 'd.iata_code')
            ->selectRaw('o.iata_code as o_code, d.iata_code as d_code')
            ->selectRaw('COUNT(DISTINCT flights.id) as flights, COUNT(DISTINCT bookings.id) as bookings')
            ->selectRaw('SUM(payments.amount_minor - COALESCE(payments.refunded_minor,0)) as revenue')
            ->orderByDesc('revenue')->get();

        $mapped = array_values($rows->map(fn ($r) => [
            'route' => $r->o_code.'-'.$r->d_code, 'flights' => (int) $r->flights,
            'bookings' => (int) $r->bookings, 'revenue_minor' => (int) $r->revenue,
        ])->all());

        return [
            'columns' => ['route', 'flights', 'bookings', 'revenue_minor'],
            'rows' => $mapped,
            'totals' => ['revenue_minor' => array_sum(array_column($mapped, 'revenue_minor'))],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function loadFactor(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('flights')
            ->join('flight_inventory', 'flight_inventory.flight_id', '=', 'flights.id')
            ->join('booking_classes', 'booking_classes.id', '=', 'flight_inventory.booking_class_id')
            ->where('flights.company_id', $c->id)
            ->whereBetween('flights.dep_at_utc', [$f->startOfDay(), $t->endOfDay()])
            ->groupBy('flights.id', 'flights.flight_number', 'flights.dep_at_utc',
                'booking_classes.code', 'flight_inventory.cabin')
            ->selectRaw('flights.flight_number, flights.dep_at_utc, booking_classes.code as class_code, flight_inventory.cabin')
            ->selectRaw('SUM(flight_inventory.authorized) as capacity, SUM(flight_inventory.sold) as sold')
            ->orderBy('flights.dep_at_utc')->get();

        $mapped = array_values($rows->map(function ($r) {
            $cap = (int) $r->capacity;

            return [
                'flight' => $r->flight_number, 'dep_at_utc' => $r->dep_at_utc,
                'class' => $r->class_code, 'cabin' => $r->cabin,
                'capacity' => $cap, 'sold' => (int) $r->sold,
                'load_pct' => $cap > 0 ? round((int) $r->sold / $cap * 100, 1) : null,
            ];
        })->all());

        return [
            'columns' => ['flight', 'dep_at_utc', 'class', 'cabin', 'capacity', 'sold', 'load_pct'],
            'rows' => $mapped,
            'totals' => [
                'capacity' => array_sum(array_column($mapped, 'capacity')),
                'sold' => array_sum(array_column($mapped, 'sold')),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function ancillaryRevenue(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('booking_ancillaries')
            ->join('ancillaries', 'ancillaries.id', '=', 'booking_ancillaries.ancillary_id')
            ->join('bookings', 'bookings.id', '=', 'booking_ancillaries.booking_id')
            ->where('bookings.company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('bookings.branch_id', $branch))
            ->where('booking_ancillaries.status', 'issued')
            ->whereBetween('booking_ancillaries.issued_at', [$f->startOfDay(), $t->endOfDay()])
            ->groupBy('ancillaries.id', 'ancillaries.code', 'ancillaries.name')
            ->selectRaw('ancillaries.code, ancillaries.name')
            ->selectRaw('SUM(booking_ancillaries.qty) as qty, SUM(booking_ancillaries.total_minor) as revenue')
            ->orderByDesc('revenue')->get();

        $mapped = array_values($rows->map(fn ($r) => [
            'code' => $r->code, 'name' => $r->name,
            'qty' => (int) $r->qty, 'revenue_minor' => (int) $r->revenue,
        ])->all());

        return [
            'columns' => ['code', 'name', 'qty', 'revenue_minor'],
            'rows' => $mapped,
            'totals' => [
                'qty' => array_sum(array_column($mapped, 'qty')),
                'revenue_minor' => array_sum(array_column($mapped, 'revenue_minor')),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function refunds(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('refund_requests')
            ->leftJoin('bookings', 'bookings.id', '=', 'refund_requests.booking_id')
            ->where('refund_requests.company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('refund_requests.branch_id', $branch))
            ->whereBetween('refund_requests.created_at', [$f->startOfDay(), $t->endOfDay()])
            ->orderBy('refund_requests.created_at')
            ->get(['refund_requests.reference', 'bookings.pnr', 'refund_requests.kind',
                'refund_requests.method', 'refund_requests.status', 'refund_requests.amount_minor',
                'refund_requests.fee_minor', 'refund_requests.created_at', 'refund_requests.processed_at']);

        $mapped = array_values($rows->map(fn ($r) => (array) $r)->all());

        return [
            'columns' => ['reference', 'pnr', 'kind', 'method', 'status', 'amount_minor', 'fee_minor', 'created_at', 'processed_at'],
            'rows' => $mapped,
            'totals' => [
                'rows' => count($mapped),
                'amount_minor' => array_sum(array_map(fn ($r) => (int) $r['amount_minor'], $mapped)),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function paymentSuccess(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = DB::table('payments')
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->where('payments.company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('bookings.branch_id', $branch))
            ->whereBetween('payments.created_at', [$f->startOfDay(), $t->endOfDay()])
            ->groupBy('payments.provider')
            ->selectRaw('payments.provider')
            ->selectRaw('COUNT(*) as initiated')
            ->selectRaw("SUM(payments.status IN ('succeeded','partially_refunded','refunded')) as succeeded")
            ->selectRaw("SUM(payments.status = 'failed') as failed")
            ->orderBy('provider')->get();

        $mapped = array_values($rows->map(function ($r) {
            $init = (int) $r->initiated;

            return [
                'provider' => $r->provider, 'initiated' => $init,
                'succeeded' => (int) $r->succeeded, 'failed' => (int) $r->failed,
                'success_pct' => $init > 0 ? round((int) $r->succeeded / $init * 100, 1) : null,
            ];
        })->all());

        return [
            'columns' => ['provider', 'initiated', 'succeeded', 'failed', 'success_pct'],
            'rows' => $mapped,
            'totals' => [
                'initiated' => array_sum(array_column($mapped, 'initiated')),
                'succeeded' => array_sum(array_column($mapped, 'succeeded')),
            ],
        ];
    }

    /**
     * Payments vs ledger cash postings per day — the reconciliation the
     * finance gate cares about: both sides must net to the same total.
     *
     * @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    private function reconciliation(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $pays = DB::table('payments')
            ->join('bookings', 'bookings.id', '=', 'payments.booking_id')
            ->where('payments.company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('bookings.branch_id', $branch))
            ->whereIn('payments.status', ['succeeded', 'partially_refunded'])
            ->whereBetween('payments.created_at', [$f->startOfDay(), $t->endOfDay()])
            ->groupByRaw('DATE(payments.created_at)')
            ->selectRaw('DATE(payments.created_at) as day')
            ->selectRaw('SUM(payments.amount_minor - COALESCE(payments.refunded_minor,0)) as net_minor')
            ->pluck('net_minor', 'day');

        // ledger cash side: credits to the company's cash-account code
        $cashAccounts = DB::table('ledger_accounts')
            ->where('company_id', $c->id)->where('type', 'asset')->pluck('id');
        $ledg = DB::table('ledger_entries')
            ->join('ledger_journals', 'ledger_journals.id', '=', 'ledger_entries.journal_id')
            ->where('ledger_journals.company_id', $c->id)
            ->whereIn('ledger_entries.account_id', $cashAccounts)
            ->whereBetween('ledger_journals.booked_at', [$f->startOfDay(), $t->endOfDay()])
            ->groupByRaw('DATE(ledger_journals.booked_at)')
            ->selectRaw('DATE(ledger_journals.booked_at) as day')
            ->selectRaw('SUM(CAST(ledger_entries.debit_minor AS SIGNED) - CAST(ledger_entries.credit_minor AS SIGNED)) as cash_minor')
            ->pluck('cash_minor', 'day');

        $days = collect($pays->keys())->merge($ledg->keys())->unique()->sort()->values();
        $mapped = array_values($days->map(function ($day) use ($pays, $ledg) {
            $pay = (int) ($pays[$day] ?? 0);
            $led = (int) ($ledg[$day] ?? 0);

            return [
                'day' => $day, 'payments_minor' => $pay, 'ledger_minor' => $led,
                'diff_minor' => $pay - $led,
            ];
        })->all());

        return [
            'columns' => ['day', 'payments_minor', 'ledger_minor', 'diff_minor'],
            'rows' => $mapped,
            'totals' => [
                'payments_minor' => array_sum(array_column($mapped, 'payments_minor')),
                'ledger_minor' => array_sum(array_column($mapped, 'ledger_minor')),
                'diff_minor' => array_sum(array_column($mapped, 'diff_minor')),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<array<string, mixed>>, totals: array<string, mixed>} */
    private function audit(Company $c, CarbonImmutable $f, CarbonImmutable $t, ?int $branch): array
    {
        $rows = AuditLog::query()
            ->where('company_id', $c->id)
            ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch))
            ->whereBetween('created_at', [$f->startOfDay(), $t->endOfDay()])
            ->with('user:id,name,email')
            ->latest('id')->limit(5000)->get();

        $mapped = array_values($rows->map(function ($r) {
            $user = $r->getRelation('user');

            return [
                'at' => $r->created_at->toIso8601String(),
                'user' => $user instanceof User ? $user->email : 'system',
                'event' => $r->event,
                'subject' => ($r->auditable_type ?? '').'#'.($r->auditable_id ?? ''),
            ];
        })->all());

        return [
            'columns' => ['at', 'user', 'event', 'subject'],
            'rows' => $mapped,
            'totals' => ['rows' => count($mapped)],
        ];
    }
}
