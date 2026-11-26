<?php

use App\Jobs\ScanCvJob;
use App\Models\Company;
use App\Models\OutreachMessage;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('pelamar can upload cv and dispatch scan job', function () {
    Queue::fake();
    Storage::fake('local');

    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);

    $pdf = UploadedFile::fake()->createWithContent('curriculum_vitae.pdf', "%PDF-1.5\nDummy PDF content\n%%EOF");

    $response = $this->actingAs($pelamar, 'sanctum')
        ->postJson('/api/v1/cv/scan', [
            'cv' => $pdf,
            'consent' => true,
        ]);

    $response->assertStatus(202)
        ->assertJson([
            'status' => 'pending',
            'message' => 'CV berhasil diunggah dan sedang diproses oleh AI.',
        ]);

    Queue::assertPushed(ScanCvJob::class);

    $profile = $pelamar->fresh()->profile;
    expect($profile)->not->toBeNull()
        ->and($profile->cv_scan_status)->toBe('pending')
        ->and($profile->cv_path)->not->toBeNull();

    Storage::disk('local')->assertExists($profile->cv_path);
});

test('non-pelamar or unauthenticated cannot scan cv', function () {
    $guestResponse = $this->postJson('/api/v1/cv/scan', []);
    $guestResponse->assertStatus(401);

    $perusahaan = User::factory()->create(['role' => User::ROLE_PERUSAHAAN]);
    $perusahaanResponse = $this->actingAs($perusahaan, 'sanctum')
        ->postJson('/api/v1/cv/scan', []);
    $perusahaanResponse->assertStatus(403);
});

test('scan cv job executes ai extraction and updates profile', function () {
    Storage::fake('local');

    $pelamar = User::factory()->create([
        'name' => '',
        'role' => User::ROLE_PELAMAR,
    ]);

    $path = 'cv/test_cv.pdf';
    Storage::disk('local')->put($path, '%PDF-1.4 dummy content');

    $profile = Profile::create([
        'user_id' => $pelamar->id,
        'cv_path' => $path,
        'cv_scan_status' => 'pending',
    ]);

    // Mock AI HTTP request (Gemini)
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'nama' => 'Ahmad Dahlan',
                                    'jurusan' => 'Rekayasa Perangkat Lunak',
                                    'skills' => ['PHP', 'Laravel', 'Vue.js'],
                                    'ringkasan' => 'Pengembang web pemula yang bersemangat mencari tempat PKL.',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => ['totalTokenCount' => 120],
        ]),
    ]);

    // Execute job directly
    $job = new ScanCvJob($profile->id, $path);
    app()->call([$job, 'handle']);

    $profile->refresh();

    expect($profile->cv_scan_status)->toBe('completed')
        ->and($profile->jurusan)->toBe('Rekayasa Perangkat Lunak')
        ->and($profile->skills)->toBe(['PHP', 'Laravel', 'Vue.js'])
        ->and($profile->ringkasan)->toContain('Pengembang web pemula')
        ->and($profile->ai_provider)->toBe('gemini')
        ->and($pelamar->fresh()->name)->toBe('Ahmad Dahlan');
});

test('pelamar can review and correct profile data after scan', function () {
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);

    $profile = Profile::create([
        'user_id' => $pelamar->id,
        'jurusan' => 'Teknik Mesin',
        'skills' => ['AutoCAD'],
        'ringkasan' => 'Ringkasan lama',
        'cv_scan_status' => 'completed',
    ]);

    // Pelamar checks profile
    $showResponse = $this->actingAs($pelamar, 'sanctum')
        ->getJson('/api/v1/profile');

    $showResponse->assertStatus(200)
        ->assertJsonPath('data.jurusan', 'Teknik Mesin');

    // Pelamar corrects profile
    $updateResponse = $this->actingAs($pelamar, 'sanctum')
        ->putJson('/api/v1/profile', [
            'jurusan' => 'Teknik Informatika & Komputer',
            'skills' => ['Laravel', 'PostgreSQL', 'React', 'Git'],
            'ringkasan' => 'Mahasiswa berfokus pada fullstack web development.',
        ]);

    $updateResponse->assertStatus(200)
        ->assertJsonPath('data.jurusan', 'Teknik Informatika & Komputer')
        ->assertJsonPath('data.skills', ['Laravel', 'PostgreSQL', 'React', 'Git']);

    $profile->refresh();
    expect($profile->jurusan)->toBe('Teknik Informatika & Komputer')
        ->and($profile->skills)->toHaveCount(4);
});

test('cv scan requires mandatory consent checkbox', function () {
    Storage::fake('local');
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);
    $pdf = UploadedFile::fake()->createWithContent('curriculum_vitae.pdf', "%PDF-1.5\nDummy PDF content\n%%EOF");

    // Attempt scan without consent field
    $response = $this->actingAs($pelamar, 'sanctum')
        ->postJson('/api/v1/cv/scan', [
            'cv' => $pdf,
        ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['consent']);

    // Attempt scan with consent false
    $responseFalse = $this->actingAs($pelamar, 'sanctum')
        ->postJson('/api/v1/cv/scan', [
            'cv' => $pdf,
            'consent' => false,
        ]);

    $responseFalse->assertStatus(422)
        ->assertJsonValidationErrors(['consent']);
});

