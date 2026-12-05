<?php

it('reports dependency health on /api/v1/health', function () {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk()
        ->assertJsonStructure([
            'status',
            'checks' => ['database', 'queue', 'cache', 'storage'],
            'version',
            'time',
        ])
        ->assertJsonPath('status', 'ok');
});

it('returns a request id header', function () {
    $this->getJson('/api/v1/health')->assertHeader('X-Request-Id');
});

it('renders the error envelope for missing routes', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJsonStructure(['error' => ['code', 'message']])
        ->assertJsonPath('error.code', 'not_found');
});
