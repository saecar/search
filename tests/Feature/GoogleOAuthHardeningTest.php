<?php

use App\Models\GoogleToken;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Mockery\MockInterface;

beforeEach(function () {
    Config::set('automation.whitelist', ['dev1@example.com', 'dev2@example.com']);
});

test('redirect endpoint generates signed HMAC state and stores nonce in cache', function () {
    $user = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $this->mock(GmailService::class, function (MockInterface $mock) {
        $mock->shouldReceive('getAuthUrl')
            ->once()
            ->withArgs(function ($state) {
                $decoded = json_decode(base64_decode($state), true);

                return isset($decoded['user_id'], $decoded['nonce'], $decoded['time'], $decoded['sig']);
            })
            ->andReturn('https://accounts.google.com/o/oauth2/auth?mock=1');
    });

    $response = $this->actingAs($user)->getJson('/api/v1/automation/google/redirect');

    $response->assertOk()
        ->assertJsonStructure(['url']);
});

test('callback rejects tampered or forged state signature', function () {
    $user = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $nonce = bin2hex(random_bytes(16));
    Cache::put("oauth_state:{$nonce}", $user->id, now()->addMinutes(10));

    // Tampered signature
    $tamperedState = base64_encode(json_encode([
        'user_id' => $user->id,
        'nonce' => $nonce,
        'time' => time(),
        'sig' => 'invalid_forged_signature_hash',
    ]));

    $response = $this->getJson('/api/v1/automation/google/callback?code=mock_code&state='.urlencode($tamperedState));

    $response->assertStatus(400)
        ->assertJsonFragment(['message' => 'Tanda tangan state OAuth tidak valid (tampered).']);
});

test('callback rejects expired state older than 10 minutes', function () {
    $user = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $nonce = bin2hex(random_bytes(16));
    Cache::put("oauth_state:{$nonce}", $user->id, now()->addMinutes(10));

    // 15 minutes ago
    $oldTime = time() - 900;
    $validSigForOldTime = hash_hmac('sha256', "{$user->id}|{$nonce}|{$oldTime}", (string) config('app.key'));

    $expiredState = base64_encode(json_encode([
        'user_id' => $user->id,
        'nonce' => $nonce,
        'time' => $oldTime,
        'sig' => $validSigForOldTime,
    ]));

    $response = $this->getJson('/api/v1/automation/google/callback?code=mock_code&state='.urlencode($expiredState));

    $response->assertStatus(400)
        ->assertJsonFragment(['message' => 'State OAuth telah kedaluwarsa (>10 menit).']);
});

test('callback prevents replay attack by consuming single-use nonce', function () {
    $user = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $nonce = bin2hex(random_bytes(16));
    Cache::put("oauth_state:{$nonce}", $user->id, now()->addMinutes(10));

    $time = time();
    $sig = hash_hmac('sha256', "{$user->id}|{$nonce}|{$time}", (string) config('app.key'));

    $validState = base64_encode(json_encode([
        'user_id' => $user->id,
        'nonce' => $nonce,
        'time' => $time,
        'sig' => $sig,
    ]));

    $this->mock(GmailService::class, function (MockInterface $mock) {
        $mock->shouldReceive('handleCallback')
            ->once()
            ->with('valid_code')
            ->andReturn([
                'access_token' => 'mock_access_token',
                'refresh_token' => 'mock_refresh_token',
                'expires_at' => Carbon::now()->addHour(),
                'email' => 'google.user@example.com',
            ]);
    });

    // First request should succeed
    $res1 = $this->getJson('/api/v1/automation/google/callback?code=valid_code&state='.urlencode($validState));
    $res1->assertOk();

    // Second request with exact same state (replay) must be rejected
    $res2 = $this->getJson('/api/v1/automation/google/callback?code=valid_code&state='.urlencode($validState));
    $res2->assertStatus(400)
        ->assertJsonFragment(['message' => 'State OAuth sudah pernah digunakan atau tidak ditemukan (replay attack dicegah).']);
});

