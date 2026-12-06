<?php

declare(strict_types=1);

/*
 * Shared booking test fixtures — real-OS-process contention workers plus
 * the bookable-flight fixture chain used by BookingTest / PaymentsTest.
 */

use App\Domain\Booking\Services\BookingService;
use App\Domain\Payments\Services\PaymentService;
use App\Models\Airport;
use App\Models\Ancillary;
use App\Models\Booking;
use App\Models\BookingClass;
use App\Models\BookingOtp;
use App\Models\City;
use App\Models\Company;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Fare;
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Payment;
use App\Models\Route;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;

/**
 * Real-OS-process contention workers — one PHP process per worker so
 * races are genuine (same convention as InventoryTest).
 *
 * @param  list<string>  $args
 * @return array{codes: list<int>, out: list<string>, err: list<string>}
 */
function bkParallelWorkers(int $n, array $args): array
{
    $worker = base_path('tests/Support/inv_worker.php');
    $procs = [];
    foreach (range(1, $n) as $i) {
        $procs[] = proc_open(
            array_merge([PHP_BINARY, '-d', 'memory_limit=512M', $worker], $args),
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            base_path(),
        );
        $procs[count($procs) - 1] = [$procs[count($procs) - 1], $pipes[1], $pipes[2]];
        fclose($pipes[0]);
    }
    $out = [];
    $codes = [];
    $errs = [];
    foreach ($procs as [$proc, $stdout, $stderr]) {
        $out[] = stream_get_contents($stdout);
        fclose($stdout);
        $errs[] = stream_get_contents($stderr);
        fclose($stderr);
        $codes[] = proc_close($proc);
    }

    return ['codes' => $codes, 'out' => $out, 'err' => $errs];
}

/** @return array{out: string, code: int, err: string} */
function bkWorker(array $args): array
{
    $r = bkParallelWorkers(1, $args);

    return ['out' => $r['out'][0] ?? '', 'code' => $r['codes'][0] ?? 2, 'err' => $r['err'][0] ?? ''];
}

function bkAirport(string $iata): Airport
{
    $country = Country::factory()->create();
    $city = City::factory()->create(['country_id' => $country->id]);

    return Airport::factory()->create([
        'city_id' => $city->id, 'iata_code' => $iata,
        'icao_code' => 'B'.$iata, 'name' => $iata.' Airport',
    ]);
}

/**
 * Bookable fixture: published future flight, family bound to booking class
 * with authorized inventory, ADT+CHD+INF fares, 3 seats, XBAG ancillary.
 *
 * @param  array<string, mixed>  $rules
 * @return array{company: Company, route: Route, flight: Flight, cls: BookingClass, family: FareFamily, xbag: Ancillary}
 */
function bkFixture(array $rules = ['seat_selection' => 'free'], int $authorized = 10): array
{
    $company = skygoCompany();
    Currency::updateOrCreate(['code' => 'USD'], [
        'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
    ]);
    $route = Route::factory()->create([
        'company_id' => $company->id,
        'origin_airport_id' => bkAirport('JUB')->id,
        'destination_airport_id' => bkAirport('DXB')->id,
    ]);
    $flight = Flight::factory()->published()->create([
        'company_id' => $company->id, 'route_id' => $route->id,
        'flight_number' => 'SK900', 'flight_date' => '2027-06-15',
        'dep_at_utc' => '2027-06-15 08:00:00', 'arr_at_utc' => '2027-06-15 10:30:00',
        'status' => 'scheduled',
    ]);
    $cls = BookingClass::factory()->create([
        'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
    ]);
    $family = FareFamily::factory()->create([
        'company_id' => $company->id, 'code' => 'FLEX',
        'booking_class_id' => $cls->id, 'rules' => $rules,
    ]);
    foreach ([['ADT', 10000], ['CHD', 7500], ['INF', 1000]] as [$t, $amt]) {
        Fare::factory()->create([
            'company_id' => $company->id, 'route_id' => $route->id,
            'fare_family_id' => $family->id, 'booking_class_id' => $cls->id,
            'pax_type' => $t, 'amount_minor' => $amt,
        ]);
    }
    FlightInventory::factory()->create([
        'flight_id' => $flight->id, 'booking_class_id' => $cls->id,
        'cabin' => 'economy', 'authorized' => $authorized, 'sold' => 0, 'held' => 0,
    ]);
    foreach ([['A', 1], ['B', 2], ['C', 3]] as [$l, $c]) {
        FlightSeat::factory()->create([
            'flight_id' => $flight->id, 'row_number' => 9, 'column_index' => $c,
            'seat_letter' => $l, 'kind' => 'seat', 'cabin' => 'economy',
            'seat_type' => 'regular', 'status' => 'available',
        ]);
    }
    $xbag = Ancillary::factory()->create([
        'company_id' => $company->id, 'code' => 'XBAG', 'category' => 'baggage',
        'status' => 'active',
    ]);
    $xbag->prices()->create([
        'route_id' => null, 'seat_type' => null, 'currency_code' => 'USD',
        'amount_minor' => 4500, 'status' => 'active',
    ]);

    return compact('company', 'route', 'flight', 'cls', 'family', 'xbag');
}

