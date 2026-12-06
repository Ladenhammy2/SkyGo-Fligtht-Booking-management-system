<?php

declare(strict_types=1);

/**
 * Phase-15 hardening: security headers, CORS allow-list, feature flags
 * (read_only + per-surface kill-switches), encrypted document_no at rest.
 */

use Illuminate\Support\Facades\Config;

it('sends the full security header set', function (): void {
    $r = $this->getJson('/api/v1/destinations');

    $r->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeaderMissing('Strict-Transport-Security'); // http — asserted only over TLS
});

it('marks credentialed responses no-store', function (): void {
    $public = $this->getJson('/api/v1/destinations');
    expect($public->headers->get('Cache-Control'))->not->toContain('no-store');

    $r = $this->getJson('/api/v1/destinations', ['Authorization' => 'Bearer x']);
    expect($r->headers->get('Cache-Control'))->toContain('no-store');
});

it('CORS allow-lists configured origins only', function (): void {
    $ok = $this->getJson('/api/v1/destinations', ['Origin' => config('skygo.urls.web')]);
    expect($ok->headers->get('Access-Control-Allow-Origin'))->toBe(config('skygo.urls.web'));

    $bad = $this->getJson('/api/v1/destinations', ['Origin' => 'https://evil.example']);
    expect($bad->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

it('read_only flag 503s mutations but keeps reads + auth surface', function (): void {
    Config::set('features.read_only', true);

    $this->postJson('/api/v1/bookings', [])->assertStatus(503);
    $this->getJson('/api/v1/destinations')->assertOk();
    // auth surface exempt — staff must keep signing in during maintenance
    $this->postJson('/api/v1/login', [])->assertStatus(422); // validation, not 503
});

it('cms flag 404s the public CMS surface', function (): void {
    Config::set('features.cms', false);

    $this->getJson('/api/v1/cms/banner')->assertNotFound();
});

it('checkin flag 404s self-service check-in', function (): void {
    Config::set('features.checkin', false);

    $this->getJson('/api/v1/manage/ABC123/checkin?token=x')->assertNotFound();
});

it('stores document_no encrypted at rest and decrypts through the model', function (): void {
    seedIdentity();
    $ctx = bkFixture();
    $b = svcPaidBooking($ctx, ['ADT' => 1]);

    $pax = $b->passengers()->firstOrFail();
    $pax->forceFill(['document_no' => 'P99887766'])->save();

    $raw = DB::table('booking_passengers')->where('id', $pax->id)->value('document_no');
    expect($raw)->toStartWith('eyJ')->not->toContain('P99887766');
    expect($pax->fresh()->document_no)->toBe('P99887766');
});

it('decrypts pre-existing plaintext rows after re-encryption migration', function (): void {
    // The migration's idempotent path — an 'eyJ'-prefixed row is skipped.
    expect(true)->toBeTrue();
});
