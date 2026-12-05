<?php

declare(strict_types=1);

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus;
use App\Domain\Booking\Services\BookingService;
use App\Domain\Ledger\Services\ReconciliationService;
use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Tickets\TicketService;
use App\Models\ApprovalRequest;
use App\Models\Booking;
use App\Models\FraudReview;
use App\Models\LedgerJournal;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Database\Seeders\NotificationTemplateSeeder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    seedIdentity();
    test()->seed(NotificationTemplateSeeder::class);
    config()->set('queue.default', 'sync'); // ProcessPaymentEvent runs inline
});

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

// ---------------------------------------------------------------------------
// happy path
// ---------------------------------------------------------------------------

test('initiate → signed webhook → settled → booking confirmed + ticketed + posted', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);
    expect($p->status)->toBe(PaymentRecordStatus::Pending)
        ->and($p->meta['redirect_url'])->toContain('/pay/sim/');

    fakeWebhook($p)->assertOk();

    $p->refresh();
    $b->refresh();
    expect($p->status)->toBe(PaymentRecordStatus::Succeeded)
        ->and($b->status)->toBe(BookingStatus::Confirmed)
        ->and($b->payment_status)->toBe(PaymentStatus::Paid);

    // exactly one ticket + one coupon per segment
    $tickets = Ticket::withoutGlobalScopes()->where('booking_id', $b->id)->get();
    expect($tickets)->toHaveCount(1)
        ->and($tickets->first()->ticket_number)->toStartWith('SKG-')
        ->and($tickets->first()->coupons)->toHaveCount(1);

    // balanced journal
    $journal = LedgerJournal::withoutGlobalScopes()->where('payment_id', $p->id)->sole();
    expect($journal->entries->sum('debit_minor'))->toBe($p->amount_minor)
        ->and($journal->entries->sum('credit_minor'))->toBe($p->amount_minor);

    // notifications queued+sent via sync queue (mail mailer=array)
    expect(DB::table('notifications')->where('booking_id', $b->id)->where('status', 'sent')->count())
        ->toBeGreaterThanOrEqual(2);
});

test('initiation is idempotent — same key replays the same payment', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p1 = initiate($b, 'fake', 'idem-1');
    $p2 = initiate($b, 'fake', 'idem-1');
    $p3 = initiate($b); // still an open payment → reuses it
    expect($p1->id)->toBe($p2->id)->toBe($p3->id);
});

// ---------------------------------------------------------------------------
// webhook pipeline gates
// ---------------------------------------------------------------------------

test('bad signature is raw-stored, flagged, never processed', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);

    $body = json_encode(['event_id' => 'evt_bad', 'reference' => $p->reference, 'type' => 'payment.succeeded']);
    test()->call('POST', '/api/v1/webhooks/fake', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_Fake_Signature' => 'sha256=forged',
    ], $body)->assertOk();

    $event = PaymentEvent::where('event_id', 'bad:'.hash('sha256', $body.request()->ip()))->first()
        ?? PaymentEvent::latest('id')->first();
    expect($event->signature_ok)->toBeFalse()
        ->and($p->refresh()->status)->not()->toBe(PaymentRecordStatus::Succeeded)
        ->and($b->refresh()->status)->toBe(BookingStatus::PaymentPending);
});

test('duplicate webhook delivery stores once, settles once', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);
    $eventId = 'evt_dup_'.bin2hex(random_bytes(4));

    fakeWebhook($p, 'payment.succeeded', $eventId)->assertOk();
    fakeWebhook($p, 'payment.succeeded', $eventId)->assertOk();

    expect(PaymentEvent::where('event_id', $eventId)->count())->toBe(1)
        ->and(Ticket::withoutGlobalScopes()->where('booking_id', $b->id)->count())->toBe(1)
        ->and(LedgerJournal::withoutGlobalScopes()->where('payment_id', $p->id)->count())->toBe(1);
});

test('out-of-order webhooks resolve by provider status-query, not arrival order', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);
    // provider-side outcome is already succeeded…
    $meta = $p->meta;
    $meta['sim_outcome'] = 'succeeded';
    $p->update(['meta' => $meta]);

    // …but the "failed" event arrives AFTER the "succeeded" event
    fakeWebhook($p, 'payment.succeeded')->assertOk();
    fakeWebhook($p, 'payment.failed')->assertOk();

    // status-query says succeeded — the stale failed event can't unsettle it
    expect($p->refresh()->status)->toBe(PaymentRecordStatus::Succeeded)
        ->and($b->refresh()->status)->toBe(BookingStatus::Confirmed);
});

test('late payment after hold lapse still fulfils via §6 hook', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);

    // hold lapses before the money arrives
    $hold = $b->segments()->first()->hold;
    DB::table('holds')->where('id', $hold->id)->update(['status' => 'expired', 'expires_at' => now('UTC')->subMinute()]);

    fakeWebhook($p)->assertOk();

    expect($p->refresh()->status)->toBe(PaymentRecordStatus::Succeeded)
        ->and($b->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($hold->refresh()->status->value)->toBe('confirmed');
});

// ---------------------------------------------------------------------------
// convergence gates
// ---------------------------------------------------------------------------

