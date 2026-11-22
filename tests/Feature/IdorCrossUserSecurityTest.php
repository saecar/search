<?php

use App\Models\Company;
use App\Models\CompanyMatch;
use App\Models\GoogleToken;
use App\Models\ImportBatch;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\OutreachMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('automation.whitelist', ['user_a@example.com', 'user_b@example.com']);
});

test('idor cross-user: user B cannot view, edit, or approve draft owned by user A', function () {
    $userA = User::factory()->create([
        'email' => 'user_a@example.com',
        'email_verified_at' => now(),
    ]);

    $userB = User::factory()->create([
        'email' => 'user_b@example.com',
        'email_verified_at' => now(),
    ]);

    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    $draftA = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $userA->id,
        'subject' => 'Draft Milik User A',
        'body' => str_repeat('kata ', 90),
        'status' => OutreachMessage::STATUS_DRAFT,
    ]);

    // User B tries to view User A's draft -> 404 / 403
    $this->actingAs($userB, 'sanctum')
        ->getJson("/api/v1/automation/drafts/{$draftA->id}")
        ->assertStatus(404);

    // User B tries to edit User A's draft -> 404 / 403
    $this->actingAs($userB, 'sanctum')
        ->putJson("/api/v1/automation/drafts/{$draftA->id}", [
            'subject' => 'Hacked by User B',
            'body' => str_repeat('kata ', 90),
        ])
        ->assertStatus(404);

    // User B tries to approve User A's draft -> 404 / 403
    $this->actingAs($userB, 'sanctum')
        ->postJson("/api/v1/automation/drafts/{$draftA->id}/approve")
        ->assertStatus(404);

    $draftA->refresh();
    expect($draftA->subject)->toBe('Draft Milik User A')
        ->and($draftA->status)->toBe(OutreachMessage::STATUS_DRAFT);
});

test('idor cross-user: user B cannot view import batch owned by user A', function () {
    $userA = User::factory()->create([
        'email' => 'user_a@example.com',
        'email_verified_at' => now(),
    ]);

    $userB = User::factory()->create([
        'email' => 'user_b@example.com',
        'email_verified_at' => now(),
    ]);

    $batchA = ImportBatch::create([
        'user_id' => $userA->id,
        'filename' => 'companies_user_a.csv',
        'status' => ImportBatch::STATUS_COMPLETED,
    ]);

    $this->actingAs($userB, 'sanctum')
        ->getJson("/api/v1/automation/imports/{$batchA->id}")
        ->assertStatus(404);
});

test('idor cross-user: user B cannot view or override company match owned by user A', function () {
    $userA = User::factory()->create([
        'email' => 'user_a@example.com',
        'email_verified_at' => now(),
    ]);

    $userB = User::factory()->create([
        'email' => 'user_b@example.com',
        'email_verified_at' => now(),
    ]);

    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    $matchA = CompanyMatch::create([
        'user_id' => $userA->id,
        'company_id' => $company->id,
        'skor' => 90,
        'label' => 'cocok',
        'alasan' => 'Match untuk user A',
    ]);

    // User B tries to view match of User A
    $this->actingAs($userB, 'sanctum')
        ->getJson("/api/v1/automation/matches/{$matchA->id}")
        ->assertStatus(404);

    // User B tries to override match of User A
    $this->actingAs($userB, 'sanctum')
        ->patchJson("/api/v1/automation/matches/{$matchA->id}", [
            'label_override' => 'tidak_cocok',
        ])
        ->assertStatus(404);

    $matchA->refresh();
    expect($matchA->label_override)->toBeNull();
});

test('idor cross-user: user B cannot disconnect or see OAuth token status of user A', function () {
    $userA = User::factory()->create([
        'email' => 'user_a@example.com',
        'email_verified_at' => now(),
    ]);

    $userB = User::factory()->create([
        'email' => 'user_b@example.com',
        'email_verified_at' => now(),
    ]);

    GoogleToken::create([
        'user_id' => $userA->id,
        'google_email' => 'gmail_a@gmail.com',
        'access_token' => 'token_a',
        'refresh_token' => 'ref_a',
        'expires_at' => now()->addHour(),
    ]);

    // User B checks status -> sees not connected (false)
    $res = $this->actingAs($userB, 'sanctum')
        ->getJson('/api/v1/automation/google/status');
    $res->assertOk()
        ->assertJsonFragment(['connected' => false]);

    // User B disconnects -> user A's token remains intact
    $this->actingAs($userB, 'sanctum')
        ->deleteJson('/api/v1/automation/google/disconnect')
        ->assertOk();

    expect(GoogleToken::where('user_id', $userA->id)->exists())->toBeTrue();
});

test('idor cross-user: pelamar B cannot view job application submitted by pelamar A', function () {
    $pelamarA = User::factory()->create([
        'role' => User::ROLE_PELAMAR,
        'email' => 'pelamar_a@example.com',
        'email_verified_at' => now(),
    ]);

    $pelamarB = User::factory()->create([
        'role' => User::ROLE_PELAMAR,
        'email' => 'pelamar_b@example.com',
        'email_verified_at' => now(),
    ]);

    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);
    $jobOpening = JobOpening::create([
        'company_id' => $company->id,
        'judul' => 'Magang Frontend Web Developer',
        'posisi' => 'Frontend Developer',
        'jurusan' => 'RPL',
        'status' => 'open',
    ]);

    $appA = JobApplication::create([
        'job_opening_id' => $jobOpening->id,
        'user_id' => $pelamarA->id,
        'cv_path' => 'cv/pelamar_a.pdf',
        'status' => 'pending',
    ]);

    // Pelamar B listing applications should not see Pelamar A's application
    $response = $this->actingAs($pelamarB, 'sanctum')
        ->getJson('/api/v1/job-applications');

    $response->assertOk()
        ->assertJsonMissing(['id' => $appA->id]);
});
