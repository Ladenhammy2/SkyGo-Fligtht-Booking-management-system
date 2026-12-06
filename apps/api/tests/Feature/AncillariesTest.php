<?php

declare(strict_types=1);

use App\Domain\Ancillaries\Enums\BookingAncillaryStatus;
use App\Domain\Ancillaries\Services\AncillaryService;
use App\Domain\Booking\Services\BookingService;
use App\Domain\Documents\DocumentService;
use App\Domain\Servicing\Services\ServicingService;
use App\Models\Ancillary;
use App\Models\Booking;
use App\Models\BookingAncillary;
use App\Models\Document;
use App\Models\RefundRequest;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    seedIdentity();
    config()->set('queue.default', 'sync');
});

/**
 * Create an ancillary product; $prices is a list of
 * [route_id|null, fare_family_id|null, amount_minor] rows.
 *
 * @param  array<string, mixed>  $attrs
 * @param  list<array{0: int|null, 1: int|null, 2: int}>  $prices
 */
function ancProduct(array $ctx, array $attrs = [], array $prices = [[null, null, 4500]]): Ancillary
{
    $a = Ancillary::factory()->create(array_merge([
        'company_id' => $ctx['company']->id,
        'category' => 'baggage',
        'status' => 'active',
        'priced' => true,
        'refundable' => true,
        'void_hours' => 24,
    ], $attrs));
    foreach ($prices as [$routeId, $familyId, $amount]) {
        $a->prices()->create([
            'route_id' => $routeId, 'fare_family_id' => $familyId,
            'seat_type' => null, 'currency_code' => 'USD',
            'amount_minor' => $amount, 'status' => 'active',
        ]);
    }

    return $a->refresh();
}

/** Directly persist an issued EMD line (bypasses the payment flow). */
function ancIssuedLine(Booking $b, Ancillary $a, array $attrs = []): BookingAncillary
{
    return $b->ancillaries()->create(array_merge([
        'ancillary_id' => $a->id,
        'qty' => 1,
        'status' => BookingAncillaryStatus::Issued->value,
        'unit_minor' => 4500,
        'total_minor' => 4500,
        'emd_number' => 'EMD-'.$b->company_id.'-'.str_pad((string) $a->id, 10, '0', STR_PAD_LEFT),
        'issued_at' => now('UTC'),
    ], $attrs));
}

/** Settle hook entry point used by payment success. */
function ancIssue(Booking $b): int
{
    return app(AncillaryService::class)->issueForBooking($b);
}

// ---------------------------------------------------------------------------
// catalogue — scope-aware options + price precedence
// ---------------------------------------------------------------------------

test('catalogue offers per-scope options: booking, passenger, segment, pax×segment', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx, ['ADT' => 2]);
    [$p1, $p2] = $b->passengers->sortBy('id')->values()->all();
    $seg = $b->segments->first();

    ancProduct($ctx, ['code' => 'PBKG', 'per' => 'booking']);
    ancProduct($ctx, ['code' => 'PPAX', 'per' => 'passenger']);
    ancProduct($ctx, ['code' => 'PSEG', 'per' => 'segment']);
    ancProduct($ctx, ['code' => 'PPS', 'per' => 'pax_segment']);

    $cat = collect(app(AncillaryService::class)->catalogue($b))->keyBy('code');

    expect($cat['PBKG']['options'])->toHaveCount(1)
        ->and($cat['PBKG']['options'][0])->not->toHaveKey('booking_segment_id');
    expect($cat['PPAX']['options'])->toHaveCount(2)
        ->and(collect($cat['PPAX']['options'])->pluck('booking_passenger_id')->all())
        ->toEqualCanonicalizing([$p1->id, $p2->id]);
    expect($cat['PSEG']['options'])->toHaveCount(1)
        ->and($cat['PSEG']['options'][0]['booking_segment_id'])->toBe($seg->id);
    // pax × segment = 2 × 1
    expect($cat['PPS']['options'])->toHaveCount(2)
        ->and(collect($cat['PPS']['options'])->pluck('booking_passenger_id')->all())
        ->toEqualCanonicalizing([$p1->id, $p2->id]);
});

