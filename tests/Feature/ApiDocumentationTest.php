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
    $queueStatusGet = $doc['paths']['/v1/automation/queue-status']['get'] ?? [];
    $queueStatusProps = $queueStatusGet['responses']['200']['content']['application/json']['schema']['properties'] ?? [];

    expect($doc['components']['schemas']['UserResource']['properties']['can_access_automation']['type'] ?? null)
        ->toBe('boolean')
        ->and($doc['paths']['/v1/me']['get']['responses']['200']['content']['application/json']['schema']['properties']['can_access_automation']['type'] ?? null)
        ->toBe('boolean')
        ->and($queueStatusGet['description'] ?? '')->toContain('simulated')
        ->and($queueStatusProps['simulated_total']['description'] ?? '')->toContain('simulated')
        ->and(array_keys($queueStatusProps['status_counts']['properties'] ?? []))->toBe([
            'draft',
            'queued',
            'sending',
            'sent',
            'simulated',
            'failed',
            'needs_review',
            'invalid',
        ])
        ->and($queueStatusProps['status_counts']['properties']['simulated']['description'] ?? '')->toContain('simulated')
        ->and($doc['components']['schemas']['OutreachMessageResource']['properties']['status']['description'] ?? '')->toContain('simulated');
});
