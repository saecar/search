<?php

use App\Models\Company;
use App\Models\OutreachMessage;
use App\Models\SendLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

test('cleanup stuck outreach command moves messages sending >15m to needs_review and logs warning', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);
    $company = Company::factory()->create();

    // Message 1: stuck in sending for 20 minutes
    $stuckMsg = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'subject' => 'Stuck Subject',
        'body' => 'Stuck Body',
        'status' => OutreachMessage::STATUS_SENDING,
        'attempts' => 1,
    ]);
    // Force updated_at to 20 minutes ago
    $stuckMsg->updated_at = Carbon::now()->subMinutes(20);
    $stuckMsg->saveQuietly();

    // Message 2: recently sending for only 5 minutes
    $company2 = Company::factory()->create();
    $recentMsg = OutreachMessage::create([
        'user_id' => $user->id,
        'company_id' => $company2->id,
        'subject' => 'Recent Subject',
        'body' => 'Recent Body',
        'status' => OutreachMessage::STATUS_SENDING,
        'attempts' => 1,
    ]);
    $recentMsg->updated_at = Carbon::now()->subMinutes(5);
    $recentMsg->saveQuietly();

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(function ($msg) use ($stuckMsg) {
            return str_contains($msg, (string) $stuckMsg->id) && str_contains($msg, 'needs_review');
        });

    $exitCode = Artisan::call('outreach:cleanup-stuck');

    expect($exitCode)->toBe(0);

    // Assert stuck message was moved to needs_review
    $freshStuck = $stuckMsg->fresh();
    expect($freshStuck->status)->toBe(OutreachMessage::STATUS_NEEDS_REVIEW)
        ->and($freshStuck->error)->toContain('needs_review untuk verifikasi manual');

    // Assert SendLog was recorded
    expect(SendLog::where('outreach_message_id', $stuckMsg->id)->first()->result)->toBe('needs_review');

    // Assert recent message remains in sending
    $freshRecent = $recentMsg->fresh();
    expect($freshRecent->status)->toBe(OutreachMessage::STATUS_SENDING);
});
