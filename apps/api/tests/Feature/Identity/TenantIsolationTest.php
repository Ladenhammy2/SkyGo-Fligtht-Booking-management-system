<?php

use App\Models\Booking;
use App\Models\Company;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\FraudReview;
use App\Models\LedgerAccount;
use App\Models\LedgerJournal;
use App\Models\NotificationTemplate;
use App\Models\Payment;
use App\Models\PaymentException;
use App\Models\ReconciliationRun;
use App\Models\Route;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => seedIdentity());

/**
 * Cross-tenant isolation — every staff surface must be unreachable for rows
 * owned by another company (404 on bound actions, exclusion on lists).
 */
function otherCompany(): Company
{
    return Company::factory()->create(['code' => 'OTHR-'.fake()->unique()->numberBetween(100, 999)]);
}

it('hides foreign bookings from the admin list and actions', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    Booking::factory()->create(['company_id' => $mine->id]);
    $foreign = Booking::factory()->create(['company_id' => $other->id]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $list = $this->getJson('/api/v1/admin/bookings')->assertOk();
    $ids = collect($list->json('data.data') ?? $list->json('data'))->pluck('id');
    expect($ids)->not->toContain($foreign->id);

    $this->getJson("/api/v1/admin/bookings/{$foreign->id}")->assertNotFound();
    $this->postJson("/api/v1/admin/bookings/{$foreign->id}/cancel")->assertNotFound();
    $this->postJson("/api/v1/admin/bookings/{$foreign->id}/refund", [])->assertNotFound();
    $this->postJson("/api/v1/admin/bookings/{$foreign->id}/void")->assertNotFound();
    $this->postJson("/api/v1/admin/bookings/{$foreign->id}/payments/offline")->assertNotFound();
    $this->getJson("/api/v1/admin/bookings/{$foreign->id}/timeline")->assertNotFound();
});

it('hides foreign payments and blocks foreign refunds', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    Payment::factory()->create(['company_id' => $mine->id]);
    $foreign = Payment::factory()->create(['company_id' => $other->id]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $list = $this->getJson('/api/v1/admin/payments')->assertOk();
    $ids = collect($list->json('data.data') ?? $list->json('data'))->pluck('id');
    expect($ids)->not->toContain($foreign->id);

    $this->getJson("/api/v1/admin/payments/{$foreign->id}")->assertNotFound();
    $this->postJson("/api/v1/admin/payments/{$foreign->id}/refund", [])->assertNotFound();
});

it('hides foreign fraud reviews and blocks resolve', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    $ownPayment = Payment::factory()->create(['company_id' => $mine->id]);
    $foreignPayment = Payment::factory()->create(['company_id' => $other->id]);
    FraudReview::query()->create([
        'company_id' => $mine->id, 'payment_id' => $ownPayment->id,
        'rule' => 'mine', 'status' => 'open',
    ]);
    $foreign = FraudReview::query()->create([
        'company_id' => $other->id, 'payment_id' => $foreignPayment->id,
        'rule' => 'foreign', 'status' => 'open',
    ]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $list = $this->getJson('/api/v1/admin/fraud')->assertOk();
    $rules = collect($list->json('data.data') ?? $list->json('data'))->pluck('rule');
    expect($rules)->toContain('mine')->not->toContain('foreign');

    $this->postJson("/api/v1/admin/fraud/{$foreign->id}/resolve", ['decision' => 'cleared'])
        ->assertNotFound();
});

it('scopes ledger accounts and journals to own company', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    LedgerAccount::query()->create([
        'company_id' => $mine->id, 'code' => 'CASH-M', 'name' => 'Mine', 'type' => 'asset',
    ]);
    LedgerAccount::query()->create([
        'company_id' => $other->id, 'code' => 'CASH-O', 'name' => 'Other', 'type' => 'asset',
    ]);
    LedgerJournal::query()->create([
        'company_id' => $mine->id, 'source' => 'test', 'memo' => 'mine', 'booked_at' => now('UTC'),
    ]);
    LedgerJournal::query()->create([
        'company_id' => $other->id, 'source' => 'test', 'memo' => 'foreign', 'booked_at' => now('UTC'),
    ]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $accounts = collect($this->getJson('/api/v1/admin/ledger/accounts')->assertOk()->json('data'));
    expect($accounts->pluck('code'))->toContain('CASH-M')->not->toContain('CASH-O');

    $journals = $this->getJson('/api/v1/admin/ledger/journals')->assertOk();
    $memos = collect($journals->json('data.data') ?? $journals->json('data'))->pluck('memo');
    expect($memos)->toContain('mine')->not->toContain('foreign');
});

