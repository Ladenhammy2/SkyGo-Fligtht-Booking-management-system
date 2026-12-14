<?php

declare(strict_types=1);

/**
 * Phase 13 — check-in & boarding gates.
 *
 * Covers: window, duplicate check-in, invalid ticket, seat conflicts
 * (service + real-process race), infant link, docs-incomplete, offload /
 * no-show, override audit, complete+reconciliation, BCBP payload, gate
 * scan result matrix incl. offline replay idempotency, manifest, perms.
 */

use App\Domain\Booking\Services\BookingService;
use App\Domain\Checkin\Services\BcbpBuilder;
use App\Domain\Checkin\Services\CheckinService;
use App\Domain\Checkin\Services\GateScanService;
use App\Domain\Checkin\Services\ManifestService;
use App\Models\Airline;
use App\Models\BoardingPass;
use App\Models\BoardingScan;
use App\Models\Booking;
use App\Models\FlightCheckin;
use App\Models\FlightSeat;
use App\Models\PaxCheckin;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    seedIdentity();
});

function ckPaid(array $ctx, array $pax = ['ADT' => 1]): Booking
{
    $svc = app(BookingService::class);
    $b = bkDraft($ctx, $pax);
    $rows = [];
    foreach (['ADT', 'CHD', 'INF'] as $t) {
        for ($i = 0; $i < ($pax[$t] ?? 0); $i++) {
            $rows[] = ['type' => $t, 'first_name' => 'Ck', 'last_name' => $t.$i];
        }
    }
    $b = $svc->updateTravellers($b, $rows, 't@t.dev', null);
    $b = $svc->createHolds($b, 30);
    $b = $svc->choosePayment($b->refresh(), 'card_fake');
    $payment = initiate($b->refresh());
    fakeWebhook($payment);

    return $b->refresh();
}

/** move the fixture departure inside the 24h check-in window */
function ckOpenWindow(array $ctx): void
{
    $ctx['flight']->update([
        'dep_at_utc' => CarbonImmutable::now('UTC')->addHours(12),
        'arr_at_utc' => CarbonImmutable::now('UTC')->addHours(14),
    ]);
}

it('rejects check-in outside the window', function (): void {
    $ctx = bkFixture(); // dep 2027-06-15 — far outside 24h
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();

    app(CheckinService::class)->checkIn($seg, $pax, null, null, 0, true);
})->throws(HttpException::class, 'Check-in opens');

it('checks a passenger in — seat claimed, pass issued, session opened', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();
    $pax->update(['document_no' => 'P12345']);

    $seat = FlightSeat::query()->where('flight_id', $ctx['flight']->id)->where('seat_letter', 'B')->firstOrFail();
    $pc = app(CheckinService::class)->checkIn($seg, $pax, $seat->id);

    expect($pc->status->value)->toBe('checked_in')
        ->and($pc->flight_seat_id)->toBe($seat->id)
        ->and($pc->pass)->not->toBeNull()
        ->and($pc->pass->pass_no)->toStartWith('BP')
        ->and(FlightCheckin::query()->where('flight_id', $ctx['flight']->id)->first()->status->value)->toBe('open');

    expect(FlightSeat::query()->find($seat->id)->status->value)->toBe('occupied');
});

it('rejects a duplicate check-in', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();

    $svc = app(CheckinService::class);
    $svc->checkIn($seg, $pax, null, null, 0, true);
    $svc->checkIn($seg, $pax);
})->throws(HttpException::class, 'already checked in');

it('rejects check-in without a valid ticket coupon', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    // held but never paid → confirmed? createHolds leaves it held (not confirmed)
    $b = bkHeld($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();

    app(CheckinService::class)->checkIn($seg, $pax);
})->throws(HttpException::class, 'Ticket not valid');

it('rejects a seat conflict between two passengers', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx, ['ADT' => 2]);
    $seg = $b->segments->first();
    [$a, $b2] = [$b->passengers[0], $b->passengers[1]];
    $seat = FlightSeat::query()->where('flight_id', $ctx['flight']->id)->where('seat_letter', 'A')->firstOrFail();

    $svc = app(CheckinService::class);
    $svc->checkIn($seg, $a, $seat->id, null, 0, true);
    $svc->checkIn($seg, $b2, $seat->id, null, 0, true);
})->throws(HttpException::class, 'no longer available');

