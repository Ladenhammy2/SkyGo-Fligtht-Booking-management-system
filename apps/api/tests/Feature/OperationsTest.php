<?php

declare(strict_types=1);

use App\Broadcasting\OpsChannel;
use App\Domain\Network\Enums\FlightStatus;
use App\Domain\Operations\Enums\DisruptionBookingStatus;
use App\Domain\Operations\Enums\DisruptionKind;
use App\Domain\Operations\Services\AlertService;
use App\Domain\Operations\Services\DisruptionService;
use App\Domain\Operations\Services\OperationsService;
use App\Models\Alert;
use App\Models\Booking;
use App\Models\Disruption;
use App\Models\DisruptionBooking;
use App\Models\Flight;
use App\Models\NotificationLog;
use App\Models\Route;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    seedIdentity();
    test()->seed(NotificationTemplateSeeder::class);
    config()->set('queue.default', 'sync');
});

function opsDisruption(Flight $flight): Disruption
{
    return Disruption::query()->withoutGlobalScopes()
        ->where('flight_id', $flight->id)->firstOrFail();
}

function opsRows(Disruption $d): Collection
{
    return DisruptionBooking::query()->where('disruption_id', $d->id)->get();
}

// ---------------------------------------------------------------------------
// trigger — status transitions open/escalate cases
// ---------------------------------------------------------------------------

test('cancel opens a disruption and sweeps every confirmed booking in', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b1 = svcPaidBooking($ctx);
    $b2 = svcPaidBooking($ctx);
    // a draft (unconfirmed) booking must NOT be swept
    bkDraft($ctx);

    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, 'weather', null, null,
    );

    expect($d->kind->value)->toBe('cancel')->and($d->status)->toBe('open');
    $rows = opsRows($d)->keyBy('booking_id');
    expect($rows)->toHaveCount(2)
        ->and($rows->keys()->all())->toEqualCanonicalizing([$b1->id, $b2->id])
        ->and($rows->every(fn ($r): bool => $r->status === DisruptionBookingStatus::Notified))
        ->toBeTrue();
    expect(NotificationLog::query()->where('template_key', 'disruption_cancel')->count())
        ->toBe(2);
    // flight status + history row
    expect($ctx['flight']->refresh()->status)->toBe(FlightStatus::Cancelled)
        ->and(DB::table('flight_status_events')->where('flight_id', $ctx['flight']->id)
            ->where('to_status', 'cancelled')->exists())->toBeTrue();
    // the outbox rows carry the flight + route variables
    $log = NotificationLog::query()->where('template_key', 'disruption_cancel')->firstOrFail();
    expect($log->payload['flight'])->toBe($ctx['flight']->flight_number);
});

test('delay under threshold stays quiet; at threshold opens a delay case', function (): void {
    $ctx = bkFixture();
    svcPaidBooking($ctx);
    config()->set('operations.delay_threshold_minutes', 120);
    $svc = app(OperationsService::class);

    [, $d] = $svc->setStatus($ctx['flight']->refresh(), FlightStatus::Delayed, 'slow', 60, null);
    expect($d)->toBeNull()
        ->and(Disruption::query()->where('flight_id', $ctx['flight']->id)->exists())->toBeFalse();

    // status back to scheduled for the second leg of the test
    DB::table('flights')->where('id', $ctx['flight']->id)->update(['status' => 'scheduled']);

    [, $d] = $svc->setStatus($ctx['flight']->refresh(), FlightStatus::Delayed, 'slow', 120, null);
    expect($d->kind->value)->toBe('delay')
        ->and($d->delay_minutes)->toBe(120)
        ->and(opsRows($d)->count())->toBe(1);
    // est fields stamped by the delay
    $f = $ctx['flight']->refresh();
    expect($f->est_dep_at_utc)->not->toBeNull()
        ->and(abs($f->est_dep_at_utc->diffInMinutes($f->dep_at_utc)))->toBe(120.0);
});

