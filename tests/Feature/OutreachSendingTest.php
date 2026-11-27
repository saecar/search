<?php

use App\Jobs\SendOutreachJob;
use App\Models\Company;
use App\Models\GoogleToken;
use App\Models\OutreachMessage;
use App\Models\Profile;
use App\Models\SendLog;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Config::set('automation.whitelist', ['whitelist1@example.com', 'whitelist2@example.com']);
    Config::set('automation.mode', 'live');
    app()->detectEnvironment(fn () => 'production');
    GmailService::fake();
});

afterEach(function () {
    GmailService::stopFaking();
    app()->detectEnvironment(fn () => 'testing');
});

test('user can get google oauth redirect url and check status', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);

    // Initial status: not connected
    $statusResponse = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/google/status');

    $statusResponse->assertStatus(200)
        ->assertJsonPath('connected', false);

    // Get redirect URL
    $redirectResponse = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/google/redirect');

    $redirectResponse->assertStatus(200)
        ->assertJsonPath('url', fn ($url) => str_contains($url, 'accounts.google.com'));

    // Connect token
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'dummy-access-token',
        'refresh_token' => 'dummy-refresh-token',
        'expires_at' => now()->addHour(),
    ]);

    $statusResponse2 = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/google/status');

    $statusResponse2->assertStatus(200)
        ->assertJsonPath('connected', true);

    // Disconnect
    $disconnectResponse = $this->actingAs($user, 'sanctum')
        ->deleteJson('/api/v1/automation/google/disconnect');

    $disconnectResponse->assertStatus(200);
    expect($user->fresh()->googleToken)->toBeNull();
});

test('send outreach job successfully sends email updates status to sent and records log', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Storage::disk('local')->put('cv/test_send.pdf', '%PDF-1.4 dummy');
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/test_send.pdf',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'test-token',
        'expires_at' => now()->addHour(),
    ]);

    $company = Company::factory()->create([
        'nama' => 'PT Tujuan PKL',
        'email' => 'hrd@tujuanpkl.com',
        'status' => Company::STATUS_VERIFIED,
    ]);

    $message = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Lamaran PKL Mahasiswa IT',
        'body' => 'Yth HRD, saya bermaksud mengajukan PKL...',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    $message->refresh();

    // Verify status sent and timestamp set
    expect($message->status)->toBe(OutreachMessage::STATUS_SENT)
        ->and($message->sent_at)->not->toBeNull()
        ->and($message->attempts)->toBe(1);

    // Verify send_logs
    $this->assertDatabaseHas('send_logs', [
        'outreach_message_id' => $message->id,
        'attempt' => 1,
        'result' => 'success',
    ]);
});

test('send outreach job records failure in send_logs and marks failed on max attempts', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Storage::disk('local')->put('cv/test_fail.pdf', '%PDF-1.4 dummy');
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/test_fail.pdf',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'test-token',
        'expires_at' => now()->addHour(),
    ]);

    $company = Company::factory()->create(['email' => 'test@company.com']);

    $message = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Subjek Test',
        'body' => 'Body Test',
        'status' => OutreachMessage::STATUS_QUEUED,
        'attempts' => 2, // Already failed twice before
    ]);

    // Force Gmail fake to throw exception
    GmailService::fake(function () {
        throw new RuntimeException('Simulated Gmail API quota exceeded.');
    });

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    $message->refresh();

    expect($message->status)->toBe(OutreachMessage::STATUS_FAILED)
        ->and($message->attempts)->toBe(3)
        ->and($message->error)->toContain('Simulated Gmail API quota exceeded');

    // Exactly 1 new send_log with failed result
    $this->assertDatabaseHas('send_logs', [
        'outreach_message_id' => $message->id,
        'attempt' => 3,
        'result' => 'failed',
    ]);

    // Ensure no new duplicate outreach record was created
    expect(OutreachMessage::where('company_id', $company->id)->count())->toBe(1);
});