test('pelamar can delete cv file and clear scan profile data via DELETE /cv', function () {
    Storage::fake('local');
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);

    $filePath = 'cv/test_cv_to_delete.pdf';
    Storage::disk('local')->put($filePath, '%PDF-1.4 sample content');

    $profile = Profile::create([
        'user_id' => $pelamar->id,
        'cv_path' => $filePath,
        'cv_scan_status' => 'completed',
        'cv_scan_result' => ['skills' => ['PHP']],
        'jurusan' => 'Informatika',
        'skills' => ['PHP'],
        'ringkasan' => 'Ringkasan lama',
    ]);

    Storage::disk('local')->assertExists($filePath);

    $response = $this->actingAs($pelamar, 'sanctum')
        ->deleteJson('/api/v1/cv');

    $response->assertStatus(200)
        ->assertJsonPath('message', 'File CV dan riwayat hasil scan berhasil dihapus.');

    // Assert physical file deleted
    Storage::disk('local')->assertMissing($filePath);

    // Assert profile fields cleared
    $profile->refresh();
    expect($profile->cv_path)->toBeNull()
        ->and($profile->cv_scan_status)->toBe('idle')
        ->and($profile->cv_scan_result)->toBeNull()
        ->and($profile->jurusan)->toBeNull()
        ->and($profile->skills)->toBeEmpty();
});

test('prune expired cv command deletes cv files older than retention policy', function () {
    Storage::fake('local');
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);

    $filePath = 'cv/expired_cv.pdf';
    Storage::disk('local')->put($filePath, '%PDF-1.4 old cv');

    $profile = Profile::create([
        'user_id' => $pelamar->id,
        'cv_path' => $filePath,
        'cv_scan_status' => 'completed',
    ]);
    // Force updated_at to 35 days ago
    $profile->updated_at = Carbon::now()->subDays(35);
    $profile->saveQuietly();

    Storage::disk('local')->assertExists($filePath);

    $exitCode = Artisan::call('cv:prune-retention', ['--days' => 30]);

    expect($exitCode)->toBe(0);

    // File must be deleted
    Storage::disk('local')->assertMissing($filePath);

    $profile->refresh();
    expect($profile->cv_path)->toBeNull()
        ->and($profile->cv_scan_status)->toBe('expired');
});

test('DELETE /cv returns 409 and preserves cv file when user has queued or sending outreach', function (string $activeStatus) {
    Storage::fake('local');
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);

    $filePath = 'cv/protected_active_outreach.pdf';
    Storage::disk('local')->put($filePath, '%PDF-1.4 active cv');

    $profile = Profile::create([
        'user_id' => $pelamar->id,
        'cv_path' => $filePath,
        'cv_scan_status' => 'completed',
    ]);

    $company = Company::factory()->create();
    OutreachMessage::create([
        'user_id' => $pelamar->id,
        'company_id' => $company->id,
        'subject' => 'Lamaran PKL',
        'body' => 'Isi lamaran',
        'status' => $activeStatus,
    ]);

    $response = $this->actingAs($pelamar, 'sanctum')
        ->deleteJson('/api/v1/cv');

    $response->assertStatus(409)
        ->assertJsonPath('message', fn ($msg) => str_contains($msg, 'queued atau sending'));

    Storage::disk('local')->assertExists($filePath);
    expect($profile->fresh()->cv_path)->toBe($filePath);
})->with([
    'queued' => [OutreachMessage::STATUS_QUEUED],
    'sending' => [OutreachMessage::STATUS_SENDING],
]);

test('cv:prune-retention does not delete expired cv bound to queued or sending outreach', function (string $activeStatus) {
    Storage::fake('local');
    $pelamar = User::factory()->create(['role' => User::ROLE_PELAMAR]);

    $filePath = 'cv/protected_expired_cv.pdf';
    Storage::disk('local')->put($filePath, '%PDF-1.4 active expired cv');

    $profile = Profile::create([
        'user_id' => $pelamar->id,
        'cv_path' => $filePath,
        'cv_scan_status' => 'completed',
    ]);
    $profile->updated_at = Carbon::now()->subDays(45);
    $profile->saveQuietly();

    $company = Company::factory()->create();
    OutreachMessage::create([
        'user_id' => $pelamar->id,
        'company_id' => $company->id,
        'subject' => 'Lamaran PKL',
        'body' => 'Isi lamaran',
        'status' => $activeStatus,
    ]);

    $exitCode = Artisan::call('cv:prune-retention', ['--days' => 30]);

    expect($exitCode)->toBe(0);
    Storage::disk('local')->assertExists($filePath);
    expect($profile->fresh()->cv_path)->toBe($filePath)
        ->and($profile->fresh()->cv_scan_status)->toBe('completed');
})->with([
    'queued' => [OutreachMessage::STATUS_QUEUED],
    'sending' => [OutreachMessage::STATUS_SENDING],
]);
