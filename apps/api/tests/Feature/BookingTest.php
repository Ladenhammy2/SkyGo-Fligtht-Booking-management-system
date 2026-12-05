<?php

declare(strict_types=1);

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus;
use App\Domain\Booking\Services\BookingService;
use App\Domain\Booking\Services\PnrAllocator;
use App\Models\Ancillary;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    seedIdentity();
});

afterEach(function (): void {
    if (isset($this->contentionFixture)) {
        bkWorker(['cleanup', 'b64:'.base64_encode(json_encode($this->contentionFixture))]);
        unset($this->contentionFixture);
    }
});

// ---------------------------------------------------------------------------
// lifecycle
// ---------------------------------------------------------------------------

test('full lifecycle: draft → travellers → hold → seats → extras → payment', function (): void {
    $ctx = bkFixture();
    $svc = app(BookingService::class);

    $b = bkDraft($ctx, ['ADT' => 2, 'CHD' => 1, 'INF' => 0]);
    expect($b->status)->toBe(BookingStatus::Draft)
        ->and($b->pnr)->toHaveLength(6)
        ->and($b->total_minor)->toBe(27500); // 2×10000 + 1×7500

    $b = $svc->updateTravellers($b, [
        ['type' => 'ADT', 'first_name' => 'A', 'last_name' => 'One'],
        ['type' => 'ADT', 'first_name' => 'B', 'last_name' => 'Two'],
        ['type' => 'CHD', 'first_name' => 'C', 'last_name' => 'Three'],
    ], 'x@y.dev', '+211');
    expect($b->passengers)->toHaveCount(3);

    $b = $svc->createHolds($b, 30);
    expect($b->status)->toBe(BookingStatus::Held)
        ->and($b->hold_expires_at)->not->toBeNull();
    expect(DB::table('flight_inventory')->where('flight_id', $ctx['flight']->id)->value('held'))
        ->toBe(3); // ADT+CHD seatable

    $seatIds = DB::table('flight_seats')->where('flight_id', $ctx['flight']->id)->pluck('id')->all();
    $b = $svc->selectSeats($b, 0, $seatIds); // 3 seats for 3 seatable
    expect($b->segments->first()->hold->seats)->toHaveCount(3);

    $b = $svc->setAncillaries($b, [['ancillary_id' => $ctx['xbag']->id, 'qty' => 2]]);
    expect($b->total_minor)->toBe(27500 + 9000);

    $b = $svc->choosePayment($b, 'pay_at_airport');
    expect($b->status)->toBe(BookingStatus::PaymentPending)
        ->and($b->payment_status)->toBe(PaymentStatus::Pending);

    $events = $b->statusEvents()->orderBy('id')->pluck('to_status')->all();
    expect($events)->toBe(['draft', 'held', 'payment_pending']);
});

// ---------------------------------------------------------------------------
// idempotency
// ---------------------------------------------------------------------------

test('draft create is idempotent on reference — replay returns the same booking', function (): void {
    $ctx = bkFixture();
    $a = bkDraft($ctx, ref: 'REF-42');
    $b = bkDraft($ctx, ref: 'REF-42');

    expect($b->id)->toBe($a->id)->and($b->pnr)->toBe($a->pnr);
    expect(Booking::query()->withoutGlobalScopes()->where('reference', 'REF-42')->count())->toBe(1);
});

test('hold create is idempotent per segment — second call reserves nothing new', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $heldBefore = DB::table('flight_inventory')->where('flight_id', $ctx['flight']->id)->value('held');

    $b2 = app(BookingService::class)->createHolds($b, 30);
    expect($b2->status)->toBe(BookingStatus::Held);
    expect(DB::table('flight_inventory')->where('flight_id', $ctx['flight']->id)->value('held'))
        ->toBe($heldBefore);
});

// ---------------------------------------------------------------------------
// pax rules
// ---------------------------------------------------------------------------

test('pax manifest must match the booked mix', function (array $manifest, bool $ok): void {
    $ctx = bkFixture();
    $b = bkDraft($ctx, ['ADT' => 1, 'CHD' => 1, 'INF' => 0]);
    $svc = app(BookingService::class);

    if (! $ok) {
        expect(fn () => $svc->updateTravellers($b, $manifest, 't@t.dev', null))
            ->toThrow(HttpException::class);

        return;
    }
    $b = $svc->updateTravellers($b, $manifest, 't@t.dev', null);
    expect($b->passengers)->toHaveCount(2);
})->with([
    'exact match' => [[['type' => 'ADT', 'first_name' => 'A', 'last_name' => 'X'], ['type' => 'CHD', 'first_name' => 'C', 'last_name' => 'Y']], true],
    'too few' => [[['type' => 'ADT', 'first_name' => 'A', 'last_name' => 'X']], false],
    'too many' => [[['type' => 'ADT', 'first_name' => 'A', 'last_name' => 'X'], ['type' => 'ADT', 'first_name' => 'B', 'last_name' => 'Y'], ['type' => 'CHD', 'first_name' => 'C', 'last_name' => 'Z']], false],
    'wrong type swapped' => [[['type' => 'CHD', 'first_name' => 'A', 'last_name' => 'X'], ['type' => 'INF', 'first_name' => 'C', 'last_name' => 'Y']], false],
]);

