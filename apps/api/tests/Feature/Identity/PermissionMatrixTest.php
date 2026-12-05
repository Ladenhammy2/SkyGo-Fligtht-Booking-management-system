<?php

use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(fn () => seedIdentity());

it('requires authentication on protected endpoints', function (): void {
    $this->getJson('/api/v1/users')->assertUnauthorized();
    $this->getJson('/api/v1/audit-logs')->assertUnauthorized();
    $this->getJson('/api/v1/approvals')->assertUnauthorized();
});

it('blocks agents from user administration', function (): void {
    Sanctum::actingAs(staffUser('agent', skygoCompany()));

    $this->getJson('/api/v1/users')->assertForbidden();
    $this->getJson('/api/v1/roles')->assertForbidden();
    $this->getJson('/api/v1/audit-logs')->assertForbidden();
});

it('lets company-admin administer users', function (): void {
    Sanctum::actingAs(staffUser('company-admin', skygoCompany()));

    $this->getJson('/api/v1/users')->assertOk();
    $this->getJson('/api/v1/roles')->assertOk();
    $this->getJson('/api/v1/audit-logs')->assertOk();
    $this->getJson('/api/v1/companies')->assertOk();
});

it('enforces maker-checker permission split', function (): void {
    // agent may request, but not resolve
    Sanctum::actingAs(staffUser('agent', skygoCompany()));
    $created = $this->postJson('/api/v1/approvals', [
        'action' => 'refunds.execute',
        'payload' => ['amount' => 100],
    ])->assertCreated();
    $id = $created->json('data.id');

    // manager views requests but cannot approve them
    Sanctum::actingAs(staffUser('manager', skygoCompany()));
    $this->getJson('/api/v1/approvals')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/approvals/{$id}/approve")->assertForbidden();

    // finance resolves
    Sanctum::actingAs(staffUser('finance', skygoCompany()));
    $this->postJson("/api/v1/approvals/{$id}/approve")->assertOk()
        ->assertJsonPath('data.status', 'approved');
});

it('super-admin bypasses every permission', function (): void {
    Sanctum::actingAs(superAdmin());

    $this->getJson('/api/v1/users')->assertOk();
    $this->getJson('/api/v1/roles')->assertOk();
    $this->getJson('/api/v1/audit-logs')->assertOk();
    $this->getJson('/api/v1/companies')->assertOk();
    $this->getJson('/api/v1/branches')->assertOk();
});

it('denies roles.manage to manager but not company-admin', function (): void {
    $roleId = Role::query()
        ->where('name', 'manager')->value('id');

    Sanctum::actingAs(staffUser('manager', skygoCompany()));
    $this->putJson("/api/v1/roles/{$roleId}/permissions", ['permissions' => []])
        ->assertForbidden();

    Sanctum::actingAs(staffUser('company-admin', skygoCompany()));
    $this->putJson("/api/v1/roles/{$roleId}/permissions", ['permissions' => ['bookings.view']])
        ->assertOk();
});
