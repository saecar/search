<?php

use App\Jobs\SendOutreachJob;
use App\Models\Company;
use App\Models\GoogleToken;
use App\Models\OutreachMessage;
use App\Models\SendLog;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('automation.whitelist', ['whitelist@example.com']);
    Config::set('app.timezone', 'Asia/Jakarta');
});

test('mode dry_run never calls gmail api and simulates successful sent status', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'real-like-access-token',
        'refresh_token' => 'real-like-refresh-token',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);
    $company = Company::factory()->create(['email' => 'company@target.com']);

    $message = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'subject' => 'Subject Dry Run',
        'body' => 'Body Dry Run',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    Config::set('automation.mode', 'dry_run');

    $gmailCalled = false;
    GmailService::fake(function () use (&$gmailCalled) {
        $gmailCalled = true;

        return ['message_id' => 'dry-msg-1', 'thread_id' => 'dry-th-1'];
    });

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    expect($gmailCalled)->toBeFalse();
    expect($message->fresh()->status)->toBe(OutreachMessage::STATUS_SENT);

    $log = SendLog::where('outreach_message_id', $message->id)->first();
    expect($log->result)->toBe('dry_run');

    GmailService::stopFaking();
});

test('mode allowlist permits sending in local/staging/production only when recipient is in allowlist', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'real-like-access-token',
        'refresh_token' => 'real-like-refresh-token',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);

    $allowedCompany = Company::factory()->create(['email' => 'allowed.recipient@example.com']);
    $blockedCompany = Company::factory()->create(['email' => 'unauthorized.recipient@example.com']);

    $msgAllowed = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $allowedCompany->id,
        'subject' => 'Subject Allowed',
        'body' => 'Body Allowed',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    $msgBlocked = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $blockedCompany->id,
        'subject' => 'Subject Blocked',
        'body' => 'Body Blocked',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    Config::set('automation.mode', 'allowlist');
    Config::set('automation.allowed_recipients', ['allowed.recipient@example.com']);

    $sentRecipients = [];
    GmailService::fake(function ($token, $to) use (&$sentRecipients) {
        $sentRecipients[] = $to;

        return ['message_id' => 'real-id-1', 'thread_id' => 'thread-1'];
    });

    // Test in local environment
    app()->detectEnvironment(fn () => 'local');

    // 1. Dispatch allowed message -> should call Gmail
    app()->call([new SendOutreachJob($msgAllowed->id), 'handle']);

    // 2. Dispatch blocked message -> should NOT call Gmail, skip with allowlist_skipped
    app()->call([new SendOutreachJob($msgBlocked->id), 'handle']);

    expect($sentRecipients)->toBe(['allowed.recipient@example.com']);
    expect(SendLog::where('outreach_message_id', $msgAllowed->id)->first()->result)->toBe('success');
    expect(SendLog::where('outreach_message_id', $msgBlocked->id)->first()->result)->toBe('allowlist_skipped');

    GmailService::stopFaking();
    app()->detectEnvironment(fn () => 'testing');
});

test('mode live is blocked in non-production environments and falls back safely to simulation', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'real-like-token',
        'refresh_token' => 'real-like-refresh',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);
    $company = Company::factory()->create(['email' => 'any@target.com']);

    $message = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'subject' => 'Subject Live Guard',
        'body' => 'Body Live Guard',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    Config::set('automation.mode', 'live');
    // Ensure environment is local
    app()->detectEnvironment(fn () => 'local');

    $gmailCalled = false;
    GmailService::fake(function () use (&$gmailCalled) {
        $gmailCalled = true;

        return ['message_id' => '1', 'thread_id' => '1'];
    });

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    expect($gmailCalled)->toBeFalse();
    expect($message->fresh()->status)->toBe(OutreachMessage::STATUS_SENT);

    $log = SendLog::where('outreach_message_id', $message->id)->first();
    expect($log->result)->toBe('dry_run_safety_fallback');

    GmailService::stopFaking();
    app()->detectEnvironment(fn () => 'testing');
});

test('mode live executes gmail call when APP_ENV is production and OUTREACH_MODE is live', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'prod-real-token',
        'refresh_token' => 'prod-real-refresh',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);
    $company = Company::factory()->create(['email' => 'target.production@example.com']);

    $message = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'subject' => 'Production Subject',
        'body' => 'Production Body',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    Config::set('automation.mode', 'live');
    app()->detectEnvironment(fn () => 'production');

    $gmailCalled = false;
    GmailService::fake(function () use (&$gmailCalled) {
        $gmailCalled = true;

        return ['message_id' => 'prod-msg-1', 'thread_id' => 'prod-thread-1'];
    });

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    expect($gmailCalled)->toBeTrue();
    expect($message->fresh()->status)->toBe(OutreachMessage::STATUS_SENT);
    expect(SendLog::where('outreach_message_id', $message->id)->first()->result)->toBe('success');

    GmailService::stopFaking();
    app()->detectEnvironment(fn () => 'testing');
});

test('gmail service safety guard simulates mock when using mock credentials or testing env', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    $mockToken = GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'fake-access-token',
        'refresh_token' => 'fake-refresh-token',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);

    // Instantiate real GmailService with fake-client-id
    $service = new GmailService(
        clientId: 'fake-client-id',
        clientSecret: 'fake-client-secret',
        redirectUri: 'http://localhost:8000/callback'
    );

    // Call sendOutreach without fake sender registered
    $result = $service->sendOutreach(
        token: $mockToken,
        toEmail: 'test@destination.com',
        subject: 'Mock Subject',
        body: 'Mock Body'
    );

    expect($result)->toBeArray()
        ->and($result['message_id'])->toContain('mock-outreach-msg-');
});