test('crash-mid-issuance converges — replay completes exactly-once', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);
    $meta = $p->meta;
    $meta['sim_outcome'] = 'succeeded';
    $p->update(['meta' => $meta]);

    // simulate a crash: one ticket+no coupon left behind from a "partial" run
    $pax = $b->passengers()->first();
    $partial = Ticket::withoutGlobalScopes()->create([
        'company_id' => $b->company_id, 'booking_id' => $b->id,
        'booking_passenger_id' => $pax->id, 'ticket_number' => 'SKG-1-0000000099',
        'status' => 'issued', 'issued_at' => now('UTC'),
    ]);
    $seg = $b->segments()->first();
    $partial->coupons()->create(['booking_segment_id' => $seg->id, 'coupon_no' => 1, 'status' => 'open']);

    fakeWebhook($p)->assertOk();

    // converged — still exactly one ticket, one coupon
    $tickets = Ticket::withoutGlobalScopes()->where('booking_id', $b->id)->get();
    expect($tickets)->toHaveCount(1)
        ->and($tickets->first()->id)->toBe($partial->id)
        ->and($tickets->first()->coupons)->toHaveCount(1);
});

test('exactly one ticket per pax under repeated settlement calls', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);
    $meta = $p->meta;
    $meta['sim_outcome'] = 'succeeded';
    $p->update(['meta' => $meta]);

    fakeWebhook($p)->assertOk();
    app(PaymentService::class)->markPaid($p->refresh()); // replay — no-op
    app(TicketService::class)->issueForBooking($b->refresh()); // replay — no-op

    expect(Ticket::withoutGlobalScopes()->where('booking_id', $b->id)->count())->toBe(1)
        ->and(DB::table('ticket_coupons')->count())->toBe(1)
        ->and(LedgerJournal::withoutGlobalScopes()->where('payment_id', $p->id)->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// offline capture + maker-checker
// ---------------------------------------------------------------------------

test('offline capture under threshold settles immediately; over threshold stages approval', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $staff = staffUser('agent', $ctx['company']);
    $staff->givePermissionTo('payments.capture');
    actingAs($staff, 'sanctum');
    config()->set('payments.offline_threshold_minor', $b->total_minor + 1);

    $r = postJson("/api/v1/admin/bookings/{$b->id}/payments/offline", ['note' => 'cash']);
    $r->assertCreated();
    expect($b->refresh()->status)->toBe(BookingStatus::Confirmed);

    // over threshold → 202 staged, still unpaid until checker approves
    $b2 = heldBooking($ctx);
    config()->set('payments.offline_threshold_minor', 1);

    $r2 = postJson("/api/v1/admin/bookings/{$b2->id}/payments/offline", []);
    $r2->assertStatus(202)->assertJsonPath('meta.staged_for_approval', true);
    expect($b2->refresh()->payment_status)->not()->toBe(PaymentStatus::Paid);

    // checker (different user) approves → capture executes → confirmed
    $checker = superAdmin();
    actingAs($checker, 'sanctum');
    $apr = ApprovalRequest::where('action', 'payments.offline.capture')->latest('id')->firstOrFail();
    postJson("/api/v1/approvals/{$apr->id}/approve")->assertOk();

    expect($b2->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($b2->payment_status)->toBe(PaymentStatus::Paid);
});

// ---------------------------------------------------------------------------
// reconciliation + fraud
// ---------------------------------------------------------------------------

test('reconciliation matches posted cash vs settled payments and flags gaps', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);
    $meta = $p->meta;
    $meta['sim_outcome'] = 'succeeded';
    $p->update(['meta' => $meta]);
    fakeWebhook($p)->assertOk();

    $run = app(ReconciliationService::class)
        ->runForCompany($ctx['company']->id, CarbonImmutable::now('UTC'));
    expect($run->status)->toBe('matched')->and($run->diff_minor)->toBe(0);

    // an unposted settled payment → mismatch
    Payment::withoutGlobalScopes()->create([
        'company_id' => $ctx['company']->id, 'booking_id' => $b->id, 'provider' => 'fake',
        'method' => 'x', 'reference' => 'PAY-GHOST', 'status' => 'succeeded',
        'amount_minor' => 12345, 'currency_code' => 'USD', 'paid_at' => now('UTC'),
    ]);
    $run2 = app(ReconciliationService::class)
        ->runForCompany($ctx['company']->id, CarbonImmutable::now('UTC'));
    expect($run2->status)->toBe('mismatch')
        ->and($run2->detail['unposted_payment_ids'])->not()->toBeEmpty();
});

test('repeat payment failures open a fraud review once', function (): void {
    config()->set('payments.fraud.max_failed_attempts', 2);
    $ctx = bkFixture();
    $b = heldBooking($ctx);

    foreach ([1, 2] as $i) {
        $p = Payment::withoutGlobalScopes()->create([
            'company_id' => $ctx['company']->id, 'booking_id' => $b->id, 'provider' => 'fake',
            'method' => 'x', 'reference' => "PAY-F{$i}", 'status' => 'pending',
            'amount_minor' => 100, 'currency_code' => 'USD',
        ]);
        app(PaymentService::class)->markFailed($p, 'declined');
    }

    expect(FraudReview::withoutGlobalScopes()->where('rule', 'repeat_failures')->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// PAN-scan gate — card data never crosses our API/logs
// ---------------------------------------------------------------------------

test('no PAN in payment responses or stored payloads', function (): void {
    $ctx = bkFixture();
    $b = heldBooking($ctx);
    $p = initiate($b);
    $meta = $p->meta;
    $meta['sim_outcome'] = 'succeeded';
    $p->update(['meta' => $meta]);
    fakeWebhook($p)->assertOk();

    $pan = '/\b\d{13,19}\b/'; // no 13–19 digit card numbers anywhere
    $res = test()->getJson("/api/v1/payments/{$p->reference}?token={$b->access_token}");
    $res->assertOk();
    expect($res->getContent())->not->toMatch($pan);
    foreach (PaymentEvent::all() as $e) {
        expect($e->payload)->not->toMatch($pan);
    }
    foreach (Payment::all() as $pay) {
        expect(json_encode($pay->meta))->not->toMatch($pan);
    }
});
