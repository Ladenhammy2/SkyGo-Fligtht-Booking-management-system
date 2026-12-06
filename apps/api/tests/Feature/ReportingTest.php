<?php

use App\Domain\Reporting\Services\ReportService;
use App\Models\Branch;
use App\Models\DashboardSnapshot;
use App\Models\User;

beforeEach(function () {
    seedIdentity();
    $this->ctx = bkFixture();
    $this->company = $this->ctx['company'];
});

// ─── dashboard ──────────────────────────────────────────────────────────────

it('returns KPI payload shaped for the admin board', function () {
    $finance = staffUser('finance', $this->company);

    $res = $this->actingAs($finance)->getJson('/api/v1/admin/dashboard');

    $res->assertOk()
        ->assertJsonStructure([
            'data' => [
                'today' => ['bookings', 'revenue_minor', 'pax', 'departures',
                    'delayed_deps', 'avg_delay_min', 'payments_pending', 'payments_failed'],
                'trailing' => ['bookings_7d', 'revenue_7d_minor', 'bookings_30d',
                    'revenue_30d_minor', 'departures_7d', 'delayed_7d'],
                'load_factor' => ['capacity_today', 'sold_today', 'pct_today'],
                'next_24h_departures', 'top_routes', 'refreshed_at',
            ],
        ]);
});

it('serves the dashboard fast enough for the <500ms gate once warm', function () {
    $finance = staffUser('finance', $this->company);
    svcPaidBooking($this->ctx); // give the snapshot real rows to count

    // cold request warms today's snapshot into cache
    $this->actingAs($finance)->getJson('/api/v1/admin/dashboard')->assertOk();

    $start = microtime(true);
    $this->actingAs($finance)->getJson('/api/v1/admin/dashboard')->assertOk();
    $ms = (microtime(true) - $start) * 1000;

    expect($ms)->toBeLessThan(500.0);
});

it('metrics refresh writes a snapshot row that counts real bookings', function () {
    svcPaidBooking($this->ctx);
    svcPaidBooking($this->ctx);

    $this->artisan('metrics:refresh', ['--company' => $this->company->id, '--days' => 1])
        ->assertSuccessful();

    $snap = DashboardSnapshot::query()->withoutGlobalScopes()
        ->where('company_id', $this->company->id)
        ->where('stat_date', now('UTC')->toDateString())
        ->firstOrFail();

    expect($snap->bookings)->toBeGreaterThanOrEqual(2)
        ->and($snap->revenue_minor)->toBeGreaterThan(0)
        ->and($snap->pax)->toBeGreaterThanOrEqual(2);
});

it('scopes the dashboard to the selected company', function () {
    svcPaidBooking($this->ctx);
    $this->artisan('metrics:refresh', ['--company' => $this->company->id, '--days' => 1]);

    $foreign = staffUser('finance'); // own company — zero data
    $res = $this->actingAs($foreign)->getJson('/api/v1/admin/dashboard');

    $res->assertOk();
    expect($res->json('data.today.bookings'))->toBe(0)
        ->and($res->json('data.trailing.bookings_30d'))->toBe(0);
});

it('denies the dashboard without dashboard.view', function () {
    $plain = User::factory()->staff($this->company)->create();
    $this->actingAs($plain)->getJson('/api/v1/admin/dashboard')->assertForbidden();
});

// ─── reports ────────────────────────────────────────────────────────────────

it('lists the ten report kinds', function () {
    $manager = staffUser('manager', $this->company);
    $res = $this->actingAs($manager)->getJson('/api/v1/admin/reports');

    $res->assertOk();
    expect($res->json('data'))->toBe(ReportService::KINDS)->toHaveCount(10);
});

it('runs every report kind and returns columns/rows/totals', function () {
    svcPaidBooking($this->ctx);
    $finance = staffUser('finance', $this->company);

    foreach (ReportService::KINDS as $kind) {
        $res = $this->actingAs($finance)
            ->getJson("/api/v1/admin/reports/{$kind}?from=".now('UTC')->subDays(30)->toDateString());

        $res->assertOk("report {$kind} failed: ".$res->getContent());
        expect($res->json('data.columns'))->toBeArray()->not->toBeEmpty()
            ->and($res->json('data.rows'))->toBeArray()
            ->and($res->json('data.totals'))->toBeArray();
    }
});