test('hold requires travellers first', function (): void {
    $ctx = bkFixture();
    $b = bkDraft($ctx);
    expect(fn () => app(BookingService::class)->createHolds($b, 30))
        ->toThrow(HttpException::class);
});

test('draft rejects INF exceeding ADT (request level)', function (): void {
    $ctx = bkFixture();
    postJson('/api/v1/bookings', [
        'flights' => [$ctx['flight']->id], 'families' => [$ctx['family']->id],
        'pax' => ['ADT' => 1, 'INF' => 2], 'contact_email' => 't@t.dev',
    ])->assertUnprocessable();
});

// ---------------------------------------------------------------------------
// seats
// ---------------------------------------------------------------------------

test('seat pick must exactly match seatable pax count', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $one = DB::table('flight_seats')->where('flight_id', $ctx['flight']->id)->limit(1)->pluck('id')->all();

    expect(fn () => app(BookingService::class)->selectSeats($b, 0, []))
        ->toThrow(HttpException::class);
    // empty is allowed to *skip* only via UI — service requires exact qty
    expect(fn () => app(BookingService::class)->selectSeats($b, 0, $one))
        ->not->toThrow(HttpException::class);
});

test('re-picking seats frees the old seat and clears seat fees', function (): void {
    $ctx = bkFixture(['seat_selection' => 'paid']);
    // seat_fee ancillary for the premium seat type
    $fee = Ancillary::factory()->create([
        'company_id' => $ctx['company']->id, 'code' => 'SEAT', 'category' => 'seat_fee',
        'status' => 'active',
    ]);
    $fee->prices()->create([
        'route_id' => null, 'seat_type' => 'regular', 'currency_code' => 'USD',
        'amount_minor' => 1500, 'status' => 'active',
    ]);
    $b = bkHeld($ctx);
    $svc = app(BookingService::class);

    $ids = DB::table('flight_seats')->where('flight_id', $ctx['flight']->id)->pluck('id')->all();
    $b = $svc->selectSeats($b, 0, [$ids[0]]);
    expect($b->total_minor)->toBe(10000 + 1500)
        ->and(DB::table('flight_seats')->where('id', $ids[0])->value('status'))->toBe('held');

    $b = $svc->selectSeats($b, 0, [$ids[1]]);
    expect(DB::table('flight_seats')->where('id', $ids[0])->value('status'))->toBe('available')
        ->and(DB::table('flight_seats')->where('id', $ids[1])->value('status'))->toBe('held')
        ->and($b->total_minor)->toBe(10000 + 1500); // fee swapped, not doubled
    expect($b->ancillaries()->whereNotNull('meta->seat')->count())->toBe(1);
});

test('seat rule "none" rejects selection', function (): void {
    $ctx = bkFixture(['seat_selection' => 'none']);
    $b = bkHeld($ctx);
    $ids = DB::table('flight_seats')->where('flight_id', $ctx['flight']->id)->limit(1)->pluck('id')->all();
    expect(fn () => app(BookingService::class)->selectSeats($b, 0, $ids))
        ->toThrow(HttpException::class);
});

// ---------------------------------------------------------------------------
// payment / restart / cancel / expiry
// ---------------------------------------------------------------------------

test('payment requires an active hold; choosing moves to payment_pending', function (): void {
    $ctx = bkFixture();
    $svc = app(BookingService::class);

    $b = bkDraft($ctx);
    expect(fn () => $svc->choosePayment($b, 'card'))
        ->toThrow(HttpException::class);

    $b = bkHeld($ctx);
    $b = $svc->choosePayment($b, 'card');
    expect($b->payment_status)->toBe(PaymentStatus::Pending);
    expect(fn () => $svc->choosePayment($b, 'card')) // already pending
        ->toThrow(HttpException::class);
});

test('restart returns a lapsed booking to draft and drops holds', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $b->forceFill(['status' => 'expired'])->save();

    $b = app(BookingService::class)->restart($b->refresh());
    expect($b->status)->toBe(BookingStatus::Draft)
        ->and($b->hold_expires_at)->toBeNull();
    expect($b->segments()->whereNotNull('hold_id')->count())->toBe(0);
});

test('cancel releases the hold and records the event', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $b = app(BookingService::class)->cancel($b, null, 'test cancel');

    expect($b->status)->toBe(BookingStatus::Cancelled);
    expect(DB::table('flight_inventory')->where('flight_id', $ctx['flight']->id)->value('held'))
        ->toBe(0);
    expect($b->statusEvents()->where('to_status', 'cancelled')->value('reason'))->toBe('test cancel');
});