test('delay escalation to cancel rewrites the same case; re-trigger never re-notifies', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);
    config()->set('operations.delay_threshold_minutes', 60);
    $svc = app(OperationsService::class);

    [, $d] = $svc->setStatus($ctx['flight']->refresh(), FlightStatus::Delayed, 'fog', 90, null);
    expect(NotificationLog::query()->where('template_key', 'disruption_delay')->count())->toBe(1);

    // reopening the same case adds nothing new to the outbox
    app(DisruptionService::class)->open($ctx['flight']->refresh(), DisruptionKind::Delay, 'fog', 90, null);
    expect(NotificationLog::query()->where('template_key', 'disruption_delay')->count())->toBe(1)
        ->and(opsRows($d->refresh())->count())->toBe(1);

    // escalate to cancel — same row, kind flips, the still-unresolved
    // row is NOT re-notified (it already moved to `notified`)
    DB::table('flights')->where('id', $ctx['flight']->id)->update(['status' => 'delayed']);
    [, $d2] = $svc->setStatus($ctx['flight']->refresh(), FlightStatus::Cancelled, 'fog → cancel', null, null);
    expect($d2->id)->toBe($d->id)->and($d2->kind->value)->toBe('cancel');
    expect(opsRows($d2)->where('booking_id', $b->id)->first()->status)
        ->toBe(DisruptionBookingStatus::Notified);
});

test('concurrent status flips — the second transition loses its claim', function (): void {
    $ctx = bkFixture();
    svcPaidBooking($ctx);
    $svc = app(OperationsService::class);

    $svc->setStatus($ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    // second caller holding a stale copy still reads `scheduled`
    $stale = Flight::query()->withoutGlobalScopes()->find($ctx['flight']->id);
    $stale->status = FlightStatus::Scheduled; // simulate a stale read
    $svc->setStatus($stale, FlightStatus::Delayed, 'late', 30, null);
})->throws(ValidationException::class);

// ---------------------------------------------------------------------------
// rebook — free involuntary move, inventory-atomic
// ---------------------------------------------------------------------------

test('rebook moves the segment and inventory atomically, keeps the fare', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $alt = svcAltFlight($ctx);
    $b = svcPaidBooking($ctx);
    $svc = app(OperationsService::class);
    [, $d] = $svc->setStatus($ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $row = opsRows($d)->firstWhere('booking_id', $b->id);
    $soldBefore = svcSold($ctx, $ctx['flight']->id);

    $fresh = app(DisruptionService::class)->rebook($row, $alt->id);

    expect($fresh->segments->first()->flight_id)->toBe($alt->id)
        ->and($fresh->status->value)->toBe('confirmed')
        ->and(svcSold($ctx, $alt->id))->toBe(1)
        ->and(svcSold($ctx, $ctx['flight']->id))->toBe($soldBefore - 1);
    expect($row->refresh()->status)->toBe(DisruptionBookingStatus::Rebooked)
        ->and($row->resolution['flight_id'])->toBe($alt->id);
    expect(NotificationLog::query()->where('template_key', 'disruption_rebooked')->count())->toBe(1);
    // case resolves once every row is resolved
    expect($d->refresh()->status)->toBe('resolved');
});

test('options lists only fitting same-route published flights; rebook validates them', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $alt = svcAltFlight($ctx);
    $otherRoute = Route::factory()->create([
        'company_id' => $ctx['company']->id,
        'origin_airport_id' => $ctx['route']->destination_airport_id,
        'destination_airport_id' => $ctx['route']->origin_airport_id,
    ]);
    $foreign = Flight::factory()->published()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $otherRoute->id,
        'flight_date' => '2027-06-16', 'status' => 'scheduled',
    ]);
    $b = svcPaidBooking($ctx);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $row = opsRows($d)->firstWhere('booking_id', $b->id);
    $svc = app(DisruptionService::class);

    $opts = collect($svc->options($row))->pluck('flight_id');
    expect($opts)->toContain($alt->id)->not->toContain($foreign->id)
        ->not->toContain($ctx['flight']->id);

    $svc->rebook($row, $foreign->id);
})->throws(HttpException::class);

test('double resolve — second attempt on a claimed row is rejected', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $alt = svcAltFlight($ctx);
    $b = svcPaidBooking($ctx);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $row = opsRows($d)->firstWhere('booking_id', $b->id);
    $svc = app(DisruptionService::class);

    $svc->rebook($row, $alt->id);
    $svc->refund($row->refresh(), 'provider');
})->throws(HttpException::class);