it('reconciles payment nets to ledger cash postings', function () {
    svcPaidBooking($this->ctx); // settles via fake webhook → ledger cash debit
    $finance = staffUser('finance', $this->company);

    $res = $this->actingAs($finance)->getJson(
        '/api/v1/admin/reports/reconciliation?from='.now('UTC')->subDays(2)->toDateString());

    $res->assertOk();
    $rows = $res->json('data.rows');
    expect($rows)->not->toBeEmpty();
    foreach ($rows as $row) {
        expect($row['diff_minor'])->toBe(0,
            "ledger/payments mismatch on {$row['day']}");
    }
});

it('scopes reports to branch when branch_id is passed', function () {
    $booking = svcPaidBooking($this->ctx);
    $branch = Branch::factory()->create(['company_id' => $this->company->id]);
    $booking->branch_id = $branch->id;
    $booking->save();
    $finance = staffUser('finance', $this->company);

    $in = $this->actingAs($finance)->getJson(
        "/api/v1/admin/reports/bookings?branch_id={$branch->id}&from=".now('UTC')->subDays(2)->toDateString());
    $out = $this->actingAs($finance)->getJson(
        '/api/v1/admin/reports/bookings?branch_id='.($branch->id + 999).'&from='.now('UTC')->subDays(2)->toDateString());

    $in->assertOk();
    expect(collect($in->json('data.rows'))->pluck('pnr'))->toContain($booking->pnr);
    $out->assertOk();
    expect(collect($out->json('data.rows'))->pluck('pnr'))->not->toContain($booking->pnr);
});

it('lets reports.view read JSON but requires reports.export for downloads', function () {
    svcPaidBooking($this->ctx);
    $manager = staffUser('manager', $this->company); // reports.view, NO export
    $finance = staffUser('finance', $this->company); // view + export

    $this->actingAs($manager)->getJson('/api/v1/admin/reports/sales')
        ->assertOk();
    $this->actingAs($manager)->get('/api/v1/admin/reports/sales?format=csv')
        ->assertForbidden();

    $csv = $this->actingAs($finance)->get('/api/v1/admin/reports/sales?format=csv');
    $csv->assertOk();
    expect($csv->headers->get('content-type'))->toContain('text/csv')
        ->and($csv->getContent())->toContain('day,bookings');

    $xlsx = $this->actingAs($finance)->get('/api/v1/admin/reports/sales?format=xlsx');
    $xlsx->assertOk();
    expect($xlsx->headers->get('content-type'))
        ->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and(substr((string) $xlsx->getContent(), 0, 2))->toBe('PK');
});

it('denies reports to roles without reports.view', function () {
    $agent = staffUser('agent', $this->company); // dashboard.view only
    $this->actingAs($agent)->getJson('/api/v1/admin/reports/sales')->assertForbidden();
});

it('never leaks another company’s report data', function () {
    $booking = svcPaidBooking($this->ctx);
    $foreign = staffUser('finance'); // own company

    $res = $this->actingAs($foreign)->getJson(
        '/api/v1/admin/reports/bookings?from='.now('UTC')->subDays(2)->toDateString());

    $res->assertOk();
    expect(collect($res->json('data.rows'))->pluck('pnr'))->not->toContain($booking->pnr);
});

// ─── settings ───────────────────────────────────────────────────────────────

it('reads and writes scoped settings', function () {
    $admin = staffUser('company-admin', $this->company);

    $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
        'key' => 'locale.default', 'value' => 'ar',
    ])->assertOk();

    $res = $this->actingAs($admin)->getJson('/api/v1/admin/settings');
    $res->assertOk();
    $row = collect($res->json('data'))->firstWhere('key', 'locale.default');
    expect($row)->not->toBeNull()
        ->and($row['company_id'])->toBe($this->company->id);
});

it('keeps per-company settings isolated', function () {
    $admin = staffUser('company-admin', $this->company);
    $foreign = staffUser('company-admin'); // own company

    $this->actingAs($admin)->putJson('/api/v1/admin/settings', [
        'key' => 'theme.accent', 'value' => 'gold',
    ])->assertOk();

    $res = $this->actingAs($foreign)->getJson('/api/v1/admin/settings');
    expect(collect($res->json('data'))->pluck('key'))
        ->not->toContain('theme.accent');
});

it('denies settings writes without settings.manage', function () {
    $agent = staffUser('agent', $this->company);
    $this->actingAs($agent)->putJson('/api/v1/admin/settings', [
        'key' => 'x', 'value' => 'y',
    ])->assertForbidden();
});
