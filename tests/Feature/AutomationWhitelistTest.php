<?php

use App\Models\User;

test('unauthenticated request to automation area returns 401', function () {
    $response = $this->getJson('/api/v1/automation/ping');

    $response->assertUnauthorized();
});

test('non-whitelisted user receives 403 on automation routes', function () {
    config()->set('automation.whitelist', ['whitelist1@example.com', 'whitelist2@example.com']);

    $user = User::factory()->create([
        'email' => 'intruder@example.com',
    ]);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/automation/ping');

    $response->assertForbidden()
        ->assertJson(['message' => 'Akses area automation ditolak. Akun Anda tidak terdaftar dalam whitelist.']);
});

test('whitelisted user can successfully access automation routes', function () {
    config()->set('automation.whitelist', ['whitelist1@example.com', 'whitelist2@example.com']);

    $user = User::factory()->create([
        'email' => 'whitelist1@example.com',
    ]);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/automation/ping');

    $response->assertOk()
        ->assertJson([
            'message' => 'Automation access granted.',
            'user' => 'whitelist1@example.com',
        ]);
});
