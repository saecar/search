<?php

test('api documentation ui and json schema are accessible', function () {
    $uiResponse = $this->get('/docs/api');
    $uiResponse->assertStatus(200);

    $jsonResponse = $this->getJson('/docs/api.json');
    $jsonResponse->assertStatus(200)
        ->assertJsonStructure([
            'openapi',
            'info' => ['title', 'version'],
            'paths',
        ]);

    $doc = $jsonResponse->json();
    expect($doc['components']['schemas']['UserResource']['properties']['can_access_automation']['type'] ?? null)
        ->toBe('boolean')
        ->and($doc['paths']['/v1/me']['get']['responses']['200']['content']['application/json']['schema']['properties']['can_access_automation']['type'] ?? null)
        ->toBe('boolean');
});