test('send outreach job enforces daily quota of 25 emails in app timezone', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'test-token',
        'expires_at' => now()->addHour(),
    ]);

    // Pre-create 25 messages already sent today
    for ($i = 0; $i < 25; $i++) {
        $c = Company::factory()->create();
        OutreachMessage::create([
            'company_id' => $c->id,
            'user_id' => $user->id,
            'subject' => "Outreach #{$i}",
            'body' => 'Test body',
            'status' => OutreachMessage::STATUS_SENT,
            'sent_at' => Carbon::now(config('app.timezone')),
        ]);
    }

    // 26th message queued
    $company26 = Company::factory()->create();
    $message26 = OutreachMessage::create([
        'company_id' => $company26->id,
        'user_id' => $user->id,
        'subject' => 'Message 26',
        'body' => 'Should not be sent today',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    $job = new SendOutreachJob($message26->id);
    app()->call([$job, 'handle']);

    $message26->refresh();

    // Must remain queued because quota is reached
    expect($message26->status)->toBe(OutreachMessage::STATUS_QUEUED)
        ->and($message26->attempts)->toBe(0);
});

test('artisan outreach send command dispatches queued messages', function () {
    Queue::fake();

    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'token',
        'expires_at' => now()->addHour(),
    ]);

    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);
    $message = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Queued outreach',
        'body' => 'Content',
        'status' => OutreachMessage::STATUS_QUEUED,
        'queued_at' => now(),
    ]);

    Artisan::call('outreach:send');

    Queue::assertPushed(SendOutreachJob::class);
});

test('whitelisted user can view queue status and progress', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    $company = Company::factory()->create();

    $msg = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Sent outreach',
        'body' => 'Content',
        'status' => OutreachMessage::STATUS_SENT,
        'sent_at' => now(),
    ]);

    SendLog::create([
        'outreach_message_id' => $msg->id,
        'attempt' => 1,
        'result' => 'success',
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/queue-status');

    $response->assertStatus(200)
        ->assertJsonPath('configured_mode', 'live')
        ->assertJsonPath('effective_mode', 'live')
        ->assertJsonPath('warning', null)
        ->assertJsonPath('daily_limit', 25)
        ->assertJsonPath('sent_today', 1)
        ->assertJsonPath('remaining_today', 24)
        ->assertJsonPath('simulated_total', 0)
        ->assertJsonPath('sent_total', 1)
        ->assertJsonCount(1, 'recent_logs');
});

test('queue status reports configured_mode, effective_mode, warning on mismatch, and separates simulated_total', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    $company = Company::factory()->create();

    OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Simulated outreach',
        'body' => 'Simulated content',
        'status' => OutreachMessage::STATUS_SIMULATED,
    ]);

    Config::set('automation.mode', 'live');
    app()->detectEnvironment(fn () => 'local');

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/queue-status');

    $response->assertStatus(200)
        ->assertJsonPath('configured_mode', 'live')
        ->assertJsonPath('effective_mode', 'dry_run')
        ->assertJsonPath('warning', fn ($w) => is_string($w) && str_contains($w, 'dry_run'))
        ->assertJsonPath('simulated_total', 1)
        ->assertJsonPath('sent_total', 0)
        ->assertJsonPath('sent_today', 0);
});

test('send outreach job fails safe to needs_review when cv attachment file is missing on disk', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/deleted_before_send.pdf',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'test-token',
        'expires_at' => now()->addHour(),
    ]);

    $company = Company::factory()->create(['email' => 'hrd@missingcv.com']);
    $message = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Lamaran PKL',
        'body' => 'Body Test',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    $gmailCalled = false;
    GmailService::fake(function () use (&$gmailCalled) {
        $gmailCalled = true;

        return ['message_id' => 'should-not-send'];
    });

    $job = new SendOutreachJob($message->id);
    app()->call([$job, 'handle']);

    $message->refresh();
    expect($gmailCalled)->toBeFalse()
        ->and($message->status)->toBe(OutreachMessage::STATUS_NEEDS_REVIEW)
        ->and($message->sent_at)->toBeNull()
        ->and($message->error)->toContain('lampiran CV tidak ditemukan');

    $this->assertDatabaseHas('send_logs', [
        'outreach_message_id' => $message->id,
        'attempt' => 1,
        'result' => 'needs_review',
    ]);
});