it('lets only one worker claim a seat — real-process race', function (): void {
    // fixture built inside a worker so both procs see committed rows
    $setup = bkWorker(['cksetup']);
    expect($setup['code'], $setup['err'])->toBe(0);
    $fx = json_decode($setup['out'], true);

    // two real OS processes claim the same seat — exactly one must win
    $w = base_path('tests/Support/inv_worker.php');
    $p1 = proc_open([PHP_BINARY, $w, 'ckcheckin', (string) $fx['segment_id'], (string) $fx['pax'][0], (string) $fx['seats'][0]],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pp1, base_path());
    $p2 = proc_open([PHP_BINARY, $w, 'ckcheckin', (string) $fx['segment_id'], (string) $fx['pax'][1], (string) $fx['seats'][0]],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pp2, base_path());
    fclose($pp1[0]);
    fclose($pp2[0]);
    $o1 = stream_get_contents($pp1[1]);
    $o2 = stream_get_contents($pp2[1]);
    fclose($pp1[1]);
    fclose($pp2[1]);
    $e1 = stream_get_contents($pp1[2]);
    $e2 = stream_get_contents($pp2[2]);
    fclose($pp1[2]);
    fclose($pp2[2]);
    $c1 = proc_close($p1);
    $c2 = proc_close($p2);

    expect([$c1, $c2], "out: {$o1} / {$o2} err: {$e1} / {$e2}")->toContain(0)->toContain(1);

    // committed state read via a worker — the test tx can't see it
    $winner = json_decode($c1 === 0 ? $o1 : $o2, true);
    $st = bkWorker(['ckstatus', (string) $winner['checkin']]);
    $row = json_decode($st['out'], true);
    expect($row['status'])->toBe('checked_in')
        ->and($row['seat'])->toBe($fx['seats'][0]);
});

it('auto-assigns the booking-held seat first', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = bkHeld($ctx);
    // pick seats at booking → held on this segment's hold
    $seg = $b->segments->first();
    $holdSeatIds = FlightSeat::query()->where('flight_id', $ctx['flight']->id)
        ->limit(1)->pluck('id')->all();
    app(BookingService::class)->selectSeats($b->refresh(), $seg->leg, $holdSeatIds);
    $b = app(BookingService::class)->choosePayment($b->refresh(), 'card_fake');
    $payment = initiate($b->refresh());
    fakeWebhook($payment);
    $b = $b->refresh();

    $pc = app(CheckinService::class)->checkIn($b->segments->first(), $b->passengers->first(), null, null, 0, true);

    expect($pc->flight_seat_id)->toBe($holdSeatIds[0]); // own held seat consumed, not a random free one
});

it('links an infant to the adult — no seat of its own', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx, ['ADT' => 1, 'INF' => 1]);
    $seg = $b->segments->first();
    $adt = $b->passengers->firstWhere('type', 'ADT');
    $inf = $b->passengers->firstWhere('type', 'INF');
    $inf->update(['document_no' => 'I9']);

    $pc = app(CheckinService::class)->checkIn($seg, $inf, null, null, 0, true);

    expect($pc->flight_seat_id)->toBeNull()
        ->and($pc->linked_adult_id)->toBe($adt->id)
        ->and($pc->status->value)->toBe('checked_in')
        ->and($pc->pass)->not->toBeNull();
});

it('flags missing documents as docs_incomplete and blocks the pass until verified', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first(); // no document_no

    $svc = app(CheckinService::class);
    $pc = $svc->checkIn($seg, $pax);

    expect($pc->status->value)->toBe('docs_incomplete')
        ->and($pc->pass)->toBeNull();

    $pc = $svc->setChecklist($pc, ['id_verified' => true, 'bag_added' => true, 'baggage_count' => 2]);
    expect($pc->status->value)->toBe('checked_in')
        ->and($pc->baggage_count)->toBe(2)
        ->and($pc->pass)->not->toBeNull();
});

it('offloads a passenger — seat released and pass voided', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();

    $svc = app(CheckinService::class);
    $pc = $svc->checkIn($seg, $pax, null, null, 0, true);
    $seatId = $pc->flight_seat_id;

    $pc = $svc->offload($pc);
    expect($pc->status->value)->toBe('offloaded')
        ->and($pc->flight_seat_id)->toBeNull()
        ->and($pc->pass->voided_at)->not->toBeNull()
        ->and(FlightSeat::query()->find($seatId)->status->value)->toBe('available');
});

