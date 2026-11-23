<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('automation.whitelist', ['whitelisted@example.com']);
});

test('self registration using whitelisted email is blocked', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Attacker User',
        'email' => 'whitelisted@example.com',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'role' => User::ROLE_PELAMAR,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email']);

    expect($response->json('errors.email.0'))->toContain('dicadangkan untuk akun sistem whitelist');
});

test('self registration only accepts pelamar or perusahaan and role is not mass assignable', function () {
    // Attempt to register with role admin
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Hacker Admin',
        'email' => 'hacker@example.com',
        'password' => 'secret1234',
        'password_confirmation' => 'secret1234',
        'role' => User::ROLE_ADMIN,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['role']);

    // Attempt mass assignment on model directly
    $user = new User([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'secret1234',
        'role' => User::ROLE_ADMIN,
    ]);

    // Role must be null or default because it is not in $fillable
    expect($user->role)->toBeNull();
});

test('admin can be created or promoted via artisan command', function () {
    $exitCode = Artisan::call('user:create-admin', [
        'email' => 'newadmin@example.com',
        '--name' => 'Super Admin',
        '--password' => 'securepass123',
    ]);

    expect($exitCode)->toBe(0);

    $admin = User::where('email', 'newadmin@example.com')->first();
    expect($admin)->not->toBeNull()
        ->and($admin->isAdmin())->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull();
});

test('whitelist user can be created and verified via artisan command', function () {
    $exitCode = Artisan::call('automation:create-user', [
        'email' => 'whitelisted@example.com',
        '--name' => 'Whitelisted Operator',
        '--password' => 'opsecret123',
    ]);

    expect($exitCode)->toBe(0);

    $user = User::where('email', 'whitelisted@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->profile)->not->toBeNull();
});

test('user:create-whitelist fills email_verified_at when creating or updating user', function () {
    Config::set('automation.whitelist', ['newwhitelisted@example.com', 'unverified@example.com']);

    // 1. Create brand new user
    $exitCode = Artisan::call('user:create-whitelist', [
        'email' => 'newwhitelisted@example.com',
        '--name' => 'Whitelisted Brand New',
        '--password' => 'secret1234',
    ]);

    expect($exitCode)->toBe(0);

    $user = User::where('email', 'newwhitelisted@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull();

    // 2. Update existing unverified user
    $unverified = User::factory()->create([
        'email' => 'unverified@example.com',
        'email_verified_at' => null,
    ]);

    $updateExit = Artisan::call('user:create-whitelist', [
        'email' => 'unverified@example.com',
        '--name' => 'Now Verified Whitelist',
        '--password' => 'newpassword123',
    ]);

    expect($updateExit)->toBe(0);
    expect($unverified->fresh()->email_verified_at)->not->toBeNull();
});

test('unverified whitelist user is blocked from automation area', function () {
    $user = User::factory()->create([
        'email' => 'whitelisted@example.com',
        'email_verified_at' => null, // Unverified
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/ping');

    $response->assertStatus(403)
        ->assertJsonPath('message', 'Akses area automation ditolak. Email Anda belum diverifikasi.');
});

test('verified whitelist user with uppercase or trimmed email can access automation area', function () {
    $user = User::factory()->create([
        'email' => 'whitelisted@example.com',
        'email_verified_at' => now(),
    ]);

    // Test case-insensitivity in whitelist check
    Config::set('automation.whitelist', ['  Whitelisted@EXAMPLE.com  ']);

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/ping');

    $response->assertStatus(200)
        ->assertJsonPath('message', 'Automation access granted.');
});

test('token is revoked upon logout', function () {
    $user = User::factory()->create(['email' => 'regular@example.com']);
    $token = $user->createToken('test_token')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/auth/logout');

    $response->assertStatus(200)
        ->assertJsonPath('message', 'Logout berhasil.');

    // Token must be deleted from personal_access_tokens
    expect($user->tokens()->count())->toBe(0);
});
