<?php

use App\Models\User;
use Illuminate\Support\Facades\Config;

test('pelamar can register successfully and gets an access token and profile', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Budi Pelamar',
        'email' => 'budi@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => User::ROLE_PELAMAR,
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'message',
            'access_token',
            'token_type',
            'user' => ['id', 'name', 'email', 'role', 'profile'],
        ]);

    $this->assertDatabaseHas('users', [
        'email' => 'budi@example.com',
        'role' => User::ROLE_PELAMAR,
    ]);

    $user = User::where('email', 'budi@example.com')->first();
    expect($user->profile)->not->toBeNull();
});

test('perusahaan can register successfully and gets a pending company record', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'PT Maju Bersama',
        'email' => 'hrd@majubersama.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => User::ROLE_PERUSAHAAN,
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'message',
            'access_token',
            'token_type',
            'user' => ['id', 'name', 'email', 'role', 'company'],
        ]);

    $this->assertDatabaseHas('companies', [
        'email' => 'hrd@majubersama.com',
        'status' => 'pending',
    ]);
});

test('user can login with valid credentials', function () {
    $user = User::factory()->create([
        'email' => 'user@example.com',
        'password' => bcrypt('secret123'),
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'user@example.com',
        'password' => 'secret123',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'message',
            'access_token',
            'token_type',
            'user',
        ]);
});

test('login fails with invalid credentials', function () {
    User::factory()->create([
        'email' => 'user@example.com',
        'password' => bcrypt('secret123'),
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'user@example.com',
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

test('authenticated user can access /api/v1/me', function () {
    $user = User::factory()->pelamar()->create();

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me');

    $response->assertOk()
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonPath('can_access_automation', false)
        ->assertJsonPath('user.can_access_automation', false);
});

test('/api/v1/me returns can_access_automation true only for verified whitelisted user', function () {
    Config::set('automation.whitelist', ['op1@example.com']);

    $unverifiedWhitelist = User::factory()->pelamar()->create([
        'email' => 'op1@example.com',
        'email_verified_at' => null,
    ]);

    $this->actingAs($unverifiedWhitelist, 'sanctum')
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('can_access_automation', false)
        ->assertJsonPath('user.can_access_automation', false);

    $unverifiedWhitelist->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($unverifiedWhitelist->fresh(), 'sanctum')
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('can_access_automation', true)
        ->assertJsonPath('user.can_access_automation', true);

    $regularVerified = User::factory()->pelamar()->create([
        'email' => 'regular@example.com',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($regularVerified, 'sanctum')
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('can_access_automation', false)
        ->assertJsonPath('user.can_access_automation', false);
});

test('user can logout and token is deleted', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test_token')->plainTextToken;

    $response = $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/auth/logout');

    $response->assertOk()
        ->assertJson(['message' => 'Logout berhasil.']);

    expect($user->tokens()->count())->toBe(0);
});