it('marks no-show while keeping the seat', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $pc = app(CheckinService::class)->checkIn($b->segments->first(), $b->passengers->first(), null, null, 0, true);
    $seatId = $pc->flight_seat_id;

    $pc = app(CheckinService::class)->offload($pc, noShow: true);
    expect($pc->status->value)->toBe('no_show')
        ->and($pc->flight_seat_id)->toBe($seatId);
});

it('records a manual seat override with audited reason and regenerates the pass', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();
    $staff = staffUser('agent', $ctx['company']);

    $svc = app(CheckinService::class);
    $pc = $svc->checkIn($seg, $pax, null, null, 0, true);
    $oldSeat = $pc->flight_seat_id;
    $oldBcbp = $pc->pass->bcbp;

    $newSeat = FlightSeat::query()->where('flight_id', $ctx['flight']->id)
        ->where('status', 'available')->firstOrFail();
    $pc = $svc->assignSeat($pc, $newSeat->id, 'family seating', $staff);

    expect($pc->flight_seat_id)->toBe($newSeat->id)
        ->and($pc->seat_override_reason)->toBe('family seating')
        ->and($pc->override_by)->toBe($staff->id)
        ->and($pc->pass->bcbp)->not->toBe($oldBcbp)
        ->and(FlightSeat::query()->find($oldSeat)->status->value)->toBe('available');
});

it('builds a spec-exact BCBP payload', function (): void {
    $ctx = bkFixture();
    $airline = Airline::factory()->create([
        'company_id' => $ctx['company']->id, 'iata_code' => 'SK',
    ]);
    $ctx['route']->update(['airline_id' => $airline->id]);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();
    $session = FlightCheckin::query()->create([
        'company_id' => $ctx['company']->id, 'flight_id' => $ctx['flight']->id,
        'status' => 'open', 'opened_at' => now('UTC'),
    ]);
    $seat = FlightSeat::query()->where('flight_id', $ctx['flight']->id)->where('seat_letter', 'A')->firstOrFail();
    $seat->update(['row_number' => 9]);
    $pc = PaxCheckin::query()->create([
        'company_id' => $ctx['company']->id, 'flight_checkin_id' => $session->id,
        'booking_segment_id' => $seg->id, 'booking_passenger_id' => $pax->id,
        'flight_seat_id' => $seat->id, 'status' => 'checked_in',
    ]);
    $pc->load(['passenger.booking', 'segment.flight.route.origin', 'segment.flight.route.destination', 'segment.flight.route.airline', 'seat', 'segment.bookingClass']);

    $payload = app(BcbpBuilder::class)->build($pc);

    // name strips digits; cabin resolves from the seat (economy → E)
    $name = str_pad('ADT/CK', 20);
    $julian = str_pad((string) CarbonImmutable::parse('2027-06-15')->dayOfYear, 3, '0', STR_PAD_LEFT);
    $expected = 'M1'.$name.'E'.str_pad($b->pnr, 7).'JUBDXBSK '.'0900 '.$julian.'E009A'.str_pad((string) $pc->id, 5, '0', STR_PAD_LEFT).' 04>500';
    expect($payload)->toBe($expected);
});

it('gate scan boards the passenger and flips the coupon', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();
    $svc = app(CheckinService::class);
    $pc = $svc->checkIn($seg, $pax, null, null, 0, true);
    $pc->load('pass');

    $gate = app(GateScanService::class);
    $r = $gate->scan($pc->pass->bcbp, $ctx['flight'], 'G4', null);
    expect($r['result']->value)->toBe('ok')
        ->and($r['passenger'])->toContain('Ck')
        ->and(PaxCheckin::query()->find($pc->id)->status->value)->toBe('boarded');
    expect(
        $b->tickets()->whereHas('coupons', fn ($q) => $q->where('booking_segment_id', $seg->id)->where('status', 'flown'))->exists()
    )->toBeTrue();
});

it('dup scan returns duplicate without re-boarding', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $pc = app(CheckinService::class)->checkIn($b->segments->first(), $b->passengers->first(), null, null, 0, true);
    $pc->load('pass');
    $gate = app(GateScanService::class);
    $gate->scan($pc->pass->pass_no, $ctx['flight'], null, null);

    $r = $gate->scan($pc->pass->pass_no, $ctx['flight'], null, null);
    expect($r['result']->value)->toBe('dup');
    expect(BoardingScan::query()->where('result', 'ok')->count())->toBe(1)
        ->and(BoardingScan::query()->where('result', 'dup')->count())->toBe(1);
});