test('racing rebooks — exactly one wins, inventory stays balanced', function (): void {
    $r = bkWorker(['dbsetup']);
    expect($r['code'])->toBe(0, 'dbsetup: '.$r['err']);
    $fx = json_decode($r['out'], true);

    $rs = bkParallelWorkers(2, ['dbrebook', (string) $fx['row_id'], (string) $fx['alt_flight_id']]);
    sort($rs['codes']);
    expect($rs['codes'])->toBe([0, 1]);

    $st = bkWorker(['dbstatus', (string) $fx['row_id']]);
    expect(json_decode($st['out'], true)['status'])->toBe('rebooked');
});

// ---------------------------------------------------------------------------
// refund — involuntary, bypasses fare-rule eligibility
// ---------------------------------------------------------------------------

test('involuntary refund pays the full balance even on a non-refundable fare', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => false]);
    $b = svcPaidBooking($ctx);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $row = opsRows($d)->firstWhere('booking_id', $b->id);
    $soldBefore = svcSold($ctx, $ctx['flight']->id);

    [$fresh, $refund] = app(DisruptionService::class)->refund($row, 'provider');

    expect($fresh->status->value)->toBe('cancelled')
        ->and($refund)->not->toBeNull()
        ->and($refund->amount_minor)->toBe($b->total_minor)   // full paid balance
        ->and($refund->method)->toBe('provider')
        ->and(svcSold($ctx, $ctx['flight']->id))->toBe($soldBefore - 1) // seats released
        ->and($row->refresh()->status)->toBe(DisruptionBookingStatus::Refunded);
    expect(NotificationLog::query()->where('template_key', 'disruption_refunded')->count())->toBe(1);
    // tickets voided + ancillaries settled
    expect(DB::table('tickets')->where('booking_id', $b->id)->where('status', 'issued')->exists())
        ->toBeFalse();
});

test('voucher resolution issues credit instead of a provider refund', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $row = opsRows($d)->firstWhere('booking_id', $b->id);

    [, $refund] = app(DisruptionService::class)->refund($row, 'voucher');

    expect($refund->method)->toBe('voucher')
        ->and(DB::table('vouchers')->where('booking_id', $b->id)->exists())->toBeTrue();
});

// ---------------------------------------------------------------------------
// staff queue + admin endpoints
// ---------------------------------------------------------------------------

test('nonResponders surfaces only unresolved rows on open cases', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b1 = svcPaidBooking($ctx);
    $b2 = svcPaidBooking($ctx);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);

    // resolve one row out
    app(DisruptionService::class)->refund(opsRows($d)->firstWhere('booking_id', $b1->id), 'provider');

    $queue = app(DisruptionService::class)->nonResponders($ctx['company']->id);
    expect($queue->pluck('booking_id')->all())->toBe([$b2->id]);
});

test('ops board lists the flight with readiness + open-case marker', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    svcPaidBooking($ctx);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    // pull the departure into the board's window
    DB::table('flights')->where('id', $ctx['flight']->id)
        ->update(['dep_at_utc' => now('UTC')->addDays(3)]);

    $staff = staffUser('manager', $ctx['company']); // opsboard.view
    actingAs($staff, 'sanctum');
    $r = getJson('/api/v1/admin/ops/board?window=7d')->assertOk();
    $row = collect($r->json('data'))->firstWhere('id', $ctx['flight']->id);
    expect($row)->not->toBeNull()
        ->and($row['status'])->toBe('cancelled')
        ->and($row['disruption']['id'])->toBe($d->id)
        ->and($row['disruption']['unresolved'])->toBe(1)
        ->and($row['readiness'])->toHaveKeys(['aircraft', 'checkin_open', 'boarding', 'ticketed']);
});

