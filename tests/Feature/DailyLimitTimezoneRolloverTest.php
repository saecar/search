<?php

use App\Jobs\SendOutreachJob;
use App\Models\Company;
use App\Models\GoogleToken;
use App\Models\OutreachMessage;
use App\Models\Profile;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Config::set('app.timezone', 'Asia/Jakarta');
    Config::set('automation.whitelist', ['whitelist@example.com']);
    Config::set('automation.daily_limit', 25);
    Config::set('automation.mode', 'live');
    app()->detectEnvironment(fn () => 'production');
    GmailService::fake();
});

afterEach(function () {
    GmailService::stopFaking();
    app()->detectEnvironment(fn () => 'testing');
    Carbon::setTestNow(); // Reset time travel
});

test('daily quota of 25 resets on day rollover according to app timezone', function () {
    $timezone = 'Asia/Jakarta';
    Config::set('app.timezone', $timezone);

    $user = User::factory()->create(['email' => 'whitelist@example.com']);
    Storage::disk('local')->put('cv/rollover_cv.pdf', '%PDF-1.4 dummy');
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/rollover_cv.pdf',
        'cv_scan_status' => 'completed',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'test-token',
        'expires_at' => now()->addYear(),
    ]);

    // Freeze time to 23:50:00 on 2026-11-22 in Asia/Jakarta
    $day1Evening = Carbon::create(2026, 11, 22, 23, 50, 0, $timezone);
    Carbon::setTestNow($day1Evening);

    // User sends 25 emails on Day 1
    for ($i = 1; $i <= 25; $i++) {
        $c = Company::factory()->create();
        OutreachMessage::create([
            'company_id' => $c->id,
            'user_id' => $user->id,
            'subject' => "Outreach #{$i}",
            'body' => 'Body content',
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => $day1Evening->copy()->subMinutes(10),
        ]);
    }

    // 26th message queued at 23:55 on Day 1
    $company26 = Company::factory()->create();
    $message26 = OutreachMessage::create([
        'company_id' => $company26->id,
        'user_id' => $user->id,
        'subject' => 'Message 26 (Day 1 Evening)',
        'body' => 'Content 26',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    // Try sending 26th message at 23:55 Day 1 -> MUST BE BLOCKED BY DAILY QUOTA
    Carbon::setTestNow($day1Evening->copy()->addMinutes(5));
    $job1 = new SendOutreachJob($message26->id);
    app()->call([$job1, 'handle']);

    $message26->refresh();
    expect($message26->status)->toBe(OutreachMessage::STATUS_QUEUED)
        ->and($message26->sent_at)->toBeNull();

    // DAY ROLLOVER: Travel past midnight to 00:05:00 on Day 2 in Asia/Jakarta (2026-11-23)
    $day2Morning = Carbon::create(2026, 11, 23, 0, 5, 0, $timezone);
    Carbon::setTestNow($day2Morning);

    // Note: At 00:05 in Asia/Jakarta (UTC+7), UTC time is still 17:05 on the PREVIOUS day!
    // But since APP_TIMEZONE is Asia/Jakarta, it must count as Day 2!

    $job2 = new SendOutreachJob($message26->id);
    app()->call([$job2, 'handle']);

    $message26->refresh();

    // MUST BE SENT on Day 2 because daily quota has reset for the new day in APP_TIMEZONE
    expect($message26->status)->toBe(OutreachMessage::STATUS_SENT)
        ->and($message26->sent_at)->not->toBeNull()
        ->and($message26->attempts)->toBe(1);
});