it('rejects scans of unknown codes, wrong flights and offloaded passes', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $pc = app(CheckinService::class)->checkIn($b->segments->first(), $b->passengers->first(), null, null, 0, true);
    $pc->load('pass');
    $gate = app(GateScanService::class);

    expect($gate->scan('NOPE123', $ctx['flight'], null, null)['result']->value)->toBe('invalid');

    $alt = svcAltFlight($ctx);
    expect($gate->scan($pc->pass->pass_no, $alt, null, null)['result']->value)->toBe('wrong_flight');

    app(CheckinService::class)->offload($pc);
    expect($gate->scan($pc->pass->pass_no, $ctx['flight'], null, null)['result']->value)->toBe('invalid'); // pass voided
});

it('offline queue replays are idempotent on client_event_id', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $pc = app(CheckinService::class)->checkIn($b->segments->first(), $b->passengers->first(), null, null, 0, true);
    $pc->load('pass');
    $gate = app(GateScanService::class);

    $r1 = $gate->scan($pc->pass->pass_no, $ctx['flight'], 'G1', null, 'evt-77');
    $r2 = $gate->scan($pc->pass->pass_no, $ctx['flight'], 'G1', null, 'evt-77');
    expect($r1['result']->value)->toBe('ok')
        ->and($r2['result']->value)->toBe('ok')
        ->and($r2['scan']->id)->toBe($r1['scan']->id);
    expect(BoardingScan::query()->where('client_event_id', 'evt-77')->count())->toBe(1)
        ->and(PaxCheckin::query()->find($pc->id)->status->value)->toBe('boarded');
});

it('batch scans flush the offline queue', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx, ['ADT' => 2]);
    $svc = app(CheckinService::class);
    $pc1 = $svc->checkIn($b->segments->first(), $b->passengers[0], null, null, 0, true)->load('pass');
    $pc2 = $svc->checkIn($b->segments->first(), $b->passengers[1], null, null, 0, true)->load('pass');

    $results = app(GateScanService::class)->scanBatch($ctx['flight'], [
        ['code' => $pc1->pass->pass_no, 'gate' => 'G2', 'client_event_id' => 'b-1'],
        ['code' => $pc2->pass->pass_no, 'gate' => 'G2', 'client_event_id' => 'b-2'],
        ['code' => $pc1->pass->pass_no, 'gate' => 'G2', 'client_event_id' => 'b-1'], // replay
    ], null);

    expect($results)->toHaveCount(3)
        ->and($results[0]['result']->value)->toBe('ok')
        ->and($results[1]['result']->value)->toBe('ok')
        ->and($results[2]['result']->value)->toBe('ok'); // replayed evt → same recorded result
});

it('complete closes the session with correct reconciliation', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx, ['ADT' => 2]);
    $svc = app(CheckinService::class);
    $seg = $b->segments->first();
    $pc1 = $svc->checkIn($seg, $b->passengers[0], null, null, 0, true)->load('pass');
    $svc->checkIn($seg, $b->passengers[1], null, null, 0, true); // stays checked_in
    app(GateScanService::class)->scan($pc1->pass->pass_no, $ctx['flight'], null, null);

    $session = FlightCheckin::query()->where('flight_id', $ctx['flight']->id)->firstOrFail();
    $recon = $svc->complete($session, staffUser('agent', $ctx['company']));

    expect($recon['booked'])->toBe(2)
        ->and($recon['checked_in'])->toBe(2)
        ->and($recon['boarded'])->toBe(1)
        ->and($recon['to_process'])->toBe(0)
        ->and($session->refresh()->status->value)->toBe('closed');
});

it('rejects a second complete (stale claim)', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $svc = app(CheckinService::class);
    $svc->checkIn($b->segments->first(), $b->passengers->first(), null, null, 0, true);
    $session = FlightCheckin::query()->where('flight_id', $ctx['flight']->id)->firstOrFail();
    $svc->complete($session, null);
    $svc->complete($session, null);
})->throws(HttpException::class, 'already completed');

