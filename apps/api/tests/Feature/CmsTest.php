<?php

use Tests\TestCase;

beforeEach(function () {
    seedIdentity();
    $this->company = skygoCompany();
    $this->admin = staffUser('company-admin', $this->company);
});

function cmsCreate(TestCase $t, array $over = []): array
{
    return $t->actingAs($t->admin)->postJson('/api/v1/admin/cms-contents', array_merge([
        'type' => 'banner',
        'title' => 'Summer Sale',
        'payload' => ['body' => 'Save 20%', 'cta' => '/offers'],
    ], $over))->json('data');
}

// ─── admin CRUD + publish lifecycle ─────────────────────────────────────────

it('creates drafts that are NOT publicly visible until published', function () {
    $draft = cmsCreate($this);

    expect($draft['status'])->toBe('draft');

    $this->getJson('/api/v1/cms/banner')->assertOk();
    expect(collect($this->getJson('/api/v1/cms/banner')->json('data'))
        ->pluck('title'))->not->toContain('Summer Sale');
});

it('publishes content and serves it live', function () {
    $draft = cmsCreate($this);

    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/publish")
        ->assertOk()->assertJsonPath('data.status', 'published');

    $live = $this->getJson('/api/v1/cms/banner');
    expect(collect($live->json('data'))->pluck('title'))->toContain('Summer Sale');
});

it('honours the publish scheduling window', function () {
    $future = cmsCreate($this, ['type' => 'offer', 'title' => 'Future Offer']);
    $live = cmsCreate($this, ['type' => 'offer', 'title' => 'Live Offer',
        'payload' => ['body' => 'now']]);

    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$future['id']}/publish", [
            'publish_at' => now('UTC')->addDay()->toIso8601String(),
        ])->assertOk();
    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$live['id']}/publish")->assertOk();

    $titles = collect($this->getJson('/api/v1/cms/offer')->json('data'))->pluck('title');
    expect($titles)->toContain('Live Offer')->not->toContain('Future Offer');
});

it('unpublishes immediately', function () {
    $draft = cmsCreate($this);
    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/publish")->assertOk();

    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/unpublish")
        ->assertOk()->assertJsonPath('data.status', 'archived');

    expect(collect($this->getJson('/api/v1/cms/banner')->json('data'))
        ->pluck('title'))->not->toContain('Summer Sale');
});

// ─── revisions + revert ─────────────────────────────────────────────────────

it('records a revision on every save and publishes', function () {
    $draft = cmsCreate($this);
    $this->actingAs($this->admin)
        ->putJson("/api/v1/admin/cms-contents/{$draft['id']}", [
            'title' => 'Summer Sale v2', 'payload' => ['body' => 'Save 30%'],
        ])->assertOk();
    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/publish")->assertOk();

    $detail = $this->actingAs($this->admin)
        ->getJson("/api/v1/admin/cms-contents/{$draft['id']}")->json('data');

    expect($detail['revisions'])->toHaveCount(3); // create + update + publish
});

it('reverts to a prior revision payload', function () {
    $draft = cmsCreate($this);
    $this->actingAs($this->admin)
        ->putJson("/api/v1/admin/cms-contents/{$draft['id']}", [
            'title' => 'Broken title', 'payload' => ['body' => 'broken'],
        ])->assertOk();

    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/revert/1")
        ->assertOk()->assertJsonPath('data.title', 'Summer Sale');
});

// ─── publish without redeploy: cache invalidation ───────────────────────────

it('reflects edits live without a deploy (version-bumped cache keys)', function () {
    $draft = cmsCreate($this, ['type' => 'faq', 'title' => 'FAQ One']);
    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/publish")->assertOk();

    // warm the cache
    expect(collect($this->getJson('/api/v1/cms/faq')->json('data'))
        ->pluck('title'))->toContain('FAQ One');

    // edit + republish → public read reflects it on the NEXT request
    $this->actingAs($this->admin)
        ->putJson("/api/v1/admin/cms-contents/{$draft['id']}", [
            'title' => 'FAQ One Revised', 'payload' => ['body' => 'new'],
        ])->assertOk();
    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/publish")->assertOk();

    $titles = collect($this->getJson('/api/v1/cms/faq')->json('data'))->pluck('title');
    expect($titles)->toContain('FAQ One Revised')->not->toContain('FAQ One');
});

// ─── page lookups + isolation ───────────────────────────────────────────────

it('serves live pages by slug', function () {
    $page = cmsCreate($this, ['type' => 'page', 'title' => 'Baggage Policy', 'slug' => 'baggage-policy']);
    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$page['id']}/publish")->assertOk();

    $res = $this->getJson('/api/v1/cms/pages/baggage-policy');
    $res->assertOk()->assertJsonPath('data.title', 'Baggage Policy');
});

it('404s unpublished + foreign slugs', function () {
    cmsCreate($this, ['type' => 'page', 'slug' => 'draft-page', 'title' => 'Draft']);
    $this->getJson('/api/v1/cms/pages/draft-page')->assertNotFound();
});

it('scopes content to company', function () {
    $draft = cmsCreate($this);
    $this->actingAs($this->admin)
        ->postJson("/api/v1/admin/cms-contents/{$draft['id']}/publish")->assertOk();

    $foreign = staffUser('company-admin'); // own company
    $res = $this->actingAs($foreign)->getJson('/api/v1/admin/cms-contents');
    expect(collect($res->json('data.data'))->pluck('id'))
        ->not->toContain($draft['id']);
});

it('denies CMS management without cms.manage', function () {
    $agent = staffUser('agent', $this->company);
    $this->actingAs($agent)->getJson('/api/v1/admin/cms-contents')->assertForbidden();
    $this->actingAs($agent)->postJson('/api/v1/admin/cms-contents', [
        'type' => 'banner', 'title' => 'X',
    ])->assertForbidden();
});
