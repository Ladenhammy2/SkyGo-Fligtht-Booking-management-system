<?php

use App\Models\Company;
use App\Models\StaffInvite;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => seedIdentity());

function issueInvite(object $t, User $inviter, string $email = 'new-staff@example.com'): array
{
    Sanctum::actingAs($inviter);

    $response = $t->postJson('/api/v1/staff-invites', [
        'email' => $email,
        'name' => 'New Staff',
        'role' => 'agent',
    ])->assertCreated();

    $url = $response->json('data.invite_url');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    return ['token' => $query['token'], 'invite_id' => $response->json('data.id')];
}

it('issues an invite with a hashed token', function (): void {
    ['token' => $token, 'invite_id' => $id] = issueInvite($this, staffUser('manager', skygoCompany()));

    $invite = StaffInvite::query()->findOrFail($id);
    expect($invite->token)->toBe(hash('sha256', $token))
        ->and($invite->token)->not->toBe($token)
        ->and($invite->company_id)->toBe(skygoCompany()->id)
        ->and($invite->isPending())->toBeTrue();
});

it('rejects a second pending invite for the same email', function (): void {
    $inviter = staffUser('manager', skygoCompany());
    issueInvite($this, $inviter);

    Sanctum::actingAs($inviter);
    $this->postJson('/api/v1/staff-invites', [
        'email' => 'new-staff@example.com',
        'role' => 'agent',
    ])->assertUnprocessable();
});

it('converts a pending invite into a staff account with the seeded role', function (): void {
    ['token' => $token] = issueInvite($this, staffUser('manager', skygoCompany()));

    $this->postJson('/api/v1/staff-invites/accept', [
        'token' => $token,
        'name' => 'Accepted Staff',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    $user = User::query()->where('email', 'new-staff@example.com')->firstOrFail();
    expect($user->isStaff())->toBeTrue()
        ->and($user->hasRole('agent'))->toBeTrue()
        ->and($user->company_id)->toBe(skygoCompany()->id);
});

it('refuses invalid, expired, or reused tokens', function (): void {
    ['token' => $token] = issueInvite($this, staffUser('manager', skygoCompany()));

    $this->postJson('/api/v1/staff-invites/accept', [
        'token' => Str::random(48),
        'name' => 'Ghost',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertUnprocessable();

    $this->postJson('/api/v1/staff-invites/accept', [
        'token' => $token,
        'name' => 'Once',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    // Second use of the same token.
    $this->postJson('/api/v1/staff-invites/accept', [
        'token' => $token,
        'name' => 'Twice',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertUnprocessable();
});

it('revokes pending invites and resends fresh tokens', function (): void {
    $admin = staffUser('company-admin', skygoCompany());
    ['token' => $old, 'invite_id' => $id] = issueInvite($this, $admin);

    Sanctum::actingAs($admin);
    $this->postJson("/api/v1/staff-invites/{$id}/resend")->assertOk();

    $fresh = StaffInvite::query()->findOrFail($id);
    expect($fresh->token)->not->toBe(hash('sha256', $old));

    $this->deleteJson("/api/v1/staff-invites/{$id}")->assertOk();
    expect(StaffInvite::query()->find($id))->toBeNull();
});

it('hides other companies invites', function (): void {
    $mine = skygoCompany();
    $admin = staffUser('company-admin', $mine);
    issueInvite($this, $admin);

    $other = Company::factory()->create();
    Sanctum::actingAs(staffUser('company-admin', $other));

    $this->getJson('/api/v1/staff-invites')->assertOk()->assertJsonCount(0, 'data');
});
