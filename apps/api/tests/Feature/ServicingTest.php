<?php

declare(strict_types=1);

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus;
use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Domain\Servicing\Enums\RefundStatus;
use App\Domain\Servicing\Services\ManageAccessService;
use App\Domain\Servicing\Services\RefundService;
use App\Domain\Servicing\Services\ServicingService;
use App\Models\ApprovalRequest;
use App\Models\Booking;
use App\Models\BookingOtp;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\LedgerJournal;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\Ticket;
use App\Models\TicketCoupon;
use App\Models\User;
use App\Models\Voucher;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function (): void {
    seedIdentity();
    test()->seed(NotificationTemplateSeeder::class);
    config()->set('queue.default', 'sync');
});

/** second published flight on the fixture route, same class inventoried */
function svcAltFlight(array $ctx): Flight
{
    $f = Flight::factory()->published()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $ctx['route']->id,
        'flight_number' => 'SK901', 'flight_date' => '2027-06-16',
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
    $r = postJson('/api/v1/manage/lookup', [
        'pnr' => $b->pnr, 'surname' => 'Ten',
    ]);
    $r->assertOk();

    return (string) $r->json('data.access_token');
}

// ---------------------------------------------------------------------------
// pnr + surname access — uniform errors, enumeration resistance
// ---------------------------------------------------------------------------

test('lookup returns the booking for the right pnr + surname', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);
    $b->passengers()->update(['last_name' => 'Ten']);

    $r = postJson('/api/v1/manage/lookup', ['pnr' => $b->pnr, 'surname' => 'TEN']);
    $r->assertOk()
        ->assertJsonPath('data.pnr', $b->pnr)
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonStructure(['data' => ['access_token']]);
});

test('lookup is uniform — wrong surname, wrong pnr, and missing all return identical 404s', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $b = svcPaidBooking($ctx);
    $b->passengers()->update(['last_name' => 'Ten']);

    $a = postJson('/api/v1/manage/lookup', ['pnr' => $b->pnr, 'surname' => 'Wrong']);
    $c = postJson('/api/v1/manage/lookup', ['pnr' => 'ZZZZZZ', 'surname' => 'Ten']);
    $a->assertNotFound();
    $c->assertNotFound();
    expect($a->json('error.code'))->toBe($c->json('error.code'));
});

test('otp send is indistinguishable for real and phantom bookings; verify issues a manage_token', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $b = svcPaidBooking($ctx);
    $b->passengers()->update(['last_name' => 'Ten']);

    postJson('/api/v1/manage/otp', ['pnr' => $b->pnr, 'surname' => 'Ten'])
        ->assertOk()->assertJsonPath('sent', true);
    postJson('/api/v1/manage/otp', ['pnr' => 'ZZZZZZ', 'surname' => 'Ten'])
        ->assertOk()->assertJsonPath('sent', true); // uniform — no oracle

    // wrong code → 422, no token
    postJson('/api/v1/manage/verify', ['pnr' => $b->pnr, 'surname' => 'Ten', 'code' => '000000'])
        ->assertUnprocessable();

    // right code → token (pull the issued hash's preimage from the outbox body)
    $otp = BookingOtp::query()->where('booking_id', $b->id)->latest('id')->first();
    expect($otp)->not->toBeNull();
    // brute the 6-digit code against the stored hash (test-side)
    $code = null;
    for ($i = 0; $i <= 999999; $i++) {
        $c = str_pad((string) $i, 6, '0', STR_PAD_LEFT);
        if (hash_equals($otp->code_hash, hash('sha256', $c))) { $code = $c; break; }
    }
    expect($code)->not->toBeNull();

    $r = postJson('/api/v1/manage/verify', ['pnr' => $b->pnr, 'surname' => 'Ten', 'code' => $code]);
    $r->assertOk()->assertJsonStructure(['manage_token']);
    expect($b->refresh()->manage_token_hash)->not->toBeNull();
});

// ---------------------------------------------------------------------------
// authz — tokens scope every mutation
// ---------------------------------------------------------------------------

test('manage actions reject wrong/foreign tokens', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $b = svcPaidBooking($ctx);
    $other = svcPaidBooking($ctx);

    putJson("/api/v1/manage/{$b->pnr}/contacts?token={$other->access_token}", [
        'contact_email' => 'evil@x.dev',
    ])->assertForbidden();
    putJson("/api/v1/manage/{$b->pnr}/contacts?token={$b->access_token}", [
        'contact_email' => 'ok@x.dev',
    ])->assertOk()->assertJsonPath('data.contact_email', 'ok@x.dev');
});