test('price precedence: route+family > family > route > network base', function (): void {
    $ctx = bkFixture();
    $routeId = $ctx['route']->id;
    $familyId = $ctx['family']->id;
    $b = bkHeld($ctx);
    $svc = app(AncillaryService::class);

    // each product has exactly one precedence level on top of a base row
    $routeFamily = ancProduct($ctx, ['code' => 'A'], [[null, null, 1000], [$routeId, $familyId, 999]]);
    $familyOnly = ancProduct($ctx, ['code' => 'B'], [[null, null, 1000], [null, $familyId, 888]]);
    $routeOnly = ancProduct($ctx, ['code' => 'C'], [[null, null, 1000], [$routeId, null, 777]]);
    $base = ancProduct($ctx, ['code' => 'D'], [[null, null, 1000]]);

    expect($svc->priceFor($routeFamily, $routeId, $familyId))->toBe(999)
        ->and($svc->priceFor($familyOnly, $routeId, $familyId))->toBe(888)
        ->and($svc->priceFor($routeOnly, $routeId, $familyId))->toBe(777)
        ->and($svc->priceFor($base, $routeId, $familyId))->toBe(1000)
        // a family price must not leak to other families
        ->and($svc->priceFor($familyOnly, $routeId, 999999))->toBe(1000)
        ->and($svc->priceFor($routeFamily, null, null))->toBe(1000);

    $cat = collect($svc->catalogue($b))->keyBy('code');
    expect($cat['A']['options'][0]['unit_minor'])->toBe(999);
});

test('family-included rows price at zero — free ancillaries', function (): void {
    $ctx = bkFixture();
    $a = ancProduct($ctx, ['code' => 'PRBRD', 'category' => 'priority'],
        [[null, null, 2500], [null, $ctx['family']->id, 0]]);
    $b = bkHeld($ctx);

    $cat = collect(app(AncillaryService::class)->catalogue($b))->keyBy('code');
    expect($cat['PRBRD']['options'][0]['unit_minor'])->toBe(0);
});

test('unpriced products are not offered in the catalogue', function (): void {
    $ctx = bkFixture();
    $a = Ancillary::factory()->create([
        'company_id' => $ctx['company']->id, 'code' => 'NOPRICE',
        'category' => 'meal', 'status' => 'active', 'priced' => true,
    ]);
    $b = bkHeld($ctx);

    $cat = collect(app(AncillaryService::class)->catalogue($b));
    expect($cat->pluck('code'))->not->toContain('NOPRICE');
});

// ---------------------------------------------------------------------------
// sell windows
// ---------------------------------------------------------------------------

test('sell window closes near departure — hidden in catalogue and rejected on purchase', function (): void {
    $ctx = bkFixture();
    $dep = $ctx['flight']->dep_at_utc;
    $hoursUntil = (int) now('UTC')->diffInHours($dep, false);
    $closed = ancProduct($ctx, [
        'code' => 'LATE', 'per' => 'segment',
        'window_close_hours' => $hoursUntil + 100, // closes 100h "before" dep — already past
    ]);
    $b = bkHeld($ctx);
    $seg = $b->segments->first();

    $svc = app(AncillaryService::class);
    $cat = collect($svc->catalogue($b))->keyBy('code');
    expect($cat['LATE']['options'][0]['available'])->toBeFalse();

    app(BookingService::class)->setAncillaries($b, [
        ['ancillary_id' => $closed->id, 'qty' => 1, 'booking_segment_id' => $seg->id],
    ]);
})->throws(Exception::class);

test('window opens only inside the sale-open bound', function (): void {
    $ctx = bkFixture();
    $dep = $ctx['flight']->dep_at_utc;
    $hoursUntil = (int) now('UTC')->diffInHours($dep, false);
    $notYet = ancProduct($ctx, [
        'code' => 'EARLY', 'window_open_hours' => $hoursUntil - 100,
    ]);
    $b = bkHeld($ctx);

    $svc = app(AncillaryService::class);
    expect($svc->windowOpen($notYet, $b->segments->first()))->toBeFalse();

    $cat = collect($svc->catalogue($b))->keyBy('code');
    expect($cat['EARLY']['options'][0]['available'])->toBeFalse();
});

// ---------------------------------------------------------------------------
// scope validation + limits
// ---------------------------------------------------------------------------