/** @param  array<string, int>  $pax */
function bkDraft(array $ctx, array $pax = ['ADT' => 1, 'CHD' => 0, 'INF' => 0], ?string $ref = null): Booking
{
    return app(BookingService::class)->createDraft(
        [$ctx['flight']->id], [$ctx['family']->id], $pax, 't@t.dev', null, $ref,
    );
}

/** @param  array<string, int>  $pax */
function bkHeld(array $ctx, array $pax = ['ADT' => 1, 'CHD' => 0, 'INF' => 0]): Booking
{
    $svc = app(BookingService::class);
    $b = bkDraft($ctx, $pax);
    $paxRows = [];
    foreach (['ADT', 'CHD', 'INF'] as $t) {
        for ($i = 0; $i < ($pax[$t] ?? 0); $i++) {
            $paxRows[] = ['type' => $t, 'first_name' => 'Pax', 'last_name' => $t.$i];
        }
    }
    $b = $svc->updateTravellers($b, $paxRows, 't@t.dev', null);

    return $svc->createHolds($b, 30);
}

// ---------------------------------------------------------------------------
// Phase 9+ payment helpers — shared by PaymentsTest / ServicingTest
// ---------------------------------------------------------------------------

function heldBooking(array $ctx): Booking
{
    $b = bkHeld($ctx);

    return app(BookingService::class)->choosePayment($b->refresh(), 'card_fake');
}

function initiate(Booking $b, string $provider = 'fake', ?string $idem = null): Payment
{
    [$payment] = app(PaymentService::class)->initiate($b, $provider, $idem);

    return $payment->refresh();
}

function fakeWebhook(Payment $payment, string $type = 'payment.succeeded', ?string $eventId = null, ?string $secret = null): Response|TestResponse
{
    // Mirror the real flow: the provider-side outcome exists BEFORE its
    // webhook lands (the simulator sets meta.sim_outcome first). Tests may
    // pre-set sim_outcome explicitly — we never overwrite it.
    $meta = $payment->meta ?? [];
    if (! isset($meta['sim_outcome'])) {
        $meta['sim_outcome'] = $type === 'payment.succeeded' ? 'succeeded' : 'failed';
        $payment->update(['meta' => $meta]);
    }

    $body = json_encode([
        'event_id' => $eventId ?? 'evt_'.bin2hex(random_bytes(6)),
        'reference' => $payment->reference,
        'type' => $type,
    ]);
    $secret ??= (string) config('payments.webhook_secrets.fake');

    return test()->call('POST', '/api/v1/webhooks/fake', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_Fake_Signature' => 'sha256='.hash_hmac('sha256', $body, $secret),
    ], $body);
}

/** book → hold → choose → initiate → settle — a paid+confirmed booking */
function svcPaidBooking(array $ctx): Booking
{
    $b = heldBooking($ctx);
    $payment = initiate($b);
    fakeWebhook($payment);

    return $b->refresh();
}

/** second published flight on the fixture route, same class inventoried */
function svcAltFlight(array $ctx): Flight
{
    $f = Flight::factory()->published()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $ctx['route']->id,
        'flight_number' => 'SK901', 'flight_date' => '2027-06-16',
        'dep_at_utc' => '2027-06-16 08:00:00', 'arr_at_utc' => '2027-06-16 10:30:00',
        'status' => 'scheduled',
    ]);
    FlightInventory::factory()->create([
        'flight_id' => $f->id, 'booking_class_id' => $ctx['cls']->id,
        'cabin' => 'economy', 'authorized' => 10, 'sold' => 0, 'held' => 0,
    ]);

    return $f;
}

function svcSold(array $ctx, int $flightId): int
{
    return (int) FlightInventory::query()->withoutGlobalScopes()
        ->where('flight_id', $flightId)->where('booking_class_id', $ctx['cls']->id)
        ->value('sold');
}

function svcLookupToken(Booking $b): string
{
    $r = test()->postJson('/api/v1/manage/lookup', [
        'pnr' => $b->pnr, 'surname' => 'Ten',
    ]);
    $r->assertOk();

    return (string) $r->json('data.access_token');
}

/**
 * Mint a verified manage_token for a booking — sends the OTP, recovers
 * the code by hashing against the stored hash, then verifies via the
 * real /manage/verify endpoint.
 */
function otpManageToken(Booking $b): string
{
    test()->postJson('/api/v1/manage/otp', [
        'pnr' => $b->pnr, 'surname' => $b->passengers->first()->last_name,
    ])->assertOk();

    $otp = BookingOtp::query()->where('booking_id', $b->id)->latest('id')->firstOrFail();
    $code = null;
    for ($i = 0; $i <= 999999; $i++) {
        $c = str_pad((string) $i, 6, '0', STR_PAD_LEFT);
        if (hash_equals($otp->code_hash, hash('sha256', $c))) {
            $code = $c;
            break;
        }
    }

    $r = test()->postJson('/api/v1/manage/verify', [
        'pnr' => $b->pnr, 'surname' => $b->passengers->first()->last_name, 'code' => $code,
    ]);
    $r->assertOk()->assertJsonStructure(['manage_token']);

    return (string) $r->json('manage_token');
}