it('manifest lists every booked pax with state, csv exports', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx, ['ADT' => 2]);
    $svc = app(CheckinService::class);
    $pc = $svc->checkIn($b->segments->first(), $b->passengers[0], null, null, 0, true)->load('pass');
    app(GateScanService::class)->scan($pc->pass->pass_no, $ctx['flight'], null, null);

    $ms = app(ManifestService::class);
    $rows = $ms->rows($ctx['flight']);
    expect($rows)->toHaveCount(2);
    $boarded = $rows->firstWhere('status', 'boarded');
    expect($boarded['seat'])->not->toBeNull()->and($boarded['pass_no'])->toStartWith('BP');

    $csv = $ms->csv($ctx['flight']);
    expect($csv)->toContain('PNR,Name,Type')
        ->toContain('boarded')
        ->toContain($b->pnr);
    $pdf = $ms->pdf($ctx['flight'], $svc->reconciliation($ctx['flight']));
    expect(substr($pdf, 0, 4))->toBe('%PDF');
});

// ─── HTTP surface ────────────────────────────────────────────────────────────

it('desk endpoint lists all booked pax incl. to_process', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx, ['ADT' => 2]);
    $agent = staffUser('agent', $ctx['company']);
    actingAs($agent, 'sanctum');

    $r = $this->getJson("/api/v1/admin/flights/{$ctx['flight']->id}/checkin");
    $r->assertOk()->assertJsonPath('data.summary.booked', 2)
        ->assertJsonPath('data.summary.to_process', 2);
    expect($r->json('data.rows'))->toHaveCount(2)
        ->and($r->json('data.window.open'))->toBeTrue();
});

it('staff check-in + scan + manifest round-trip via HTTP', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();
    $mgr = staffUser('manager', $ctx['company']); // desk + gate + manifests
    actingAs($mgr, 'sanctum');

    $r = $this->postJson("/api/v1/admin/flights/{$ctx['flight']->id}/checkin", [
        'booking_segment_id' => $seg->id,
        'booking_passenger_id' => $pax->id,
        'baggage_count' => 1,
        'id_verified' => true,
    ]);
    $r->assertCreated();
    $pcId = $r->json('data.id');

    $pass = BoardingPass::query()->where('pax_checkin_id', $pcId)->firstOrFail();
    $this->postJson("/api/v1/admin/flights/{$ctx['flight']->id}/scan", [
        'code' => $pass->pass_no, 'gate' => 'G9',
    ])->assertOk()->assertJsonPath('data.result', 'ok');

    $this->getJson("/api/v1/admin/flights/{$ctx['flight']->id}/manifest")
        ->assertOk()->assertJsonPath('data.reconciliation.boarded', 1);
});

it('requires checkin.gate for scans — desk-only agents are denied', function (): void {
    $ctx = bkFixture();
    $agent = staffUser('agent', $ctx['company']); // checkin.desk only
    actingAs($agent, 'sanctum');

    $this->postJson("/api/v1/admin/flights/{$ctx['flight']->id}/scan", ['code' => 'X'])
        ->assertForbidden();
    $this->getJson("/api/v1/admin/flights/{$ctx['flight']->id}/manifest")
        ->assertForbidden(); // manifests.view needed too
});

it('self-service check-in via manage endpoints (token-gated)', function (): void {
    $ctx = bkFixture();
    ckOpenWindow($ctx);
    $b = ckPaid($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();
    $token = $b->access_token;

    $r = $this->getJson("/api/v1/manage/{$b->pnr}/checkin?token={$token}");
    $r->assertOk();
    expect($r->json('data.segments.0.open'))->toBeTrue()
        ->and($r->json('data.segments.0.passengers.0.checkin'))->toBeNull();

    $r = $this->postJson("/api/v1/manage/{$b->pnr}/checkin?token={$token}", [
        'booking_segment_id' => $seg->id,
        'passengers' => [['id' => $pax->id, 'document_no' => 'W88', 'baggage_count' => 1]],
    ]);
    $r->assertCreated()->assertJsonPath('data.checked.0.status', 'checked_in');
    expect($r->json('data.checked.0.seat'))->not->toBeNull()
        ->and($r->json('data.checked.0.pass_no'))->toStartWith('BP')
        ->and($r->json('data.checked.0.qr'))->toContain('svg');

    $this->getJson("/api/v1/manage/{$b->pnr}/checkin/pass?token={$token}&passenger={$pax->id}")
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('rejects manage check-in with a bad token', function (): void {
    $ctx = bkFixture();
    $b = ckPaid($ctx);
    $this->getJson("/api/v1/manage/{$b->pnr}/checkin?token=WRONG")
        ->assertForbidden();
});
