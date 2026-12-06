<?php

use App\Domain\Booking\Services\BookingService;
use App\Domain\Checkin\Services\CheckinService;
use App\Domain\Identity\Services\ApprovalService;
use App\Domain\Inventory\Actions\ExpireHolds;
use App\Domain\Inventory\Actions\ReserveInventory;
use App\Domain\Inventory\Actions\ReserveSeat;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Network\Enums\FlightStatus;
use App\Domain\Network\Services\FlightPublisher;
use App\Domain\Operations\Services\DisruptionService;
use App\Domain\Operations\Services\OperationsService;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Servicing\Services\ServicingService;
use App\Models\Aircraft;
use App\Models\AircraftType;
use App\Models\Airport;
use App\Models\ApprovalRequest;
use App\Models\Booking;
use App\Models\BookingClass;
use App\Models\BookingPassenger;
use App\Models\BookingSegment;
use App\Models\Company;
use App\Models\Currency;
use App\Models\DisruptionBooking;
use App\Models\Fare;
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Hold;
use App\Models\PaxCheckin;
use App\Models\Route;
use App\Models\SeatMapSeat;
use App\Models\SeatMapTemplate;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Parallel-contention worker for the Phase 5 hard gate.
 *
 * Spawned via proc_open from InventoryTest so InnoDB row locks — not
 * the test transaction — decide who wins. Runs autocommit: fixture rows
 * created here are visible to every sibling worker immediately.
 *
 *   php tests/Support/inv_worker.php setup
 *   php tests/Support/inv_worker.php cleanup          <payload-json>
 *   php tests/Support/inv_worker.php reserve-inv      <inventory_id> <qty>
 *   php tests/Support/inv_worker.php reserve-seat     <seat_id>
 *   php tests/Support/inv_worker.php expire           <batch>
 *   php tests/Support/inv_worker.php seed-holds       <payload-json>
 *
 * Fixture commands print JSON on stdout; contention commands exit
 * 0 (winner) or 1 (lost / sold out).
 */
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$cmd = $argv[1] ?? '';

// cmd.exe-safe payload channel: args as "b64:<base64-json>"
$decode = static fn (string $arg): array => str_starts_with($arg, 'b64:')
    ? (json_decode(base64_decode(substr($arg, 4)), true) ?? [])
    : (json_decode($arg, true) ?? []);

