<?php

use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Support\Tenancy\CompanyContext;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => seedIdentity());

it('scopes staff context to their own company', function (): void {
    $other = Company::factory()->create();
    Branch::factory()->create(['company_id' => $other->id]);
    $staff = staffUser('manager', skygoCompany());

    Sanctum::actingAs($staff);

    $this->getJson('/api/v1/context/options')
        ->assertOk()
        ->assertJsonCount(1, 'data.companies')
        ->assertJsonPath('data.companies.0.code', 'SKYGO')
        ->assertJsonCount(3, 'data.branches');
});

it('lets super-admin see all companies and switch via header', function (): void {
    $other = Company::factory()->create(['code' => 'OTHR']);
    $otherBranch = Branch::factory()->create(['company_id' => $other->id]);
    $admin = superAdmin();

    Sanctum::actingAs($admin);

    // All companies listed for the switcher (parallel fixtures may add rows —
    // assert presence, not an exact global count).
    $res = $this->getJson('/api/v1/context/options')->assertOk();
    expect(collect($res->json('data.companies'))->pluck('code')->all())
        ->toContain('SKYGO')->toContain('OTHR');

    // Switching company changes the scoped branch list.
    $response = $this->withHeader('X-Company-Id', (string) $other->id)
        ->getJson('/api/v1/branches');

    $response->assertOk()->assertJsonCount(1, 'data');
    expect($response->json('data.0.code'))->toBe($otherBranch->code);
});

it('denies company switch to foreign staff', function (): void {
    $other = Company::factory()->create();
    $staff = staffUser('manager', skygoCompany());

    Sanctum::actingAs($staff);

    $this->postJson('/api/v1/context/switch', ['company_id' => $other->id])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.fields.company_id.0', 'You do not belong to this company.');
});

it('accepts a valid switch for same-company staff', function (): void {
    $company = skygoCompany();
    $branch = $company->branches()->where('code', 'WAU')->firstOrFail();
    $staff = staffUser('manager', $company);

    Sanctum::actingAs($staff);

    $this->postJson('/api/v1/context/switch', [
        'company_id' => $company->id,
        'branch_id' => $branch->id,
    ])->assertOk()
        ->assertJsonPath('data.company_id', $company->id)
        ->assertJsonPath('data.branch_id', $branch->id);
});

it('auto-fills company and branch from context on create', function (): void {
    $company = skygoCompany();
    $branch = $company->branches()->where('code', 'JUB')->firstOrFail();
    $staff = staffUser('manager', $company, $branch);

    Sanctum::actingAs($staff);

    $this->postJson('/api/v1/approvals', [
        'action' => 'refunds.execute',
        'payload' => ['booking_id' => 1],
    ])->assertCreated();

    $approval = ApprovalRequest::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect($approval->company_id)->toBe($company->id)
        ->and($approval->branch_id)->toBe($branch->id);
});

it('hides other companies records under company scope', function (): void {
    $mine = skygoCompany();
    $other = Company::factory()->create();

    ApprovalRequest::factory()->create(['company_id' => $mine->id, 'action' => 'a.mine']);
    ApprovalRequest::factory()->create(['company_id' => $other->id, 'action' => 'a.other']);

    $approver = staffUser('finance', $mine);
    Sanctum::actingAs($approver);

    $response = $this->getJson('/api/v1/approvals');
    $response->assertOk()->assertJsonCount(1, 'data');
    expect($response->json('data.0.action'))->toBe('a.mine');
});

it('keeps company-wide rows visible under a branch context', function (): void {
    $company = skygoCompany();
    $branch = $company->branches()->where('code', 'JUB')->firstOrFail();

    $ctx = app(CompanyContext::class);
    $ctx->setCompanyId($company->id);
    $ctx->setBranchId($branch->id);

    ApprovalRequest::factory()->create(['company_id' => $company->id, 'branch_id' => $branch->id]);
    ApprovalRequest::factory()->create(['company_id' => $company->id, 'branch_id' => null]);
    ApprovalRequest::factory()->create([
        'company_id' => $company->id,
        'branch_id' => $company->branches()->where('code', 'HQ')->first()->id,
    ]);

    expect(ApprovalRequest::query()->count())->toBe(2); // own branch + company-wide
});
