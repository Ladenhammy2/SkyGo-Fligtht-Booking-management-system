<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => seedIdentity());

it('writes an audit row on model create with context fields', function (): void {
    $company = skygoCompany();
    $admin = staffUser('company-admin', $company);
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/branches', [
        'code' => 'MAK',
        'name' => 'Malakal Office',
        'type' => 'office',
    ])->assertCreated();

    $log = AuditLog::query()
        ->withoutGlobalScope('company')
        ->where('event', 'created')
        ->where('auditable_type', Branch::class)
        ->latest('id')->firstOrFail();

    expect($log->company_id)->toBe($company->id)
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->new_values['code'])->toBe('MAK');
});

it('records only dirty attributes on update', function (): void {
    $company = skygoCompany();
    Sanctum::actingAs(staffUser('company-admin', $company));

    $branch = $company->branches()->where('code', 'WAU')->firstOrFail();
    $this->patchJson("/api/v1/branches/{$branch->id}", ['name' => 'Wau Sales Desk']);

    $log = AuditLog::query()
        ->withoutGlobalScope('company')
        ->where('event', 'updated')
        ->where('auditable_type', Branch::class)
        ->latest('id')->firstOrFail();

    expect($log->new_values)->toHaveKey('name')
        ->and($log->new_values)->not->toHaveKey('code')
        ->and($log->old_values['name'])->toBe('Wau Sales Office');
});

it('redacts credentials in audit payloads', function (): void {
    $this->postJson('/api/v1/register', [
        'name' => 'Secret Holder',
        'email' => 'secret@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $log = AuditLog::query()
        ->withoutGlobalScope('company')
        ->where('auditable_type', User::class)
        ->latest('id')->firstOrFail();

    expect($log->new_values['password'])->toBe('[redacted]');
});

it('skips noisy login bookkeeping on the user model', function (): void {
    $user = User::factory()->create(['password' => 'secret123']);

    $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    expect(
        AuditLog::query()
            ->withoutGlobalScope('company')
            ->where('auditable_type', User::class)
            ->where('event', 'updated')
            ->exists()
    )->toBeFalse(); // last_login_* / counters are auditIgnore'd
});

it('scopes the audit viewer to the active company', function (): void {
    $mine = skygoCompany();
    $other = Company::factory()->create();

    $otherBranch = Branch::factory()->create(['company_id' => $other->id]);
    AuditWriter::record('created', $otherBranch, null, $otherBranch->getAttributes());

    Sanctum::actingAs(staffUser('company-admin', $mine));
    $logs = $this->getJson('/api/v1/audit-logs')->assertOk();

    $auditableIds = collect($logs->json('data'))->pluck('auditable_id');
    expect($auditableIds)->not->toContain((string) $otherBranch->id);
});

it('denies the audit viewer without audit.view', function (): void {
    Sanctum::actingAs(staffUser('agent', skygoCompany()));
    $this->getJson('/api/v1/audit-logs')->assertForbidden();
});