test('send outreach job fails safe to needs_review when user has no cv uploaded', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => null,
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'test-token',
        'expires_at' => now()->addHour(),
    ]);

    $company = Company::factory()->create(['email' => 'hrd@nocv.com']);
    $message = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Lamaran PKL',
        'body' => 'Body Test',
        'status' => OutreachMessage::STATUS_QUEUED,
    ]);

    $gmailCalled = false;
    GmailService::fake(function () use (&$gmailCalled) {
        $gmailCalled = true;

        return ['message_id' => 'should-not-send'];
    });

    app()->call([new SendOutreachJob($message->id), 'handle']);

    $message->refresh();
    expect($gmailCalled)->toBeFalse()
        ->and($message->status)->toBe(OutreachMessage::STATUS_NEEDS_REVIEW)
        ->and($message->sent_at)->toBeNull();
});

test('queue status returns clear counts for every status alongside simulated_total', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);

    $statusSamples = [
        OutreachMessage::STATUS_DRAFT => 1,
        OutreachMessage::STATUS_QUEUED => 2,
        OutreachMessage::STATUS_SENDING => 1,
        OutreachMessage::STATUS_SENT => 1,
        OutreachMessage::STATUS_SIMULATED => 3,
        OutreachMessage::STATUS_FAILED => 1,
        OutreachMessage::STATUS_NEEDS_REVIEW => 2,
        OutreachMessage::STATUS_INVALID => 1,
    ];

    foreach ($statusSamples as $status => $count) {
        for ($i = 0; $i < $count; $i++) {
            OutreachMessage::create([
                'company_id' => Company::factory()->create()->id,
                'user_id' => $user->id,
                'subject' => "Subject {$status} {$i}",
                'body' => 'Outreach body content.',
                'status' => $status,
                'sent_at' => $status === OutreachMessage::STATUS_SENT ? now() : null,
            ]);
        }
    }

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/queue-status');

    $response->assertStatus(200)
        ->assertJsonPath('draft_count', 1)
        ->assertJsonPath('queued_count', 2)
        ->assertJsonPath('sending_count', 1)
        ->assertJsonPath('sent_total', 1)
        ->assertJsonPath('simulated_total', 3)
        ->assertJsonPath('failed_count', 1)
        ->assertJsonPath('needs_review_count', 2)
        ->assertJsonPath('invalid_count', 1)
        ->assertJsonPath('status_counts', $statusSamples);
});

