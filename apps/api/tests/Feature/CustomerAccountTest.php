<?php

use App\Models\CustomerTraveller;
use App\Models\PrivacyRequest;
use App\Models\User;

beforeEach(function () {
    seedIdentity();
    $this->company = skygoCompany();
    $this->user = User::factory()->create(['company_id' => $this->company->id]);
});

// ─── profile + prefs ────────────────────────────────────────────────────────

it('requires auth on every customer-account endpoint', function () {
    $this->patchJson('/api/v1/me/profile', ['name' => 'X'])->assertUnauthorized();
    $this->getJson('/api/v1/me/travellers')->assertUnauthorized();
    $this->postJson('/api/v1/me/privacy-requests', ['type' => 'export'])->assertUnauthorized();
});

it('updates profile fields', function () {
    $this->actingAs($this->user)->patchJson('/api/v1/me/profile', [
        'name' => 'Noura Hassan', 'phone' => '+2499000000', 'locale' => 'ar',
    ])->assertOk()->assertJsonPath('data.name', 'Noura Hassan')
        ->assertJsonPath('data.locale', 'ar');
});

it('merges notification prefs without dropping untouched keys', function () {
    $this->user->update(['notification_prefs' => ['marketing' => true, 'promos' => true]]);

    $this->actingAs($this->user)->putJson('/api/v1/me/notification-prefs', [
        'marketing' => false,
    ])->assertOk();

    expect($this->user->refresh()->notification_prefs)
        ->toMatchArray(['marketing' => false, 'promos' => true]);
});

// ─── saved travellers ───────────────────────────────────────────────────────

it('runs the saved-traveller CRUD lifecycle', function () {
    $created = $this->actingAs($this->user)->postJson('/api/v1/me/travellers', [
        'type' => 'ADT', 'first_name' => 'Mona', 'last_name' => 'Ahmed',
        'dob' => '1990-05-10', 'document_no' => 'P1234567',
    ])->assertCreated()->json('data');

    $this->actingAs($this->user)->patchJson("/api/v1/me/travellers/{$created['id']}", [
        'document_no' => 'P9999999',
    ])->assertOk()->assertJsonPath('data.document_no', 'P9999999');

    $list = $this->actingAs($this->user)->getJson('/api/v1/me/travellers')->json('data');
    expect(collect($list)->pluck('id'))->toContain($created['id']);

    $this->actingAs($this->user)->deleteJson("/api/v1/me/travellers/{$created['id']}")
        ->assertOk();
    expect(CustomerTraveller::withoutGlobalScopes()->find($created['id']))->toBeNull();
});

it('never touches another user’s traveller', function () {
    $other = User::factory()->create(['company_id' => $this->company->id]);
    $row = CustomerTraveller::withoutGlobalScopes()->create([
        'user_id' => $other->id, 'company_id' => $this->company->id,
        'type' => 'ADT', 'first_name' => 'Ali', 'last_name' => 'Omar',
    ]);

    $this->actingAs($this->user)->patchJson("/api/v1/me/travellers/{$row->id}", [
        'first_name' => 'Hacked',
    ])->assertNotFound();
    $this->actingAs($this->user)->deleteJson("/api/v1/me/travellers/{$row->id}")
        ->assertNotFound();
});

// ─── privacy ────────────────────────────────────────────────────────────────

it('returns an export payload with the user’s own data', function () {
    CustomerTraveller::withoutGlobalScopes()->create([
        'user_id' => $this->user->id, 'company_id' => $this->company->id,
        'type' => 'ADT', 'first_name' => 'Mona', 'last_name' => 'Ahmed',
    ]);

    $res = $this->actingAs($this->user)->postJson('/api/v1/me/privacy-requests', [
        'type' => 'export',
    ]);

    $res->assertCreated()->assertJsonPath('data.type', 'export')
        ->assertJsonPath('data.status', 'completed');
    $export = $res->json('data.payload.export');
    expect($export['user']['email'])->toBe($this->user->email)
        ->and(collect($export['travellers'])->pluck('first_name'))->toContain('Mona');
});

it('queues an erasure request and dedups in-flight ones', function () {
    $this->actingAs($this->user)->postJson('/api/v1/me/privacy-requests', [
        'type' => 'erasure', 'note' => 'please delete',
    ])->assertCreated()->assertJsonPath('data.status', 'pending');

    $this->actingAs($this->user)->postJson('/api/v1/me/privacy-requests', [
        'type' => 'erasure',
    ])->assertUnprocessable();

    expect(PrivacyRequest::withoutGlobalScopes()
        ->where('user_id', $this->user->id)->where('type', 'erasure')->count())->toBe(1);
});