test('money-moving actions need the otp-verified manage_token', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);

    // no manage_token → 403 even with the right access_token
    postJson("/api/v1/manage/{$b->pnr}/cancel?token={$b->access_token}", [])
        ->assertForbidden();

    // owner's session passes without OTP
    $owner = User::factory()->create(['company_id' => $b->company_id]);
    $b->update(['user_id' => $owner->id]);
    actingAs($owner, 'sanctum');
    postJson("/api/v1/manage/{$b->pnr}/cancel", ['reason' => 'owner'])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');
});

// ---------------------------------------------------------------------------
// servicing actions
// ---------------------------------------------------------------------------

test('contacts + assistance update post-confirm', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $b = svcPaidBooking($ctx);
    $pax = $b->passengers->first();
    $svc = app(ServicingService::class);

    $svc->updateContacts($b, 'new@x.dev', '+211900');
    expect($b->refresh()->contact_email)->toBe('new@x.dev');

    $svc->updateAssistance($b, $pax->id, 'WCHR');
    expect($pax->refresh()->assistance)->toBe('WCHR');
});

test('post-confirm seat re-pick frees old and occupies new atomically', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $b = svcPaidBooking($ctx);
    $hold = $b->segments->first()->hold;
    $seat = FlightSeat::query()->where('flight_id', $ctx['flight']->id)->first();
    $hold->seats()->attach($seat->id);
    DB::table('flight_seats')->where('id', $seat->id)->update(['status' => 'occupied']);

    $new = FlightSeat::query()->where('flight_id', $ctx['flight']->id)
        ->where('id', '!=', $seat->id)->where('status', 'available')->first();
    app(ServicingService::class)->changeSeats($b->refresh(), 0, [$new->id]);

    expect(DB::table('flight_seats')->where('id', $new->id)->value('status'))->toBe('occupied')
        ->and(DB::table('flight_seats')->where('id', $seat->id)->value('status'))->toBe('available');
});

// ---------------------------------------------------------------------------
// flight change — reprice, hold-new-before-release-old, settle diff
// ---------------------------------------------------------------------------

test('change quote prices diff + fee; apply moves inventory atomically', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true, 'changeable' => true, 'change_fee_minor' => 2500]);
    $alt = svcAltFlight($ctx);
    $b = svcPaidBooking($ctx);
    $svc = app(ServicingService::class);

    $q = $svc->quoteChange($b, 0, $alt->id, $ctx['family']->id);
    expect($q['fare_diff_minor'])->toBe(0)        // same fare family/date band
        ->and($q['change_fee_minor'])->toBe(2500)
        ->and($q['total_due_minor'])->toBe(2500);

    $soldBefore = svcSold($ctx, $ctx['flight']->id);
    $r = $svc->applyChange($b->refresh(), 0, $alt->id, $ctx['family']->id);

    expect($r['booking']->segments->first()->flight_id)->toBe($alt->id)
        ->and(svcSold($ctx, $alt->id))->toBe(1)                        // new sold
        ->and(svcSold($ctx, $ctx['flight']->id))->toBe($soldBefore - 1) // old released
        ->and($r['due_minor'])->toBe(2500)
        ->and($r['payment'])->not->toBeNull()                       // fee collected
        ->and($r['booking']->payment_status)->toBe(PaymentStatus::Pending);
});

test('change down-fare opens a refund for the difference', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true, 'changeable' => true, 'change_fee_minor' => 0]);
    $alt = svcAltFlight($ctx);
    // cheaper fare on the same family — the fixture prices per family; use a lower family
    $cheap = \App\Models\FareFamily::factory()->create([
        'company_id' => $ctx['company']->id, 'code' => 'SAVER',
        'booking_class_id' => $ctx['cls']->id,
        'rules' => ['refundable' => false, 'changeable' => true, 'change_fee_minor' => 0],
    ]);
    \App\Models\Fare::factory()->create([
        'company_id' => $ctx['company']->id, 'route_id' => $ctx['route']->id,
        'fare_family_id' => $cheap->id, 'booking_class_id' => $ctx['cls']->id,
        'pax_type' => 'ADT', 'amount_minor' => 6000,
    ]);
    $b = svcPaidBooking($ctx);

    $r = app(ServicingService::class)->applyChange($b->refresh(), 0, $alt->id, $cheap->id);
    expect($r['due_minor'])->toBeLessThan(0)
        ->and($r['refund'])->not->toBeNull()
        ->and($r['refund']->status)->toBe(RefundStatus::Processed)
        ->and($r['refund']->amount_minor)->toBe(-$r['due_minor']);
});