test('scoped items require their passenger/segment ids', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $paxSeg = ancProduct($ctx, ['code' => 'XB2', 'per' => 'pax_segment']);
    $perPax = ancProduct($ctx, ['code' => 'XB3', 'per' => 'passenger']);
    $svc = app(BookingService::class);

    // pax_segment without ids → 422
    expect(fn () => $svc->setAncillaries($b, [['ancillary_id' => $paxSeg->id, 'qty' => 1]]))
        ->toThrow(Exception::class);
    // passenger product without pax → 422
    expect(fn () => $svc->setAncillaries($b, [['ancillary_id' => $perPax->id, 'qty' => 1]]))
        ->toThrow(Exception::class);
    // foreign segment id → 422
    expect(fn () => $svc->setAncillaries($b, [
        ['ancillary_id' => $paxSeg->id, 'qty' => 1,
            'booking_segment_id' => 999999, 'booking_passenger_id' => $b->passengers->first()->id],
    ]))->toThrow(Exception::class);
});

test('per-passenger limit counts pending + existing rows under that pax only', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx, ['ADT' => 2]);
    [$p1, $p2] = $b->passengers->sortBy('id')->values()->all();
    $a = ancProduct($ctx, ['code' => 'LIMP', 'per' => 'passenger', 'max_per_pax' => 1]);
    $svc = app(BookingService::class);

    // one line for p1 is fine
    $svc->setAncillaries($b, [
        ['ancillary_id' => $a->id, 'qty' => 1, 'booking_passenger_id' => $p1->id],
        ['ancillary_id' => $a->id, 'qty' => 1, 'booking_passenger_id' => $p2->id],
    ]);
    expect($b->ancillaries()->where('ancillary_id', $a->id)->count())->toBe(2);

    // qty 2 on the same pax breaches max_per_pax=1
    expect(fn () => $svc->setAncillaries($b->refresh(), [
        ['ancillary_id' => $a->id, 'qty' => 2, 'booking_passenger_id' => $p1->id],
    ]))->toThrow(Exception::class);
});

test('booking limit counts pending rows within one request', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $a = ancProduct($ctx, ['code' => 'LIMB', 'per' => 'booking', 'max_per_booking' => 2]);
    $svc = app(BookingService::class);

    $svc->setAncillaries($b, [['ancillary_id' => $a->id, 'qty' => 2]]);

    expect(fn () => $svc->setAncillaries($b->refresh(), [['ancillary_id' => $a->id, 'qty' => 3]]))
        ->toThrow(Exception::class);
});

test('per-flight limit scopes to the target segment', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $seg = $b->segments->first();
    $a = ancProduct($ctx, ['code' => 'LIMS', 'per' => 'segment', 'max_per_segment' => 1]);
    $svc = app(BookingService::class);

    $svc->setAncillaries($b, [
        ['ancillary_id' => $a->id, 'qty' => 1, 'booking_segment_id' => $seg->id],
    ]);

    expect(fn () => $svc->setAncillaries($b->refresh(), [
        ['ancillary_id' => $a->id, 'qty' => 1, 'booking_segment_id' => $seg->id],
        ['ancillary_id' => $a->id, 'qty' => 1, 'booking_segment_id' => $seg->id],
    ]))->toThrow(Exception::class);
});

// ---------------------------------------------------------------------------
// purchase → settle → EMD issuance
// ---------------------------------------------------------------------------

test('settle issues EMDs — sequential numbers, issued_at, payment linked', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx);
    $seg = $b->segments->first();
    $pax = $b->passengers->first();
    $a = ancProduct($ctx, ['code' => 'EMDX', 'per' => 'pax_segment']);
    $b2 = ancProduct($ctx, ['code' => 'EMDB', 'per' => 'booking']);

    $b = app(BookingService::class)->setAncillaries($b, [
        ['ancillary_id' => $a->id, 'qty' => 1,
            'booking_segment_id' => $seg->id, 'booking_passenger_id' => $pax->id],
        ['ancillary_id' => $b2->id, 'qty' => 2],
    ]);
    $b = app(BookingService::class)->choosePayment($b, 'card_fake');
    $payment = initiate($b);
    fakeWebhook($payment);
    $b = $b->refresh();

    $lines = $b->ancillaries()->orderBy('id')->get();
    expect($lines)->toHaveCount(2);
    foreach ($lines as $line) {
        expect($line->status)->toBe(BookingAncillaryStatus::Issued)
            ->and($line->emd_number)->toMatch('/^EMD-\d+-\d{10}$/')
            ->and($line->issued_at)->not->toBeNull()
            ->and($line->payment_id)->toBe($payment->id);
    }
    // allocator sequences — no dupes
    expect($lines->pluck('emd_number')->unique())->toHaveCount(2);
});

