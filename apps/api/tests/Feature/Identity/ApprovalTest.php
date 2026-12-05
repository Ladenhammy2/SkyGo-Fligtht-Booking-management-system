<?php

use App\Models\ApprovalRequest;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => seedIdentity());

it('creates a pending request stamped with requester + context', function (): void {
    $company = skygoCompany();
    $agent = staffUser('agent', $company);
    Sanctum::actingAs($agent);

    $this->postJson('/api/v1/approvals', [
        'action' => 'bookings.override_fare',
        'payload' => ['booking_id' => 42, 'amount' => 550],
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.requested_by', $agent->id)
        ->assertJsonPath('data.company_id', $company->id);
});

it('blocks the requester from approving their own request', function (): void {
    $company = skygoCompany();
    $agent = staffUser('agent', $company);
    $approval = ApprovalRequest::factory()->create([
        'company_id' => $company->id,
        'requested_by' => $agent->id,
    ]);

    Sanctum::actingAs(staffUser('finance', $company));
    // Give the requester act rights temporarily to isolate the maker-checker rule.
    $agent->assignRole('finance');
    Sanctum::actingAs($agent);

    $this->postJson("/api/v1/approvals/{$approval->id}/approve")
        ->assertUnprocessable()
        ->assertJsonPath('error.details.fields.approver.0', 'Maker-checker: the requester cannot resolve their own request.');
});

it('approves + resolves with approver identity', function (): void {
    $company = skygoCompany();
    $requester = staffUser('agent', $company);
    $approval = ApprovalRequest::factory()->create([
        'company_id' => $company->id,
        'requested_by' => $requester->id,
    ]);

    $approver = staffUser('finance', $company);
    Sanctum::actingAs($approver);

    $this->postJson("/api/v1/approvals/{$approval->id}/approve")
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.approved_by', $approver->id);

    expect($approval->fresh()->resolved_at)->not->toBeNull();
});

it('rejects with a mandatory reason', function (): void {
    $company = skygoCompany();
    $approval = ApprovalRequest::factory()->create([
        'company_id' => $company->id,
        'requested_by' => staffUser('agent', $company)->id,
    ]);

    Sanctum::actingAs(staffUser('finance', $company));

    $this->postJson("/api/v1/approvals/{$approval->id}/reject", [])
        ->assertUnprocessable();

    $this->postJson("/api/v1/approvals/{$approval->id}/reject", ['reason' => 'Policy violation'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.reason', 'Policy violation');
});

it('refuses to resolve an already-resolved request', function (): void {
    $company = skygoCompany();
    $approval = ApprovalRequest::factory()->create([
        'company_id' => $company->id,
        'requested_by' => staffUser('agent', $company)->id,
    ]);
    $approver = staffUser('finance', $company);
    Sanctum::actingAs($approver);

    $this->postJson("/api/v1/approvals/{$approval->id}/approve")->assertOk();
    $this->postJson("/api/v1/approvals/{$approval->id}/reject", ['reason' => 'late'])
        ->assertUnprocessable();
});

it('lets only the requester cancel a pending request', function (): void {
    $company = skygoCompany();
    $requester = staffUser('agent', $company);
    $approval = ApprovalRequest::factory()->create([
        'company_id' => $company->id,
        'requested_by' => $requester->id,
    ]);

    $other = staffUser('agent', $company);
    Sanctum::actingAs($other);
    $this->postJson("/api/v1/approvals/{$approval->id}/cancel")->assertUnprocessable();

    Sanctum::actingAs($requester);
    $this->postJson("/api/v1/approvals/{$approval->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});