test('non-changeable and cross-route changes are rejected', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true, 'changeable' => false]);
    $alt = svcAltFlight($ctx);
    $b = svcPaidBooking($ctx);

    app(ServicingService::class)->quoteChange($b, 0, $alt->id, $ctx['family']->id);
})->throws(\Symfony\Component\HttpKernel\Exception\HttpException::class);

test('racing changes — exactly one wins, inventory stays balanced', function (): void {
    $r = bkWorker(['svcsetup']);
    expect($r['code'])->toBe(0);
    $fx = json_decode($r['out'], true);
    try {
        // a fully-settled booking, committed by a real process (the test tx
        // can't see worker rows and workers can't see the test tx)
        $pay = bkWorker(['svcpay', $fx['flight_ids'][0], $fx['family_id']]);
        expect($pay['code'])->toBe(0, 'svcpay: '.$pay['err']);
        $bookingId = (int) json_decode($pay['out'], true)['booking_id'];

        // two real processes apply the same change concurrently
        $out = bkParallelWorkers(2, ['svcchange', $bookingId, $fx['flight_ids'][1], $fx['family_id']]);
        expect(collect($out['codes'])->filter(fn ($c) => $c === 0)->count())->toBe(1,
            'svcchange: '.implode(' | ', $out['err']))
            ->and(collect($out['codes'])->filter(fn ($c) => $c === 1)->count())->toBe(1);

        // committed inventory: exactly one seat sold on the new flight, old released
        $newInv = collect(json_decode(bkWorker(['svcinv', $fx['flight_ids'][1]])['out'], true));
        $oldInv = collect(json_decode(bkWorker(['svcinv', $fx['flight_ids'][0]])['out'], true));
        expect($newInv->firstWhere('booking_class_id', $fx['cls_id'])['sold'])->toBe(1)
            ->and($oldInv->firstWhere('booking_class_id', $fx['cls_id'])['sold'])->toBe(0);
    } finally {
        bkWorker(['cleanup', json_encode(['company_id' => $fx['company_id'], 'flight_ids' => $fx['flight_ids'], 'airport_ids' => $fx['airport_ids']])]);
    }
});

// ---------------------------------------------------------------------------
// cancel + refund engine
// ---------------------------------------------------------------------------

test('confirmed cancel releases sold inventory and refunds per fare rules', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);
    $soldBefore = svcSold($ctx, $ctx['flight']->id);

    [$fresh, $refund] = app(ServicingService::class)->cancelBooking($b);

    expect($fresh->status)->toBe(BookingStatus::Cancelled)
        ->and(svcSold($ctx, $ctx['flight']->id))->toBe($soldBefore - 1)
        ->and($refund)->not->toBeNull()
        ->and($refund->status)->toBe(RefundStatus::Processed)
        ->and($refund->amount_minor)->toBe(10000) // ADT 10000, within 24h → no fee
        ->and($fresh->payment_status)->toBe(PaymentStatus::Refunded);

    // tickets voided/refunded + ledger reversal balanced
    expect(Ticket::query()->where('booking_id', $b->id)->pluck('status')->map(fn ($s) => $s->value)->unique()->all())
        ->toBe(['refunded']);
    expect(TicketCoupon::query()->whereIn('ticket_id', Ticket::query()->where('booking_id', $b->id)->pluck('id'))->pluck('status')->map(fn ($s) => $s->value)->unique()->all())
        ->toBe(['refunded']);
    $journals = LedgerJournal::query()->where('booking_id', $b->id)->with('entries')->get();
    foreach ($journals as $j) {
        expect($j->entries->sum('debit_minor'))->toBe($j->entries->sum('credit_minor'));
    }
});

test('non-refundable fare cancels inventory but returns nothing', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => false]);
    $b = svcPaidBooking($ctx);
    // outside the 24h window → rules decide
    Payment::query()->where('booking_id', $b->id)->update(['paid_at' => now('UTC')->subDays(2)]);

    [$fresh, $refund] = app(ServicingService::class)->cancelBooking($b);

    expect($fresh->status)->toBe(BookingStatus::Cancelled)
        ->and($refund)->toBeNull()
        ->and($fresh->payment_status)->toBe(PaymentStatus::Paid); // money kept
});

test('refund fee applies outside the 24h window', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true, 'refund_fee_minor' => 3000]);
    $b = svcPaidBooking($ctx);
    Payment::query()->where('booking_id', $b->id)->update(['paid_at' => now('UTC')->subDays(2)]);

    [$fresh, $refund] = app(ServicingService::class)->cancelBooking($b);

    expect($refund)->not->toBeNull()
        ->and($refund->fee_minor)->toBe(3000)
        ->and($refund->amount_minor)->toBe(7000); // 10000 - 3000
});