test('callback rejects linking a Google account already linked to another user', function () {
    $user1 = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $user2 = User::factory()->create([
        'email' => 'dev2@example.com',
        'email_verified_at' => now(),
    ]);

    // user1 already has linked google.taken@example.com
    GoogleToken::create([
        'user_id' => $user1->id,
        'google_email' => 'google.taken@example.com',
        'access_token' => 'token1',
        'refresh_token' => 'ref1',
        'expires_at' => now()->addHour(),
    ]);

    // user2 tries to link the same google email
    $nonce = bin2hex(random_bytes(16));
    Cache::put("oauth_state:{$nonce}", $user2->id, now()->addMinutes(10));
    $time = time();
    $sig = hash_hmac('sha256', "{$user2->id}|{$nonce}|{$time}", (string) config('app.key'));

    $state = base64_encode(json_encode([
        'user_id' => $user2->id,
        'nonce' => $nonce,
        'time' => $time,
        'sig' => $sig,
    ]));

    $this->mock(GmailService::class, function (MockInterface $mock) {
        $mock->shouldReceive('handleCallback')
            ->once()
            ->with('code_for_user2')
            ->andReturn([
                'access_token' => 'token2',
                'refresh_token' => 'ref2',
                'expires_at' => Carbon::now()->addHour(),
                'email' => 'google.taken@example.com',
            ]);
    });

    $response = $this->getJson('/api/v1/automation/google/callback?code=code_for_user2&state='.urlencode($state));

    $response->assertStatus(422)
        ->assertJsonFragment(['message' => 'Akun Google ini sudah terhubung dengan pengguna lain. 1 akun Google hanya dapat digunakan oleh 1 user.']);
});

test('disconnect revokes token and removes google token record', function () {
    $user = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $token = GoogleToken::create([
        'user_id' => $user->id,
        'google_email' => 'dev1.google@gmail.com',
        'access_token' => 'acc_123',
        'refresh_token' => 'ref_123',
        'expires_at' => now()->addHour(),
    ]);

    $this->mock(GmailService::class, function (MockInterface $mock) {
        $mock->shouldReceive('revokeToken')
            ->once()
            ->withArgs(fn ($tokenArg) => $tokenArg instanceof GoogleToken)
            ->andReturn(true);
    });

    $response = $this->actingAs($user)->deleteJson('/api/v1/automation/google/disconnect');

    $response->assertOk()
        ->assertJsonFragment(['message' => 'Akun Google berhasil diputuskan.']);

    expect(GoogleToken::where('user_id', $user->id)->exists())->toBeFalse();
});

test('callback redirects browser request to configured frontend redirect url and respects env defaults', function () {
    $envExample = file_get_contents(base_path('.env.example'));
    expect($envExample)
        ->toContain('FRONTEND_URL=http://localhost:5173')
        ->toContain('CORS_ALLOWED_ORIGINS=http://localhost:5173')
        ->toContain('GOOGLE_FRONTEND_REDIRECT=${FRONTEND_URL}/automation/gmail-connected');

    Config::set('services.google.frontend_redirect_url', 'http://localhost:5173/automation/gmail-connected');

    $user = User::factory()->create([
        'email' => 'dev1@example.com',
        'email_verified_at' => now(),
    ]);

    $nonce = bin2hex(random_bytes(16));
    Cache::put("oauth_state:{$nonce}", $user->id, now()->addMinutes(10));
    $time = time();
    $sig = hash_hmac('sha256', "{$user->id}|{$nonce}|{$time}", (string) config('app.key'));

    $validState = base64_encode(json_encode([
        'user_id' => $user->id,
        'nonce' => $nonce,
        'time' => $time,
        'sig' => $sig,
    ]));

    $this->mock(GmailService::class, function (MockInterface $mock) {
        $mock->shouldReceive('handleCallback')
            ->once()
            ->with('browser_code')
            ->andReturn([
                'access_token' => 'mock_access_token',
                'refresh_token' => 'mock_refresh_token',
                'expires_at' => Carbon::now()->addHour(),
                'email' => 'vite.user@example.com',
            ]);
    });

    $response = $this->get('/api/v1/automation/google/callback?code=browser_code&state='.urlencode($validState));

    $response->assertRedirect('http://localhost:5173/automation/gmail-connected');
});