test('post-booking purchase collects via servicing payment then issues EMDs', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $a = ancProduct($ctx, ['code' => 'POSTB', 'per' => 'booking']);
    $totalBefore = $b->total_minor;

    [$b, $payment] = app(ServicingService::class)->addAncillaries($b->refresh(), [
        ['ancillary_id' => $a->id, 'qty' => 1],
    ]);
    expect($payment)->not->toBeNull()
        ->and($b->total_minor)->toBe($totalBefore + 4500)
        ->and($b->ancillaries()->where('status', 'pending')->count())->toBe(1);

    fakeWebhook($payment);
    $line = $b->refresh()->ancillaries()->first();
    expect($line->status)->toBe(BookingAncillaryStatus::Issued)
        ->and($line->emd_number)->not->toBeNull();
});

test('free (included) post-booking adds issue immediately — no payment', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $free = ancProduct($ctx, ['code' => 'FREEW', 'priced' => false]);
    $b->loadMissing('ancillaries');

    [$b2, $payment] = app(ServicingService::class)->addAncillaries($b, [
        ['ancillary_id' => $free->id, 'qty' => 1],
    ]);
    expect($payment)->toBeNull();
    $line = $b2->ancillaries()->where('ancillary_id', $free->id)->first();
    expect($line->status)->toBe(BookingAncillaryStatus::Issued)
        ->and($line->emd_number)->not->toBeNull()
        ->and($line->total_minor)->toBe(0);
});

// ---------------------------------------------------------------------------
// void / refund
// ---------------------------------------------------------------------------

test('void inside the window voids the EMD and raises a refund', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $a = ancProduct($ctx, ['code' => 'VOIDME', 'void_hours' => 24]);
    $line = ancIssuedLine($b, $a);
    $fareTotal = (int) $b->segments()->sum('fare_minor');
    app(AncillaryService::class)->syncTotal($b->refresh());
    expect($b->refresh()->total_minor)->toBe($fareTotal + 4500);

    $refund = app(AncillaryService::class)->voidLine($line->fresh());

    expect($line->fresh()->status)->toBe(BookingAncillaryStatus::Voided)
        ->and($refund)->toBeInstanceOf(RefundRequest::class)
        ->and($refund->amount_minor)->toBe(4500)
        // total drops the voided line
        ->and($b->refresh()->total_minor)->toBe($fareTotal);
});

test('void outside the window is rejected', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $a = ancProduct($ctx, ['code' => 'OLDV', 'void_hours' => 24]);
    $line = ancIssuedLine($b, $a);
    DB::table('booking_ancillaries')->where('id', $line->id)
        ->update(['issued_at' => now('UTC')->subHours(30)]);

    app(AncillaryService::class)->voidLine($line->fresh());
})->throws(Exception::class);

test('non-refundable products cannot be refunded', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $a = ancProduct($ctx, ['code' => 'NOREF', 'refundable' => false]);
    $line = ancIssuedLine($b, $a);

    app(AncillaryService::class)->refundLine($line->fresh());
})->throws(Exception::class);

test('refund marks the EMD refunded and records a refund request', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $a = ancProduct($ctx, ['code' => 'REFME', 'refundable' => true]);
    $line = ancIssuedLine($b, $a);

    $refund = app(AncillaryService::class)->refundLine($line->fresh());

    expect($line->fresh()->status)->toBe(BookingAncillaryStatus::Refunded)
        ->and($refund)->toBeInstanceOf(RefundRequest::class)
        ->and(RefundRequest::where('booking_id', $b->id)->latest('id')->first()?->reason)
        ->toContain('EMD refund');
});

// ---------------------------------------------------------------------------
// cancel settle — fare-rule interplay
// ---------------------------------------------------------------------------