test('ops endpoints enforce permissions', function (): void {
    $ctx = bkFixture();
    $plain = User::factory()->staff($ctx['company'])->create(); // no role → no permissions
    actingAs($plain, 'sanctum');
    getJson('/api/v1/admin/ops/board')->assertForbidden();
    getJson('/api/v1/admin/disruptions')->assertForbidden();
    getJson('/api/v1/admin/alerts')->assertForbidden();

    // agent has flights.view but NOT opsboard.view — still locked out
    $agent = staffUser('agent', $ctx['company']);
    actingAs($agent, 'sanctum');
    getJson('/api/v1/admin/ops/board')->assertForbidden();

    $manager = staffUser('manager', $ctx['company']); // opsboard.view + flights.manage
    actingAs($manager, 'sanctum');
    getJson('/api/v1/admin/ops/board')->assertOk();
});

test('ops-status via HTTP triggers the disruption workflow', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    svcPaidBooking($ctx);
    $manager = staffUser('manager', $ctx['company']); // flights.manage
    actingAs($manager, 'sanctum');

    $r = postJson("/api/v1/admin/flights/{$ctx['flight']->id}/ops-status", [
        'status' => 'cancelled', 'reason' => 'ATC',
    ]);
    $r->assertOk()->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('meta.disruption.kind', 'cancel');
    expect(opsDisruption($ctx['flight'])->status)->toBe('open');
});

test('disruption console endpoints — list, detail, notify, row resolve', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $alt = svcAltFlight($ctx);
    $b = svcPaidBooking($ctx);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $row = opsRows($d)->firstWhere('booking_id', $b->id);
    $manager = staffUser('manager', $ctx['company']); // opsboard.view + disruptions.manage
    actingAs($manager, 'sanctum');

    getJson('/api/v1/admin/disruptions')->assertOk()
        ->assertJsonPath('data.0.unresolved', 1);
    getJson("/api/v1/admin/disruptions/{$d->id}")->assertOk()
        ->assertJsonPath('data.bookings.0.pnr', $b->pnr);
    getJson("/api/v1/admin/disruptions/{$d->id}/bookings/{$row->id}/options")
        ->assertOk()->assertJsonPath('data.0.flight_id', $alt->id);
    postJson("/api/v1/admin/disruptions/{$d->id}/bookings/{$row->id}/rebook", [
        'flight_id' => $alt->id,
    ])->assertOk()->assertJsonPath('data.status', 'rebooked');
    expect($d->refresh()->status)->toBe('resolved');
});

// ---------------------------------------------------------------------------
// alerts — deduped fingerprints, ack, permission-gated
// ---------------------------------------------------------------------------

test('alerts dedupe by fingerprint and ack is idempotent', function (): void {
    $ctx = bkFixture();
    $svc = app(AlertService::class);

    $a = $svc->raise($ctx['company']->id, 'payment_failure_spike', 'critical', 'fp:1', ['failed' => 9]);
    expect($a)->not->toBeNull();
    expect($svc->raise($ctx['company']->id, 'payment_failure_spike', 'critical', 'fp:1', []))->toBeNull();
    expect(Alert::query()->where('fingerprint', 'fp:1')->count())->toBe(1);

    $manager = staffUser('manager', $ctx['company']); // disruptions.manage → ack
    actingAs($manager, 'sanctum');
    postJson("/api/v1/admin/alerts/{$a->id}/ack")->assertOk()->assertJsonPath('data.status', 'acked');
    postJson("/api/v1/admin/alerts/{$a->id}/ack")->assertOk()->assertJsonPath('data.status', 'acked');
    expect($a->refresh()->acked_by)->toBe($manager->id);
});

