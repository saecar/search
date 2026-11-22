<?php

use App\Jobs\GenerateDraftJob;
use App\Models\Company;
use App\Models\CompanyMatch;
use App\Models\OutreachMessage;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('automation.whitelist', ['whitelist1@example.com', 'whitelist2@example.com']);
});

test('generate draft dispatches background job', function () {
    Queue::fake();

    $user = User::factory()->create(['email' => 'whitelist1@example.com']);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/automation/drafts/generate');

    $response->assertStatus(202)
        ->assertJsonPath('message', 'Pembuatan draft AI sedang diproses di background queue.');

    Queue::assertPushed(GenerateDraftJob::class);
});

test('generate draft job strictly enforces global 1 pt = 1 pesan rule', function () {
    $userA = User::factory()->create(['name' => 'User A', 'email' => 'whitelist1@example.com']);
    $userB = User::factory()->create(['name' => 'User B', 'email' => 'whitelist2@example.com']);

    Profile::create([
        'user_id' => $userA->id,
        'jurusan' => 'Teknik Komputer',
        'skills' => ['Python', 'PostgreSQL'],
        'ringkasan' => 'Profil kandidat A',
    ]);

    Profile::create([
        'user_id' => $userB->id,
        'jurusan' => 'Sistem Informasi',
        'skills' => ['PHP', 'Laravel'],
        'ringkasan' => 'Profil kandidat B',
    ]);

    $company = Company::factory()->create([
        'nama' => 'PT Teknologi Global',
        'bidang' => 'IT Services',
        'status' => Company::STATUS_VERIFIED,
    ]);

    // User A matches and approves
    CompanyMatch::create([
        'user_id' => $userA->id,
        'company_id' => $company->id,
        'skor' => 90,
        'label' => 'cocok',
        'alasan' => 'Sangat cocok',
        'is_selected' => true,
    ]);

    // User B matches and approves same company
    CompanyMatch::create([
        'user_id' => $userB->id,
        'company_id' => $company->id,
        'skor' => 85,
        'label' => 'cocok',
        'alasan' => 'Cocok juga',
        'is_selected' => true,
    ]);

    // Mock AI draft response
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'subjek' => 'Permohonan Magang PKL - PT Teknologi Global',
                                    'isi' => 'Yth. HRD PT Teknologi Global, saya tertarik dengan bidang IT Services. '.str_repeat('kata ', 85),
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    // User A generates draft first
    $jobA = new GenerateDraftJob($userA->id);
    app()->call([$jobA, 'handle']);

    $this->assertDatabaseHas('outreach_messages', [
        'company_id' => $company->id,
        'user_id' => $userA->id,
        'status' => OutreachMessage::STATUS_DRAFT,
    ]);

    // User B now tries to generate draft for the same company -> MUST BE SKIPPED
    $jobB = new GenerateDraftJob($userB->id);
    app()->call([$jobB, 'handle']);

    // Total outreach messages for this company remains exactly 1, owned by User A
    expect(OutreachMessage::where('company_id', $company->id)->count())->toBe(1)
        ->and(OutreachMessage::where('company_id', $company->id)->first()->user_id)->toBe($userA->id);
});

test('user can update and approve draft into queued status', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    $validBody = 'Dengan hormat, saya mengajukan permohonan magang PKL di perusahaan Bapak dan Ibu. Saya merupakan siswa jurusan Teknik Informatika yang memiliki minat besar dalam pengembangan aplikasi web dan sistem informasi. Selama masa studi, saya telah mempelajari dasar-dasar pemrograman, struktur data, serta pembuatan antarmuka pengguna yang bersih dan mudah digunakan. Saya sangat antusias untuk mengaplikasikan ilmu teoritis yang telah saya dapatkan ke dalam proyek industri nyata di bawah bimbingan para profesional di tim perusahaan ini. Besar harapan saya agar dapat diberikan kesempatan untuk berkontribusi secara positif, belajar hal-hal baru, dan menyelesaikan tugas-tugas magang dengan disiplin dan penuh tanggung jawab selama periode PKL berlangsung. Terima kasih atas perhatian dan kesempatan yang diberikan.';

    $draft = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Draft Subjek Asli',
        'body' => $validBody,
        'status' => OutreachMessage::STATUS_DRAFT,
    ]);

    // Edit draft
    $editResponse = $this->actingAs($user, 'sanctum')
        ->putJson("/api/v1/automation/drafts/{$draft->id}", [
            'subject' => 'Subjek yang Diperbaiki',
            'body' => $validBody,
        ]);

    $editResponse->assertStatus(200)
        ->assertJsonPath('data.subject', 'Subjek yang Diperbaiki');

    // Approve draft
    $approveResponse = $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/automation/drafts/{$draft->id}/approve");

    $approveResponse->assertStatus(200)
        ->assertJsonPath('data.status', 'queued')
        ->assertJsonPath('data.queued_at', fn ($val) => ! empty($val));

    $draft->refresh();
    expect($draft->status)->toBe(OutreachMessage::STATUS_QUEUED)
        ->and($draft->queued_at)->not->toBeNull();
});

test('sent outreach message is strictly read-only', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    $sentMessage = OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $user->id,
        'subject' => 'Pesan Terkirim',
        'body' => 'Pesan sudah terkirim.',
        'status' => OutreachMessage::STATUS_SENT,
        'sent_at' => now(),
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->putJson("/api/v1/automation/drafts/{$sentMessage->id}", [
            'subject' => 'Coba ubah pesan terkirim',
            'body' => 'Isi baru',
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Pesan outreach yang sudah terkirim (sent) bersifat read-only dan tidak dapat diubah.');
});
