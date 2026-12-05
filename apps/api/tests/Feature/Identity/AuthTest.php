<?php

use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => seedIdentity());

it('registers a customer under the default company', function (): void {
    $response = $this->postJson('/api/v1/register', [
        'name' => 'Ajak Deng',
        'email' => 'ajak@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['access_token', 'user' => ['id', 'type']]]);

    $user = User::query()->where('email', 'ajak@example.com')->firstOrFail();
    expect($user->isCustomer())->toBeTrue()
        ->and($user->company_id)->toBe(skygoCompany()->id);
});

it('issues a bearer token on login and records history', function (): void {
    $user = User::factory()->create(['password' => 'secret123']);

    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id);

    expect(LoginHistory::query()->where('user_id', $user->id)->where('success', true)->exists())->toBeTrue();
    expect($user->fresh()->failed_login_attempts)->toBe(0);
});

it('rejects bad credentials and counts the failure', function (): void {
    $user = User::factory()->create();

    $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertUnprocessable();

    expect($user->fresh()->failed_login_attempts)->toBe(1);
    expect(LoginHistory::query()->where('user_id', $user->id)->where('success', false)->exists())->toBeTrue();
});

it('locks the account after max attempts and refuses even valid creds', function (): void {
    $user = User::factory()->create(['password' => 'correct-horse']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'nope-'.$i,
        ]);
    }

    expect($user->fresh()->locked_until)->not->toBeNull();

    $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'correct-horse',
    ])->assertUnprocessable()
        ->assertJsonPath('error.details.fields.email.0', 'This account is temporarily locked. Try again later.');
});

it('denies suspended accounts', function (): void {
    $user = User::factory()->suspended()->create(['password' => 'secret123']);

    $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ])->assertUnprocessable()
        ->assertJsonPath('error.details.fields.email.0', 'This account is suspended. Contact support.');
});

it('returns the authenticated profile + context on /me', function (): void {
    $company = skygoCompany();
    $branch = $company->branches()->where('code', 'JUB')->firstOrFail();
    $staff = staffUser('agent', $company, $branch);

    Sanctum::actingAs($staff);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', $staff->email)
        ->assertJsonPath('data.context.company_id', $company->id)
        ->assertJsonPath('data.context.branch_id', $branch->id)
        ->assertJsonPath('data.user.roles.0', 'agent');
});

it('challenges two-factor users', function (): void {
    $user = User::factory()->create([
        'password' => 'secret123',
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_confirmed_at' => now(),
    ]);

    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertJson(['two_factor' => true]);
});

it('logs out by revoking the current token', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('api')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/logout')
        ->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

it('hashes passwords on user creation', function (): void {
    $this->postJson('/api/v1/register', [
        'name' => 'Hash Check',
        'email' => 'hash@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $user = User::query()->where('email', 'hash@example.com')->firstOrFail();
    expect(Hash::check('password', $user->password))->toBeTrue();
});