switch ($cmd) {
    case 'setup':
        $company = Company::factory()->create();
        $type = AircraftType::factory()->create();
        $airports = Airport::factory()->count(2)->create();
        $route = Route::factory()->create([
            'company_id' => $company->id,
            'origin_airport_id' => $airports[0]->id,
            'destination_airport_id' => $airports[1]->id,
        ]);
        $flight = Flight::factory()->published()->create([
            'company_id' => $company->id,
            'route_id' => $route->id,
            'aircraft_type_id' => $type->id,
            'flight_date' => '2026-11-01',
            'dep_at_utc' => '2026-11-01 08:00:00',
            'arr_at_utc' => '2026-11-01 10:00:00',
            'status' => 'scheduled',
        ]);
        echo json_encode([
            'company_id' => $company->id,
            'aircraft_type_id' => $type->id,
            'airport_ids' => $airports->pluck('id')->all(),
            'country_ids' => $airports->map(fn ($a) => $a->city?->country_id)->all(),
            'city_ids' => $airports->pluck('city_id')->all(),
            'route_id' => $route->id,
            'flight_id' => $flight->id,
        ]);
        exit(0);

    case 'cleanup':
        $f = $decode($argv[2] ?? '{}');
        $flightIds = FlightInventory::where('flight_id', $f['flight_id'] ?? 0)
            ->pluck('flight_id');
        $holdIds = Hold::where('flight_id', $f['flight_id'] ?? 0)->pluck('id');
        DB::table('hold_seats')->whereIn('hold_id', $holdIds)->delete();
        DB::table('hold_items')->whereIn('hold_id', $holdIds)->delete();
        DB::table('payment_exceptions')->whereIn('hold_id', $holdIds)->delete();
        Hold::whereIn('id', $holdIds)->delete();
        DB::table('inventory_adjustments')->whereIn('flight_inventory_id',
            FlightInventory::where('flight_id', $f['flight_id'] ?? 0)->pluck('id'))->delete();
        FlightInventory::where('flight_id', $f['flight_id'] ?? 0)->delete();
        FlightSeat::where('flight_id', $f['flight_id'] ?? 0)->delete();
        Flight::withoutGlobalScopes()->where('id', $f['flight_id'] ?? 0)->delete();
        Route::withoutGlobalScopes()->where('id', $f['route_id'] ?? 0)->delete();
        Airport::withoutGlobalScopes()->whereIn('id', $f['airport_ids'] ?? [])->delete();
        AircraftType::where('id', $f['aircraft_type_id'] ?? 0)->delete();
        // approval-setup / publish-setup extras
        DB::table('approval_requests')->where('company_id', $f['company_id'] ?? 0)->delete();
        DB::table('users')->whereIn('id', array_filter([
            $f['requester_id'] ?? null, $f['approver_id'] ?? null,
        ]))->delete();
        if (isset($f['aircraft_id'])) {
            Aircraft::withoutGlobalScopes()->where('id', $f['aircraft_id'])->delete();
        }
        if (isset($f['template_id'])) {
            SeatMapSeat::where('seat_map_template_id', $f['template_id'])->delete();
            SeatMapTemplate::withoutGlobalScopes()->where('id', $f['template_id'])->delete();
        }
        // booking fixture extras (bksetup)
        $bookingIds = Booking::withoutGlobalScopes()
            ->where('company_id', $f['company_id'] ?? 0)->pluck('id');
        DB::table('booking_status_events')->whereIn('booking_id', $bookingIds)->delete();
        DB::table('booking_ancillaries')->whereIn('booking_id', $bookingIds)->delete();
        DB::table('booking_passengers')->whereIn('booking_id', $bookingIds)->delete();
        DB::table('booking_segments')->whereIn('booking_id', $bookingIds)->delete();
        Booking::withoutGlobalScopes()->whereIn('id', $bookingIds)->delete();
        DB::table('price_quotes')->where('company_id', $f['company_id'] ?? 0)->delete();
        Fare::withoutGlobalScopes()->where('company_id', $f['company_id'] ?? 0)->delete();
        FareFamily::withoutGlobalScopes()->where('company_id', $f['company_id'] ?? 0)->delete();
        BookingClass::withoutGlobalScopes()->where('company_id', $f['company_id'] ?? 0)->delete();
        Company::withoutGlobalScopes()->where('id', $f['company_id'] ?? 0)->delete();
        DB::table('cities')->whereIn('id', $f['city_ids'] ?? [])->delete();
        DB::table('countries')->whereIn('id', $f['country_ids'] ?? [])->delete();
        exit(0);

    case 'reserve-inv':
        $ok = app(ReserveInventory::class)
            ->run((int) $argv[2], (int) $argv[3]);
        exit($ok ? 0 : 1);

    case 'reserve-seat':
        $ok = app(ReserveSeat::class)
            ->run((int) $argv[2]);
        exit($ok ? 0 : 1);

    case 'seed-holds':
        // create N expired holds of qty Q against inventory I — committed for the workers
        $f = $decode($argv[2]);
        $svc = app(InventoryService::class);
        $flight = Flight::withoutGlobalScopes()->find($f['flight_id']);
        $ids = [];
        for ($i = 0; $i < $f['n']; $i++) {
            $h = $svc->createHold($flight,
                [['flight_inventory_id' => $f['inventory_id'], 'qty' => $f['qty']]],
                [], null, 'EXP-'.getmypid().'-'.$i);
            $h->forceFill(['expires_at' => now()->subMinute()])->save();
            $ids[] = $h->id;
        }
        echo json_encode(['hold_ids' => $ids]);
        exit(0);

    case 'expire':
        $r = app(ExpireHolds::class)
            ->run((int) ($argv[2] ?? 50), 'worker-'.getmypid());
        echo json_encode($r);
        exit(0);

        // ---- D2 audit races -------------------------------------------------

    case 'approval-setup':
        // one pending approval + requester/approver pair
        $company = Company::factory()->create();
        $requester = User::factory()->create();
        $approver = User::factory()->create();
        $apr = ApprovalRequest::factory()->create([
            'company_id' => $company->id,
            'requested_by' => $requester->id,
        ]);
        echo json_encode([
            'company_id' => $company->id,
            'request_id' => $apr->id,
            'requester_id' => $requester->id,
            'approver_id' => $approver->id,
        ]);
        exit(0);

    case 'approve':
        // approve <request_id> <approver_id> — 0 resolved, 1 lost the claim
        $apr = ApprovalRequest::query()->withoutGlobalScopes()
            ->findOrFail((int) $argv[2]);
        app(CompanyContext::class)->setCompanyId($apr->company_id);
        try {
            app(ApprovalService::class)
                ->approve($apr, User::withoutGlobalScopes()
                    ->findOrFail((int) $argv[3]));
            exit(0);
        } catch (ValidationException) {
            exit(1);
        }

    case 'fulfil-setup':
        // expired hold (committed) — the double-fulfil race target
        $f = $decode($argv[2]); // reuse an existing setup fixture
        $inv = FlightInventory::factory()->create([
            'flight_id' => $f['flight_id'], 'cabin' => 'economy',
            'authorized' => 5, 'sold' => 0, 'held' => 0,
        ]);
        $svc = app(InventoryService::class);
        $flight = Flight::withoutGlobalScopes()->find($f['flight_id']);
        $h = $svc->createHold($flight,
            [['flight_inventory_id' => $inv->id, 'qty' => 2]], [], null, null);
        $h->forceFill(['expires_at' => now()->subMinute()])->save();
        app(ExpireHolds::class)->run(10, 'setup-'.getmypid());
        echo json_encode(['hold_id' => $h->id, 'inventory_id' => $inv->id]);
        exit(0);

    case 'fulfil':
        // fulfil <hold_id> — print fulfilled flag; DB sold is the assertion
        $svc = app(InventoryService::class);
        $h = Hold::withoutGlobalScopes()->findOrFail((int) $argv[2]);
        echo json_encode(['fulfilled' => $svc->onPaymentReceived($h)]);
        exit(0);

    case 'adjust':
        // adjust <inventory_id> <delta> — 0 adjusted, 1 rejected, 2 crash
        try {
            $inv = FlightInventory::withoutGlobalScopes()->findOrFail((int) $argv[2]);
            app(CompanyContext::class)->setCompanyId(
                $inv->flight->company_id,
            );
            app(InventoryService::class)->adjustAuthorized($inv, (int) $argv[3], 'race');
            exit(0);
        } catch (ValidationException) {
            exit(1);
        } catch (Throwable) {
            exit(2);
        }

    case 'publish-setup':
        // unpublished flight w/ aircraft+template — the double-publish target
        $f = $decode($argv[2]);
        $tpl = SeatMapTemplate::factory()->create([
            'aircraft_type_id' => $f['aircraft_type_id'],
        ]);
        foreach ([['1', '1', 'A'], ['1', '2', 'B']] as [$r, $c, $l]) {
            SeatMapSeat::factory()->create([
                'seat_map_template_id' => $tpl->id,
                'row_number' => (int) $r, 'column_index' => (int) $c,
                'seat_letter' => $l, 'cabin' => 'economy',
            ]);
        }
        $aircraft = Aircraft::factory()->create([
            'company_id' => $f['company_id'],
            'aircraft_type_id' => $f['aircraft_type_id'],
            'seat_map_template_id' => $tpl->id,
        ]);
        $flight = Flight::withoutGlobalScopes()->find($f['flight_id']);
        $flight->forceFill(['aircraft_id' => $aircraft->id, 'published_at' => null])->save();
        echo json_encode([
            'flight_id' => $flight->id,
            'aircraft_id' => $aircraft->id,
            'template_id' => $tpl->id,
        ]);
        exit(0);

    case 'publish':
        // publish <flight_id> — 0 published, 1 clean validation, 2 crash
        try {
            $flight = Flight::withoutGlobalScopes()->findOrFail((int) $argv[2]);
            app(CompanyContext::class)->setCompanyId($flight->company_id);
            app(FlightPublisher::class)->publish($flight);
            exit(0);
        } catch (ValidationException) {
            exit(1);
        } catch (Throwable) {
            exit(2);
        }

        // ---- Phase 8 booking races ----------------------------------------------

    case 'bksetup':
        // full bookable fixture: company + route + published flight +
        // family(booking_class) + ADT fare + inventory + currency
        $company = Company::factory()->create();
        Currency::firstOrCreate(['code' => 'USD'], [
            'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
        ]);
        $airports = Airport::factory()->count(2)->create();
        $route = Route::factory()->create([
            'company_id' => $company->id,
            'origin_airport_id' => $airports[0]->id,
            'destination_airport_id' => $airports[1]->id,
        ]);
        $flight = Flight::factory()->published()->create([
            'company_id' => $company->id,
            'route_id' => $route->id,
            'flight_date' => '2027-05-01',
            'status' => 'scheduled',
        ]);
        $cls = BookingClass::factory()->create([
            'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
        ]);
        $family = FareFamily::factory()->create([
            'company_id' => $company->id, 'code' => 'FLEX',
            'booking_class_id' => $cls->id,
        ]);
        Fare::factory()->create([
            'company_id' => $company->id, 'route_id' => $route->id,
            'fare_family_id' => $family->id, 'booking_class_id' => $cls->id,
            'pax_type' => 'ADT', 'amount_minor' => 10000,
        ]);
        $inv = FlightInventory::factory()->create([
            'flight_id' => $flight->id, 'booking_class_id' => $cls->id,
            'cabin' => 'economy', 'authorized' => 50, 'sold' => 0, 'held' => 0,
        ]);
        echo json_encode([
            'company_id' => $company->id,
            'airport_ids' => $airports->pluck('id')->all(),
            'country_ids' => $airports->map(fn ($a) => $a->city?->country_id)->all(),
            'city_ids' => $airports->pluck('city_id')->all(),
            'route_id' => $route->id,
            'flight_id' => $flight->id,
            'family_id' => $family->id,
            'inventory_id' => $inv->id,
        ]);
        exit(0);

    case 'bkcreate':
        // bkcreate <flight_id> <family_id> <email> — 0 ok (prints pnr), 1 validation, 2 crash
        try {
            $flight = Flight::withoutGlobalScopes()->findOrFail((int) $argv[2]);
            app(CompanyContext::class)->setCompanyId($flight->company_id);
            $b = app(BookingService::class)->createDraft(
                [(int) $argv[2]], [(int) $argv[3]],
                ['ADT' => 1, 'CHD' => 0, 'INF' => 0],
                (string) ($argv[4] ?? 'race@test.dev'),
            );
            echo json_encode(['pnr' => $b->pnr, 'id' => $b->id]);
            exit(0);
        } catch (ValidationException) {
            exit(1);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");
            exit(2);
        }

    case 'svcsetup':
        // servicing race fixture: bookable flight + refundable family +
        // an alternative flight on the same route with inventory
        $company = Company::factory()->create();
        Currency::firstOrCreate(['code' => 'USD'], [
            'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
        ]);
        $airports = Airport::factory()->count(2)->create();
        $route = Route::factory()->create([
            'company_id' => $company->id,
            'origin_airport_id' => $airports[0]->id,
            'destination_airport_id' => $airports[1]->id,
        ]);
        $cls = BookingClass::factory()->create([
            'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
        ]);
        $family = FareFamily::factory()->create([
            'company_id' => $company->id, 'code' => 'FLEX',
            'booking_class_id' => $cls->id,
            'rules' => ['refundable' => true, 'changeable' => true, 'change_fee_minor' => 0],
        ]);
        Fare::factory()->create([
            'company_id' => $company->id, 'route_id' => $route->id,
            'fare_family_id' => $family->id, 'booking_class_id' => $cls->id,
            'pax_type' => 'ADT', 'amount_minor' => 10000,
        ]);
        $flights = [];
        foreach (['2027-05-01', '2027-05-02'] as $d) {
            $f = Flight::factory()->published()->create([
                'company_id' => $company->id, 'route_id' => $route->id,
                'flight_date' => $d, 'status' => 'scheduled',
            ]);
            FlightInventory::factory()->create([
                'flight_id' => $f->id, 'booking_class_id' => $cls->id,
                'cabin' => 'economy', 'authorized' => 50, 'sold' => 0, 'held' => 0,
            ]);
            $flights[] = $f->id;
        }
        echo json_encode([
            'company_id' => $company->id,
            'airport_ids' => $airports->pluck('id')->all(),
            'route_id' => $route->id,
            'flight_ids' => $flights,
            'family_id' => $family->id,
            'cls_id' => $cls->id,
        ]);
        exit(0);

    case 'svcpay':
        // svcpay <flight_id> <family_id> — full settle in one committed process:
        // draft → travellers → hold → payment_pending → paid (tickets+ledger)
        try {
            $flight = Flight::withoutGlobalScopes()->findOrFail((int) $argv[2]);
            app(CompanyContext::class)->setCompanyId($flight->company_id);
            $bs = app(BookingService::class);
            $b = $bs->createDraft([(int) $argv[2]], [(int) $argv[3]],
                ['ADT' => 1, 'CHD' => 0, 'INF' => 0], 'svcpay@t.dev');
            $b = $bs->updateTravellers($b, [['type' => 'ADT', 'first_name' => 'Svc', 'last_name' => 'Pay']],
                'svcpay@t.dev', null);
            $b = $bs->createHolds($b, 30);
            $b = $bs->choosePayment($b->refresh(), 'card_fake');
            [$payment] = app(PaymentService::class)
                ->initiate($b->refresh(), 'fake');
            app(PaymentService::class)->markPaid($payment->refresh());
            echo json_encode(['booking_id' => $b->id, 'pnr' => $b->pnr]);
            exit(0);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");
            exit(2);
        }

    case 'svcinv':
        // svcinv <flight_id> — committed inventory state the test tx can't see
        $rows = DB::table('flight_inventory')->where('flight_id', (int) $argv[2])
            ->select('booking_class_id', 'sold', 'held', 'available')->get();
        echo json_encode($rows->all());
        exit(0);

    case 'svcchange':
        // svcchange <booking_id> <flight_id> <family_id> — 0 changed, 1 validation, 2 crash
        try {
            $booking = Booking::withoutGlobalScopes()->findOrFail((int) $argv[2]);
            app(CompanyContext::class)->setCompanyId($booking->company_id);
            app(ServicingService::class)
                ->applyChange($booking, 0, (int) $argv[3], (int) $argv[4]);
            echo json_encode(['flight' => (int) $argv[3]]);
            exit(0);
        } catch (ValidationException $e) {
            echo json_encode(['err' => 'validation']);
            exit(1);
        } catch (HttpException $e) {
            echo json_encode(['err' => 'http']);
            exit(1);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");
            exit(2);
        }

    case 'dbsetup':
        // disruption race fixture: two same-route published flights + a
        // paid booking on the first + the flight cancelled → committed
        // disruption row the test tx can read the ids of
        try {
            $company = Company::factory()->create();
            Currency::firstOrCreate(['code' => 'USD'], [
                'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
            ]);
            $airports = Airport::factory()->count(2)->create();
            $route = Route::factory()->create([
                'company_id' => $company->id,
                'origin_airport_id' => $airports[0]->id,
                'destination_airport_id' => $airports[1]->id,
            ]);
            $cls = BookingClass::factory()->create([
                'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
            ]);
            $family = FareFamily::factory()->create([
                'company_id' => $company->id, 'code' => 'FLEX',
                'booking_class_id' => $cls->id,
                'rules' => ['refundable' => true, 'changeable' => true, 'change_fee_minor' => 0],
            ]);
            Fare::factory()->create([
                'company_id' => $company->id, 'route_id' => $route->id,
                'fare_family_id' => $family->id, 'booking_class_id' => $cls->id,
                'pax_type' => 'ADT', 'amount_minor' => 10000,
            ]);
            $flights = [];
            foreach (['2027-05-03', '2027-05-04'] as $d) {
                $f = Flight::factory()->published()->create([
                    'company_id' => $company->id, 'route_id' => $route->id,
                    'flight_date' => $d, 'status' => 'scheduled',
                ]);
                FlightInventory::factory()->create([
                    'flight_id' => $f->id, 'booking_class_id' => $cls->id,
                    'cabin' => 'economy', 'authorized' => 50, 'sold' => 0, 'held' => 0,
                ]);
                $flights[] = $f->id;
            }
            // settle a booking on flight[0] — committed
            app(CompanyContext::class)->setCompanyId($company->id);
            $bs = app(BookingService::class);
            $b = $bs->createDraft([$flights[0]], [$family->id],
                ['ADT' => 1, 'CHD' => 0, 'INF' => 0], 'db@t.dev');
            $b = $bs->updateTravellers($b, [['type' => 'ADT', 'first_name' => 'Db', 'last_name' => 'Race']],
                'db@t.dev', null);
            $b = $bs->createHolds($b, 30);
            $b = $bs->choosePayment($b->refresh(), 'card_fake');
            [$payment] = app(PaymentService::class)
                ->initiate($b->refresh(), 'fake');
            app(PaymentService::class)->markPaid($payment->refresh());

            // cancel flight[0] → disruption + row
            $flight = Flight::withoutGlobalScopes()->findOrFail($flights[0]);
            [, $disruption] = app(OperationsService::class)
                ->setStatus($flight, FlightStatus::Cancelled, 'race', null, null);
            $row = DisruptionBooking::withoutGlobalScopes()
                ->where('disruption_id', $disruption->id)->where('booking_id', $b->id)->firstOrFail();
            echo json_encode([
                'disruption_id' => $disruption->id,
                'row_id' => $row->id,
                'alt_flight_id' => $flights[1],
            ]);
            exit(0);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");
            exit(2);
        }

    case 'dbrebook':
        // dbrebook <row_id> <flight_id> — 0 rebooked, 1 already resolved/validation, 2 crash
        try {
            $row = DisruptionBooking::withoutGlobalScopes()->findOrFail((int) $argv[2]);
            $disruption = $row->disruption()->firstOrFail();
            app(CompanyContext::class)->setCompanyId($disruption->company_id);
            app(DisruptionService::class)
                ->rebook($row, (int) $argv[3]);
            echo json_encode(['rebooked' => $row->id]);
            exit(0);
        } catch (ValidationException $e) {
            echo json_encode(['err' => 'validation']);
            exit(1);
        } catch (HttpException $e) {
            echo json_encode(['err' => 'http']);
            exit(1);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");
            exit(2);
        }

    case 'cksetup':
        // check-in race fixture: published flight departing inside the 24h
        // window, seatmap seats, paid 2-ADT booking — all committed so two
        // ckcheckin workers can fight over the same seat.
        try {
            $company = Company::factory()->create();
            Currency::firstOrCreate(['code' => 'USD'], [
                'name' => 'US Dollar', 'symbol' => '$', 'precision' => 2, 'status' => 'active',
            ]);
            $airports = Airport::factory()->count(2)->create();
            $route = Route::factory()->create([
                'company_id' => $company->id,
                'origin_airport_id' => $airports[0]->id,
                'destination_airport_id' => $airports[1]->id,
            ]);
            $cls = BookingClass::factory()->create([
                'company_id' => $company->id, 'code' => 'Y', 'cabin' => 'economy',
            ]);
            $family = FareFamily::factory()->create([
                'company_id' => $company->id, 'code' => 'FLEX',
                'booking_class_id' => $cls->id,
                'rules' => ['seat_selection' => 'free'],
            ]);
            Fare::factory()->create([
                'company_id' => $company->id, 'route_id' => $route->id,
                'fare_family_id' => $family->id, 'booking_class_id' => $cls->id,
                'pax_type' => 'ADT', 'amount_minor' => 10000,
            ]);
            $dep = now('UTC')->addHours(12);
            $flight = Flight::factory()->published()->create([
                'company_id' => $company->id, 'route_id' => $route->id,
                'flight_number' => 'SK'.random_int(1000, 9999),
                'flight_date' => $dep->toDateString(),
                'dep_at_utc' => $dep, 'arr_at_utc' => $dep->copy()->addHours(3),
                'status' => 'scheduled',
            ]);
            FlightInventory::factory()->create([
                'flight_id' => $flight->id, 'booking_class_id' => $cls->id,
                'cabin' => 'economy', 'authorized' => 50, 'sold' => 0, 'held' => 0,
            ]);
            // committed rows from earlier worker runs can linger under a
            // recycled flight_id — clear any stale cells before seeding
            FlightSeat::where('flight_id', $flight->id)->delete();
            $seats = [];
            foreach (['A' => 1, 'B' => 2, 'C' => 3] as $letter => $col) {
                $seats[] = FlightSeat::factory()->create([
                    'flight_id' => $flight->id, 'row_number' => 9,
                    'column_index' => $col,
                    'seat_letter' => $letter, 'cabin' => 'economy',
                    'kind' => 'seat', 'status' => 'available',
                ])->id;
            }
            app(CompanyContext::class)->setCompanyId($company->id);
            $bs = app(BookingService::class);
            $b = $bs->createDraft([$flight->id], [$family->id],
                ['ADT' => 2, 'CHD' => 0, 'INF' => 0], 'ck@t.dev');
            $b = $bs->updateTravellers($b, [
                ['type' => 'ADT', 'first_name' => 'Ck', 'last_name' => 'One'],
                ['type' => 'ADT', 'first_name' => 'Ck', 'last_name' => 'Two'],
            ], 'ck@t.dev', null);
            $b = $bs->createHolds($b, 30);
            $b = $bs->choosePayment($b->refresh(), 'card_fake');
            [$payment] = app(PaymentService::class)->initiate($b->refresh(), 'fake');
            app(PaymentService::class)->markPaid($payment->refresh());

            $seg = BookingSegment::withoutGlobalScopes()
                ->where('booking_id', $b->id)->firstOrFail();
            echo json_encode([
                'segment_id' => $seg->id,
                'pax' => BookingPassenger::withoutGlobalScopes()
                    ->where('booking_id', $b->id)->pluck('id')->all(),
                'seats' => $seats,
            ]);
            exit(0);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");
            exit(2);
        }

    case 'ckcheckin':
        // ckcheckin <segment_id> <pax_id> <seat_id> — 0 checked in, 1 validation/http, 2 crash
        try {
            $seg = BookingSegment::withoutGlobalScopes()->findOrFail((int) $argv[2]);
            $pax = BookingPassenger::withoutGlobalScopes()->findOrFail((int) $argv[3]);
            $booking = $seg->booking()->withoutGlobalScopes()->firstOrFail();
            app(CompanyContext::class)->setCompanyId($booking->company_id);
            $pc = app(CheckinService::class)
                ->checkIn($seg, $pax, (int) $argv[4], null, 0, true);
            echo json_encode(['checkin' => $pc->id, 'seat' => $pc->flight_seat_id]);
            exit(0);
        } catch (ValidationException $e) {
            echo json_encode(['err' => 'validation']);
            exit(1);
        } catch (HttpException $e) {
            echo json_encode(['err' => 'http', 'msg' => $e->getMessage()]);
            exit(1);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage()."\n");
            exit(2);
        }

    case 'ckstatus':
        // ckstatus <pax_checkin_id> — committed row state
        $pc = PaxCheckin::withoutGlobalScopes()->findOrFail((int) $argv[2]);
        echo json_encode(['status' => $pc->status->value, 'seat' => $pc->flight_seat_id]);
        exit(0);

    case 'dbstatus':
        // dbstatus <row_id> — committed row state the test tx can't see
        $row = DisruptionBooking::withoutGlobalScopes()->findOrFail((int) $argv[2]);
        echo json_encode(['status' => $row->status->value, 'resolution' => $row->resolution]);
        exit(0);

    default:
        fwrite(STDERR, "unknown command: {$cmd}\n");
        exit(2);
}