test('expireDue flips lapsed bookings and releases inventory — once', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $b->forceFill(['hold_expires_at' => now('UTC')->subMinute()])->save();

    $svc = app(BookingService::class);
    expect($svc->expireDue())->toBe(1);
    expect($b->refresh()->status)->toBe(BookingStatus::Expired);
    expect(DB::table('flight_inventory')->where('flight_id', $ctx['flight']->id)->value('held'))->toBe(0);
    expect($svc->expireDue())->toBe(0); // second sweep: nothing left
});

test('sold-out inventory rejects the hold cleanly', function (): void {
    $ctx = bkFixture(authorized: 0);
    $b = bkDraft($ctx);
    $svc = app(BookingService::class);
    $paxRows = [['type' => 'ADT', 'first_name' => 'A', 'last_name' => 'X']];
    $b = $svc->updateTravellers($b, $paxRows, 't@t.dev', null);

    expect(fn () => $svc->createHolds($b, 30))
        ->toThrow(ValidationException::class);
});

// ---------------------------------------------------------------------------
// guest token + HTTP surface
// ---------------------------------------------------------------------------

test('guest endpoints require pnr + access_token', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);

    getJson("/api/v1/bookings/{$b->pnr}")->assertForbidden();
    getJson("/api/v1/bookings/{$b->pnr}?token=wrong")->assertForbidden();
    getJson("/api/v1/bookings/{$b->pnr}?token={$b->access_token}")
        ->assertOk()
        ->assertJsonPath('data.pnr', $b->pnr)
        ->assertJsonPath('data.status', 'held');
});

test('HTTP lifecycle: create → travellers → hold → payment end-to-end', function (): void {
    $ctx = bkFixture();
    $create = postJson('/api/v1/bookings', [
        'flights' => [$ctx['flight']->id], 'families' => [$ctx['family']->id],
        'pax' => ['ADT' => 1], 'contact_email' => 'e2e@t.dev', 'reference' => 'E2E-1',
    ])->assertCreated();
    $pnr = $create->json('data.pnr');
    $token = $create->json('data.access_token');

    // idempotent replay over HTTP
    expect(postJson('/api/v1/bookings', [
        'flights' => [$ctx['flight']->id], 'families' => [$ctx['family']->id],
        'pax' => ['ADT' => 1], 'contact_email' => 'e2e@t.dev', 'reference' => 'E2E-1',
    ])->json('data.id'))->toBe($create->json('data.id'));

    putJson("/api/v1/bookings/{$pnr}/travellers?token={$token}", [
        'contact_email' => 'e2e@t.dev',
        'passengers' => [['type' => 'ADT', 'first_name' => 'T', 'last_name' => 'P', 'dob' => '1990-01-01']],
    ])->assertOk();

    postJson("/api/v1/bookings/{$pnr}/hold?token={$token}", ['ttl_minutes' => 20])
        ->assertOk()->assertJsonPath('data.status', 'held');

    postJson("/api/v1/bookings/{$pnr}/payment?token={$token}", ['method' => 'card'])
        ->assertOk()
        ->assertJsonPath('data.status', 'payment_pending')
        ->assertJsonPath('data.payment_status', 'pending');
});

test('admin can search bookings by pnr and view the status timeline', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $staff = staffUser('manager', $ctx['company'], $ctx['company']->branches->first());

    actingAs($staff, 'sanctum');
    getJson("/api/v1/admin/bookings?search={$b->pnr}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.pnr', $b->pnr);

    getJson("/api/v1/admin/bookings/{$b->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'held')
        ->assertJsonStructure(['data' => ['status_events', 'segments', 'passengers']]);
});

// ---------------------------------------------------------------------------
// PNR
// ---------------------------------------------------------------------------

test('PNR alphabet is unambiguous and length-stable', function (): void {
    $alloc = new PnrAllocator;
    $seen = [];
    for ($i = 0; $i < 200; $i++) {
        $p = $alloc->draw();
        expect($p)->toHaveLength(6)->toMatch('/^[0-9A-Z]+$/');
        foreach (str_split($p) as $ch) {
            expect(in_array($ch, ['0', 'O', '1', 'I', 'L'], true))->toBeFalse();
        }
        $seen[$p] = true;
    }
    expect(count($seen))->toBeGreaterThan(150); // crypto-random spread
});

test('parallel creates never collide on PNR', function (): void {
    $f = bkWorker(['bksetup']);
    $fixture = json_decode($f['out'], true);
    expect($f['code'])->toBe(0)->and($fixture)->toHaveKeys(['flight_id', 'family_id']);
    $this->contentionFixture = $fixture;

    $r = bkParallelWorkers(8, ['bkcreate', $fixture['flight_id'], $fixture['family_id'], 'race@pnr.dev']);
    expect($r['codes'])->each->toBe(0, 'worker stderr: '.implode(' | ', $r['err'] ?? []));

    $pnrs = array_map(
        fn ($o) => json_decode($o, true)['pnr'] ?? null,
        $r['out'],
    );
    expect($pnrs)->toHaveCount(8);
    expect(array_unique($pnrs))->toHaveCount(8);
});