test('simulated message from dry_run can be requeued and sent after switching to allowlist or live while keeping unique constraint intact', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Storage::disk('local')->put('cv/requeue_cv.pdf', '%PDF-1.4 dummy');
    Profile::create([
        'user_id' => $user->id,
        'cv_path' => 'cv/requeue_cv.pdf',
    ]);
    GoogleToken::create([
        'user_id' => $user->id,
        'access_token' => 'test-token',
        'refresh_token' => 'test-refresh',
        'expires_at' => now()->addHour(),
        'google_email' => 'whitelist1@example.com',
    ]);

    $allowlistCompany = Company::factory()->create(['email' => 'allowlist-target@company.test']);
    $liveCompany = Company::factory()->create(['email' => 'live-target@company.test']);

    $msgAllowlist = OutreachMessage::create([
        'company_id' => $allowlistCompany->id,
        'user_id' => $user->id,
        'subject' => 'Lamaran PKL Allowlist',
        'body' => 'Body Allowlist',
        'status' => OutreachMessage::STATUS_QUEUED,
        'queued_at' => now(),
    ]);

    $msgLive = OutreachMessage::create([
        'company_id' => $liveCompany->id,
        'user_id' => $user->id,
        'subject' => 'Lamaran PKL Live',
        'body' => 'Body Live',
        'status' => OutreachMessage::STATUS_QUEUED,
        'queued_at' => now(),
    ]);

    // Step 1: Dispatch & simulate in dry_run mode (sets dispatched_at and simulated status)
    Config::set('automation.mode', 'dry_run');
    app()->detectEnvironment(fn () => 'local');

    $sentRecipients = [];
    GmailService::fake(function ($token, $to) use (&$sentRecipients) {
        $sentRecipients[] = $to;

        return ['message_id' => 'mock-sent-1', 'thread_id' => 'mock-thread-1'];
    });

    Queue::fake();
    Artisan::call('outreach:send');
    Queue::assertPushed(SendOutreachJob::class, 2);

    app()->call([new SendOutreachJob($msgAllowlist->id), 'handle']);
    app()->call([new SendOutreachJob($msgLive->id), 'handle']);

    $msgAllowlist->refresh();
    $msgLive->refresh();
    expect($sentRecipients)->toBeEmpty()
        ->and($msgAllowlist->status)->toBe(OutreachMessage::STATUS_SIMULATED)
        ->and($msgLive->status)->toBe(OutreachMessage::STATUS_SIMULATED)
        ->and($msgAllowlist->dispatched_at)->not->toBeNull()
        ->and($msgLive->dispatched_at)->not->toBeNull();

    // Control messages in locked statuses must remain untouched by requeue
    $sentControl = OutreachMessage::create([
        'company_id' => Company::factory()->create()->id,
        'user_id' => $user->id,
        'subject' => 'Sent',
        'body' => 'Sent',
        'status' => OutreachMessage::STATUS_SENT,
        'sent_at' => now(),
    ]);
    $sendingControl = OutreachMessage::create([
        'company_id' => Company::factory()->create()->id,
        'user_id' => $user->id,
        'subject' => 'Sending',
        'body' => 'Sending',
        'status' => OutreachMessage::STATUS_SENDING,
    ]);
    $needsReviewControl = OutreachMessage::create([
        'company_id' => Company::factory()->create()->id,
        'user_id' => $user->id,
        'subject' => 'Needs Review',
        'body' => 'Needs Review',
        'status' => OutreachMessage::STATUS_NEEDS_REVIEW,
    ]);

    // Step 2: Requeue simulated messages back to queued
    $exitCode = Artisan::call('outreach:requeue-simulated');
    expect($exitCode)->toBe(0);

    $msgAllowlist->refresh();
    $msgLive->refresh();
    expect($msgAllowlist->status)->toBe(OutreachMessage::STATUS_QUEUED)
        ->and($msgAllowlist->dispatched_at)->toBeNull()
        ->and($msgAllowlist->attempts)->toBe(0)
        ->and($msgLive->status)->toBe(OutreachMessage::STATUS_QUEUED)
        ->and($msgLive->dispatched_at)->toBeNull()
        ->and($sentControl->fresh()->status)->toBe(OutreachMessage::STATUS_SENT)
        ->and($sendingControl->fresh()->status)->toBe(OutreachMessage::STATUS_SENDING)
        ->and($needsReviewControl->fresh()->status)->toBe(OutreachMessage::STATUS_NEEDS_REVIEW);

    // Step 3a: Switch to allowlist -> msgAllowlist sends via Gmail mock, msgLive becomes simulated (allowlist_skipped)
    Config::set('automation.mode', 'allowlist');
    Config::set('automation.allowed_recipients', ['allowlist-target@company.test']);

    Queue::fake();
    Artisan::call('outreach:send');
    Queue::assertPushed(SendOutreachJob::class, 2);

    app()->call([new SendOutreachJob($msgAllowlist->id), 'handle']);
    app()->call([new SendOutreachJob($msgLive->id), 'handle']);

    $msgAllowlist->refresh();
    $msgLive->refresh();
    expect($sentRecipients)->toBe(['allowlist-target@company.test'])
        ->and($msgAllowlist->status)->toBe(OutreachMessage::STATUS_SENT)
        ->and($msgAllowlist->sent_at)->not->toBeNull()
        ->and($msgLive->status)->toBe(OutreachMessage::STATUS_SIMULATED)
        ->and($msgLive->sent_at)->toBeNull();

    // Step 3b: Requeue remaining simulated (allowlist_skipped) and switch to live + production -> msgLive sends
    Artisan::call('outreach:requeue-simulated');
    expect($msgLive->fresh()->status)->toBe(OutreachMessage::STATUS_QUEUED)
        ->and($msgAllowlist->fresh()->status)->toBe(OutreachMessage::STATUS_SENT);

    Config::set('automation.mode', 'live');
    app()->detectEnvironment(fn () => 'production');

    Queue::fake();
    Artisan::call('outreach:send');
    Queue::assertPushed(SendOutreachJob::class, 1);

    app()->call([new SendOutreachJob($msgLive->id), 'handle']);

    $msgLive->refresh();
    expect($sentRecipients)->toBe(['allowlist-target@company.test', 'live-target@company.test'])
        ->and($msgLive->status)->toBe(OutreachMessage::STATUS_SENT)
        ->and($msgLive->sent_at)->not->toBeNull()
        ->and(OutreachMessage::where('company_id', $allowlistCompany->id)->count())->toBe(1)
        ->and(OutreachMessage::where('company_id', $liveCompany->id)->count())->toBe(1);

    // Confirm UNIQUE(company_id) constraint remains enforced at DB level
    expect(fn () => OutreachMessage::create([
        'company_id' => $allowlistCompany->id,
        'user_id' => $user->id,
        'subject' => 'Duplicate row should fail',
        'body' => 'Duplicate body',
        'status' => OutreachMessage::STATUS_DRAFT,
    ]))->toThrow(QueryException::class);
});