it('scopes reconciliation runs to own company', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    ReconciliationRun::query()->create([
        'company_id' => $mine->id, 'day' => '2026-01-01', 'expected_minor' => 0,
        'posted_minor' => 0, 'diff_minor' => 0, 'status' => 'clean', 'ran_at' => now('UTC'),
    ]);
    ReconciliationRun::query()->create([
        'company_id' => $other->id, 'day' => '2026-01-01', 'expected_minor' => 0,
        'posted_minor' => 0, 'diff_minor' => 0, 'status' => 'clean', 'ran_at' => now('UTC'),
    ]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $rows = $this->getJson('/api/v1/admin/reconciliation')->assertOk();
    $companies = collect($rows->json('data.data') ?? $rows->json('data'))->pluck('company_id');
    expect($companies)->each->toBe($mine->id);
});

it('shows own + global templates but blocks foreign template edits', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    NotificationTemplate::query()->create([
        'company_id' => $mine->id, 'key' => 'tpl_mine', 'channel' => 'email',
        'body' => 'b', 'active' => true,
    ]);
    $global = NotificationTemplate::query()->create([
        'company_id' => null, 'key' => 'tpl_global', 'channel' => 'email',
        'body' => 'b', 'active' => true,
    ]);
    $foreign = NotificationTemplate::query()->create([
        'company_id' => $other->id, 'key' => 'tpl_foreign', 'channel' => 'email',
        'body' => 'b', 'active' => true,
    ]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $tplList = $this->getJson('/api/v1/admin/notification-templates')->assertOk();
    $keys = collect($tplList->json('data.data') ?? $tplList->json('data'))->pluck('key');
    expect($keys)->toContain('tpl_mine')->toContain('tpl_global')->not->toContain('tpl_foreign');

    $this->patchJson("/api/v1/admin/notification-templates/{$foreign->id}", ['body' => 'x'])
        ->assertNotFound();
    // Company staff cannot tamper with shared global templates either.
    $this->patchJson("/api/v1/admin/notification-templates/{$global->id}", ['body' => 'x'])
        ->assertNotFound();
});

it('blocks seat and inventory writes on foreign flights', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    $foreignRoute = Route::factory()->create(['company_id' => $other->id]);
    $foreignFlight = Flight::factory()->create([
        'company_id' => $other->id,
        'route_id' => $foreignRoute->id,
    ]);
    $seat = FlightSeat::factory()->create(['flight_id' => $foreignFlight->id]);
    $inventory = FlightInventory::factory()->create(['flight_id' => $foreignFlight->id]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $this->postJson("/api/v1/admin/flight-seats/{$seat->id}/toggle-block")->assertNotFound();
    $this->patchJson("/api/v1/admin/flight-inventory/{$inventory->id}/adjust", [
        'delta' => 5, 'reason' => 'x',
    ])->assertNotFound();
    $this->getJson("/api/v1/admin/flight-inventory/{$inventory->id}/adjustments")->assertNotFound();
});

it('scopes payment exceptions to own company', function (): void {
    $mine = skygoCompany();
    $other = otherCompany();

    PaymentException::query()->create([
        'company_id' => $mine->id,
        'type' => 'payment_received_unfulfilled', 'status' => 'pending',
    ]);
    $foreign = PaymentException::query()->create([
        'company_id' => $other->id,
        'type' => 'payment_received_unfulfilled', 'status' => 'pending',
    ]);

    Sanctum::actingAs(staffUser('company-admin', $mine));

    $rows = $this->getJson('/api/v1/admin/payment-exceptions')->assertOk();
    $ids = collect($rows->json('data.data') ?? $rows->json('data'))->pluck('id');
    expect($ids)->not->toContain($foreign->id);

    $this->postJson("/api/v1/admin/payment-exceptions/{$foreign->id}/resolve", [
        'resolution' => 'x',
    ])->assertNotFound();
});