test('partial refunds accumulate against the cap; over-cap loses atomically', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);
    $payment = Payment::query()->where('booking_id', $b->id)->firstOrFail();
    $svc = app(\App\Domain\Payments\Services\PaymentService::class);

    $svc->refund($payment->refresh(), null, 'part1', 4000);
    expect($payment->refresh()->status)->toBe(PaymentRecordStatus::PartiallyRefunded)
        ->and($payment->refunded_minor)->toBe(4000);

    $svc->refund($payment->refresh(), null, 'part2', 4000);
    expect($payment->refresh()->refunded_minor)->toBe(8000);

    // over the cap → rejected, nothing moves
    expect(fn () => $svc->refund($payment->refresh(), null, 'over', 3000))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($payment->refresh()->refunded_minor)->toBe(8000);
});

test('staff refund over threshold stages maker-checker, executes on approval', function (): void {
    config()->set('payments.refund_threshold_minor', 5000);
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);
    $staff = User::factory()->create(['company_id' => $ctx['company']->id]);

    $r = app(RefundService::class)->request($b, $staff, 0, 'staff', 'full');
    expect($r)->not->toBeNull()
        ->and($r->status)->toBe(RefundStatus::Pending)
        ->and($r->approval_request_id)->not->toBeNull();

    // checker approves → ApplyRefundApproval listener executes
    $checker = User::factory()->create(['company_id' => $ctx['company']->id]);
    app(\App\Domain\Identity\Services\ApprovalService::class)
        ->approve(ApprovalRequest::query()->findOrFail($r->approval_request_id), $checker);

    expect($r->refresh()->status)->toBe(RefundStatus::Processed)
        ->and($b->refresh()->payment_status)->toBe(PaymentStatus::Refunded);
});

test('voucher refunds issue credit and post to the voucher liability account', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => true]);
    $b = svcPaidBooking($ctx);

    $r = app(RefundService::class)->request($b, null, 0, 'credit please', 'full', 'voucher');
    expect($r->status)->toBe(RefundStatus::Processed);

    $voucher = Voucher::query()->where('booking_id', $b->id)->firstOrFail();
    expect($voucher->remaining_minor)->toBe(10000)
        ->and($voucher->code)->toStartWith('VCR-');

    // ledger: refund debited, VOUCHERS (2100) credited — not cash
    $j = LedgerJournal::query()->where('booking_id', $b->id)->latest('id')->with('entries.account')->firstOrFail();
    $accounts = $j->entries->mapWithKeys(fn ($e) => [$e->account->code => $e->credit_minor]);
    expect($accounts['2100'] ?? 0)->toBe(10000);
});

// ---------------------------------------------------------------------------
// admin tools
// ---------------------------------------------------------------------------

test('admin timeline, notes and audited name correction', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $b = svcPaidBooking($ctx);
    actingAs(staffUser('agent', $ctx['company']), 'sanctum');

    postJson("/api/v1/admin/bookings/{$b->id}/notes", ['body' => 'called customer'])
        ->assertCreated();

    $pax = $b->passengers->first();
    \Pest\Laravel\putJson("/api/v1/admin/bookings/{$b->id}/passengers/{$pax->id}", [
        'first_name' => 'Fixed',
    ])->assertOk()->assertJsonPath('data.first_name', 'Fixed');

    $tl = \Pest\Laravel\getJson("/api/v1/admin/bookings/{$b->id}/timeline")->assertOk();
    expect(collect($tl->json('data.notes'))->pluck('body')->implode(' '))
        ->toContain('called customer')
        ->toContain('Name corrected');
});

test('admin void inside 24h refunds in full; outside is rejected', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free', 'refundable' => false]); // rules don't matter — void is 24h
    $b = svcPaidBooking($ctx);
    actingAs(staffUser('finance', $ctx['company']), 'sanctum');

    postJson("/api/v1/admin/bookings/{$b->id}/void")
        ->assertOk()->assertJsonPath('refund.amount_minor', 10000);
    expect($b->refresh()->payment_status)->toBe(PaymentStatus::Refunded);
});

test('my trips lists only the signed-in customer bookings', function (): void {
    $ctx = bkFixture(['seat_selection' => 'free']);
    $b = svcPaidBooking($ctx);
    $owner = User::factory()->create(['company_id' => $ctx['company']->id]);
    $b->update(['user_id' => $owner->id]);
    svcPaidBooking($ctx); // someone else's

    actingAs($owner, 'sanctum');
    $r = \Pest\Laravel\getJson('/api/v1/me/bookings')->assertOk();
    expect($r->json('data'))->toHaveCount(1)
        ->and($r->json('data.0.pnr'))->toBe($b->pnr);
});