test('only sent, sending, and needs_review lock draft approval while simulated, failed, and draft can be re-queued', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Profile::create([
        'user_id' => $user->id,
        'skills' => ['Laravel', 'PostgreSQL'],
    ]);
    $validBody = 'Dengan hormat, saya mengajukan permohonan magang PKL di perusahaan Bapak dan Ibu. Saya merupakan siswa jurusan Teknik Informatika yang memiliki minat besar dalam pengembangan aplikasi web dan sistem informasi. Selama masa studi, saya telah mempelajari dasar pemrograman, struktur data, basis data PostgreSQL, serta pembuatan REST API dengan Laravel yang bersih dan teruji. Saya sangat antusias untuk mengaplikasikan ilmu tersebut ke dalam proyek industri nyata bersama tim engineering perusahaan. Besar harapan saya dapat berkontribusi secara positif dan menyelesaikan program magang dengan penuh tanggung jawab.';

    foreach ([
        OutreachMessage::STATUS_SENT,
        OutreachMessage::STATUS_SENDING,
        OutreachMessage::STATUS_NEEDS_REVIEW,
    ] as $lockedStatus) {
        $lockedMsg = OutreachMessage::create([
            'company_id' => Company::factory()->create()->id,
            'user_id' => $user->id,
            'subject' => "Locked {$lockedStatus}",
            'body' => $validBody,
            'status' => $lockedStatus,
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/automation/drafts/{$lockedMsg->id}/approve")
            ->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/automation/drafts/{$lockedMsg->id}", [
                'subject' => 'Updated Subject',
                'body' => $validBody,
            ])
            ->assertStatus(422);
    }

    foreach ([
        OutreachMessage::STATUS_SIMULATED,
        OutreachMessage::STATUS_FAILED,
        OutreachMessage::STATUS_DRAFT,
    ] as $resumableStatus) {
        $resumableMsg = OutreachMessage::create([
            'company_id' => Company::factory()->create()->id,
            'user_id' => $user->id,
            'subject' => "Resumable {$resumableStatus}",
            'body' => $validBody,
            'status' => $resumableStatus,
            'dispatched_at' => now()->subHour(),
            'attempts' => 2,
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/automation/drafts/{$resumableMsg->id}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', OutreachMessage::STATUS_QUEUED);

        $fresh = $resumableMsg->fresh();
        expect($fresh->status)->toBe(OutreachMessage::STATUS_QUEUED)
            ->and($fresh->dispatched_at)->toBeNull();
    }
});
