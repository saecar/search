<?php

use App\Jobs\SendOutreachJob;
use App\Models\Company;
use App\Models\GoogleToken;
use App\Models\OutreachMessage;
use App\Models\Profile;
use App\Models\SendLog;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Config::set('automation.whitelist', ['whitelist@example.com']);
    Config::set('app.timezone', 'Asia/Jakarta');
});

test('send outreach job atomically claims queued message and skips if already claimed', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'fake-access',
        'refresh_token' => 'fake-refresh',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);
    $company = Company::factory()->create(['email' => 'pt@example.com']);

    $message = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'subject' => 'Subject',
        'body' => 'Body',
        'status' => OutreachMessage::STATUS_SENDING, // Already sending
    ]);

    $called = false;
    GmailService::fake(function () use (&$called) {
        $called = true;

        return ['message_id' => '1'];
    });

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    // Since status was already 'sending', atomic claim failed and job skipped
    expect($called)->toBeFalse()
        ->and(SendLog::count())->toBe(0);

    GmailService::stopFaking();
});

test('ambiguous timeout marks outreach message as needs_review without auto retry', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    Storage::disk('local')->put('cv/test_timeout.pdf', '%PDF-1.4 dummy');
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/test_timeout.pdf',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'fake-access',
        'refresh_token' => 'fake-refresh',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);
    $company = Company::factory()->create(['email' => 'pt@example.com']);

    $message = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'subject' => 'Subject',
        'body' => 'Body',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    Config::set('automation.mode', 'live');
    // Force production environment in test container to test live branch
    app()->detectEnvironment(fn () => 'production');

    GmailService::fake(function () {
        throw new RuntimeException('cURL error 28: Operation timed out after 30000 milliseconds');
    });

    Queue::fake();

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    $fresh = $message->fresh();
    expect($fresh->status)->toBe(OutreachMessage::STATUS_NEEDS_REVIEW)
        ->and($fresh->error)->toContain('Memerlukan review manual')
        ->and(SendLog::where('outreach_message_id', $message->id)->first()->result)->toBe('needs_review');

    // Assert NO re-dispatch on timeout
    Queue::assertNothingPushed();

    GmailService::stopFaking();
    app()->detectEnvironment(fn () => 'testing');
});

test('repeated outreach:send command is idempotent and respects daily quota', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'fake-access',
        'refresh_token' => 'fake-refresh',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);

    $companies = Company::factory()->count(5)->create();
    foreach ($companies as $c) {
        OutreachMessage::create([
            'user_id' => $user->id,
            'company_id' => $c->id,
            'subject' => 'Subjek',
            'body' => 'Isi',
            'status' => OutreachMessage::STATUS_QUEUED,
            'queued_at' => now(),
        ]);
    }

    Queue::fake();

    // Run 1: dispatches 5 messages and sets dispatched_at
    Artisan::call('outreach:send');
    Queue::assertPushed(SendOutreachJob::class, 5);

    // Run 2: immediately afterwards, must dispatch 0 duplicate messages
    Queue::fake();
    Artisan::call('outreach:send');
    Queue::assertNothingPushed();

    // Verify all 5 have dispatched_at set
    expect(OutreachMessage::whereNotNull('dispatched_at')->count())->toBe(5);
});

test('outreach mode dry_run simulates sending without contacting gmail api', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    Storage::disk('local')->put('cv/test_dry.pdf', '%PDF-1.4 dummy');
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/test_dry.pdf',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'fake-access',
        'refresh_token' => 'fake-refresh',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);
    $company = Company::factory()->create(['email' => 'pt@example.com']);

    $message = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'subject' => 'Subject',
        'body' => 'Body',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    Config::set('automation.mode', 'dry_run');

    $called = false;
    GmailService::fake(function () use (&$called) {
        $called = true;

        return ['message_id' => '1'];
    });

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    $fresh = $message->fresh();
    expect($called)->toBeFalse()
        ->and($fresh->status)->toBe(OutreachMessage::STATUS_SIMULATED)
        ->and($fresh->sent_at)->toBeNull()
        ->and(SendLog::where('outreach_message_id', $message->id)->first()->result)->toBe('dry_run');

    GmailService::stopFaking();
});

test('outreach mode allowlist only sends to allowed recipients', function () {
    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    Storage::disk('local')->put('cv/test_allowlist.pdf', '%PDF-1.4 dummy');
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/test_allowlist.pdf',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'fake-access',
        'refresh_token' => 'fake-refresh',
        'expires_at' => now()->addHour(),
        'email' => 'whitelist@example.com',
    ]);

    $cAllowed = Company::factory()->create(['email' => 'allowed@company.com']);
    $cBlocked = Company::factory()->create(['email' => 'blocked@company.com']);

    $msgAllowed = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $cAllowed->id,
        'subject' => 'Subject',
        'body' => 'Body',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    $msgBlocked = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $cBlocked->id,
        'subject' => 'Subject',
        'body' => 'Body',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    Config::set('automation.mode', 'allowlist');
    Config::set('automation.allowed_recipients', ['allowed@company.com']);

    $sentEmails = [];
    GmailService::fake(function ($token, $to) use (&$sentEmails) {
        $sentEmails[] = $to;

        return ['message_id' => '1'];
    });

    // Handle allowed
    app()->detectEnvironment(fn () => 'production');
    app()->call([new SendOutreachJob($msgAllowed->id), 'handle']);

    // Handle blocked
    app()->call([new SendOutreachJob($msgBlocked->id), 'handle']);

    expect($sentEmails)->toBe(['allowed@company.com'])
        ->and(SendLog::where('outreach_message_id', $msgBlocked->id)->first()->result)->toBe('allowlist_skipped')
        ->and(SendLog::where('outreach_message_id', $msgAllowed->id)->first()->result)->toBe('success');

    GmailService::stopFaking();
    app()->detectEnvironment(fn () => 'testing');
});