test('cancel settles lines: pending voids free, refundable refunds, non-refundable voids', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $pending = ancProduct($ctx, ['code' => 'PENDX']);
    $refundable = ancProduct($ctx, ['code' => 'REFX']);
    $nonRef = ancProduct($ctx, ['code' => 'NREFX', 'refundable' => false]);

    $lPending = $b->ancillaries()->create([
        'ancillary_id' => $pending->id, 'qty' => 1,
        'status' => BookingAncillaryStatus::Pending->value,
        'unit_minor' => 100, 'total_minor' => 100,
    ]);
    $lRef = ancIssuedLine($b, $refundable);
    $lNon = ancIssuedLine($b, $nonRef);

    app(AncillaryService::class)->settleForCancel($b->refresh());

    expect($lPending->fresh()->status)->toBe(BookingAncillaryStatus::Voided)
        ->and($lRef->fresh()->status)->toBe(BookingAncillaryStatus::Refunded)
        ->and($lNon->fresh()->status)->toBe(BookingAncillaryStatus::Voided);
});

// ---------------------------------------------------------------------------
// documents + revenue
// ---------------------------------------------------------------------------

test('emd document generates only once an EMD exists', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $docs = app(DocumentService::class);

    $docs->generate($b->refresh());
    expect(Document::where('booking_id', $b->id)->where('kind', 'emd')->exists())->toBeFalse();

    ancIssuedLine($b, $ctx['xbag']);
    $docs->generate($b->refresh());
    expect(Document::where('booking_id', $b->id)->where('kind', 'emd')->exists())->toBeTrue();
});

test('revenue report aggregates gross/refunded/voided/net per product', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $a = ancProduct($ctx, ['code' => 'REVP']);

    ancIssuedLine($b, $a, ['qty' => 2, 'total_minor' => 9000]);
    ancIssuedLine($b, $a, [
        'qty' => 1, 'total_minor' => 4500,
        'status' => BookingAncillaryStatus::Refunded->value,
    ]);
    ancIssuedLine($b, $a, [
        'qty' => 1, 'total_minor' => 4500,
        'status' => BookingAncillaryStatus::Voided->value,
    ]);
    // pending lines never count as revenue
    $b->ancillaries()->create([
        'ancillary_id' => $a->id, 'qty' => 5, 'total_minor' => 99999,
        'status' => BookingAncillaryStatus::Pending->value, 'unit_minor' => 100,
    ]);

    $report = app(AncillaryService::class)->revenue($ctx['company']->id, null, null, null);
    $row = collect($report['rows'])->firstWhere('code', 'REVP');

    expect($row['qty_sold'])->toBe(4)
        ->and($row['gross_minor'])->toBe(18000)
        ->and($row['refunded_minor'])->toBe(4500)
        ->and($row['voided_minor'])->toBe(4500)
        ->and($row['net_minor'])->toBe(9000);
});

// ---------------------------------------------------------------------------
// HTTP surface
// ---------------------------------------------------------------------------

test('extras endpoint returns the scoped catalogue for the booking', function (): void {
    $ctx = bkFixture();
    $b = bkHeld($ctx, ['ADT' => 2]);
    ancProduct($ctx, ['code' => 'HTTPX', 'per' => 'pax_segment']);

    $r = getJson("/api/v1/bookings/{$b->pnr}/extras?token={$b->access_token}");
    $r->assertOk();

    $row = collect($r->json('data'))->firstWhere('code', 'HTTPX');
    expect($row)->not->toBeNull()
        ->and($row['per'])->toBe('pax_segment')
        ->and($row['options'])->toHaveCount(2);
});

test('admin ancillary void is permission-gated and flips the line', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $line = ancIssuedLine($b, $ctx['xbag']);

    actingAs(staffUser('agent', $ctx['company']));
    postJson("/api/v1/admin/bookings/{$b->id}/ancillaries/{$line->id}/void", [])
        ->assertForbidden();

    actingAs(staffUser('finance', $ctx['company']));
    postJson("/api/v1/admin/bookings/{$b->id}/ancillaries/{$line->id}/void", [])
        ->assertOk();
    expect($line->fresh()->status)->toBe(BookingAncillaryStatus::Voided);
});

test('manage void/refund need the otp-verified manage_token', function (): void {
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx);
    $b->passengers()->update(['last_name' => 'Ten']);
    $line = ancIssuedLine($b, $ctx['xbag']);

    $lookup = postJson('/api/v1/manage/lookup', ['pnr' => $b->pnr, 'surname' => 'Ten']);
    $token = (string) $lookup->json('data.access_token');

    postJson("/api/v1/manage/{$b->pnr}/ancillaries/{$line->id}/void", [
        'access_token' => $token,
    ])->assertForbidden();
});