test('ops:check-alerts flags a published flight with no aircraft — once', function (): void {
    $ctx = bkFixture();
    // fixture flights carry no aircraft_id and depart 2027-06-15 — outside
    // the 7-day window; pull the date into the window
    DB::table('flights')->where('id', $ctx['flight']->id)
        ->update(['dep_at_utc' => now('UTC')->addDays(3), 'arr_at_utc' => now('UTC')->addDays(3)->addHours(4)]);

    artisan('ops:check-alerts')->assertSuccessful();
    expect(Alert::query()->where('kind', 'no_aircraft')
        ->where('fingerprint', 'noair:'.$ctx['flight']->id)->exists())->toBeTrue();

    artisan('ops:check-alerts')->assertSuccessful();
    // company-scoped — worker fixtures committed outside the tx also flag
    expect(Alert::query()->where('kind', 'no_aircraft')
        ->where('company_id', $ctx['company']->id)->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// channel authorization + manage self-service
// ---------------------------------------------------------------------------

test('ops channel authorizes staff of the company and rejects outsiders', function (): void {
    $ctx = bkFixture();
    $staff = staffUser('agent', $ctx['company']);
    $foreign = staffUser('agent'); // different company
    $payload = ['socket_id' => '1234.5678', 'channel_name' => 'private-ops.'.$ctx['company']->id];
    // the `log` driver's auth() is a no-op — drive the real HMAC path
    // (signing is local, no network) so channel callbacks actually run
    config()->set('broadcasting.connections.pusher', [
        'driver' => 'pusher', 'key' => 'k', 'secret' => 's', 'app_id' => '1',
        'options' => ['cluster' => 'mt1', 'host' => 'localhost'],
    ]);
    config()->set('broadcasting.default', 'pusher');
    // channel callbacks bound to the `log` broadcaster at boot —
    // re-register onto the pusher driver this request resolves
    Broadcast::channel('ops.{companyId}', OpsChannel::class);
    // no tenant context on the request — the singleton must not leak
    // a stale selection from earlier fixture setup
    app(CompanyContext::class)->setCompanyId(null);

    // real PATs — the admin SPA's production path is bearer-token auth;
    // forgetGuards between calls or the RequestGuard's cached user wins
    $chan = function (User $u) use ($payload) {
        app('auth')->forgetGuards();

        return postJson('/api/v1/broadcasting/auth', $payload, [
            'Authorization' => 'Bearer '.$u->createToken('test')->plainTextToken,
        ]);
    };
    $chan($staff)->assertOk()->assertJsonStructure(['auth']);
    $chan($foreign)->assertForbidden();
    $chan(superAdmin())->assertOk();
});

test('manage disruption — offer, OTP-gated rebook', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $alt = svcAltFlight($ctx);
    $b = svcPaidBooking($ctx);
    $b->passengers()->update(['last_name' => 'Ten']);
    [, $d] = app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $lt = svcLookupToken($b->refresh());

    $r = getJson("/api/v1/manage/{$b->pnr}/disruption?token={$lt}");
    $r->assertOk()
        ->assertJsonPath('data.kind', 'cancel')
        ->assertJsonPath('data.resolvable', true);
    expect(collect($r->json('data.options'))->pluck('flight_id'))->toContain($alt->id);

    // sensitive action without manage_token → 403
    postJson("/api/v1/manage/{$b->pnr}/disruption/rebook?token={$lt}", [
        'flight_id' => $alt->id,
    ])->assertForbidden();

    $mt = otpManageToken($b->refresh());
    postJson("/api/v1/manage/{$b->pnr}/disruption/rebook?token={$lt}", [
        'flight_id' => $alt->id, 'manage_token' => $mt,
    ])->assertOk()->assertJsonPath('data.status', 'confirmed');
    expect($b->refresh()->segments->first()->flight_id)->toBe($alt->id);
});

test('manage disruption refund pays out via OTP step-up', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);
    $b->passengers()->update(['last_name' => 'Ten']);
    app(OperationsService::class)->setStatus(
        $ctx['flight']->refresh(), FlightStatus::Cancelled, null, null, null);
    $lt = svcLookupToken($b->refresh());
    $mt = otpManageToken($b->refresh());

    $r = postJson("/api/v1/manage/{$b->pnr}/disruption/refund?token={$lt}", [
        'method' => 'provider', 'manage_token' => $mt,
    ]);
    $r->assertOk()->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('refund.amount_minor', $b->total_minor)
        ->assertJsonStructure(['refund' => ['reference', 'status']]);
});

test('manage disruption on an undisrupted booking returns null', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $b->passengers()->update(['last_name' => 'Ten']);
    $lt = svcLookupToken($b->refresh());
    getJson("/api/v1/manage/{$b->pnr}/disruption?token={$lt}")
        ->assertOk()->assertJsonPath('data', null);
});
