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
});
