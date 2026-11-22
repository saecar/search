<?php

use App\Jobs\ScanCvJob;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
