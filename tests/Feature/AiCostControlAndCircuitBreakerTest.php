<?php

use App\Models\AiUsageLog;
use App\Models\Profile;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\CvScanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('user cv scan daily quota is enforced', function () {
    Storage::fake('local');

    $user = User::factory()->create(['role' => User::ROLE_PELAMAR]);
    Config::set('ai.cv_daily_limit_per_user', 2);

    // Record 2 previous scans today
    AiUsageLog::create([
        'user_id' => $user->id,
        'task' => 'cv',
        'ai_provider' => 'gemini',
        'ai_model' => 'gemini-3.5-flash-lite',
        'total_tokens' => 150,
        'created_at' => now(),
    ]);
    AiUsageLog::create([
        'user_id' => $user->id,
        'task' => 'cv',
        'ai_provider' => 'gemini',
        'ai_model' => 'gemini-3.5-flash-lite',
        'total_tokens' => 150,
        'created_at' => now(),
    ]);

    $file = UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.5\nMock PDF\n%%EOF");

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/cv/scan', ['cv' => $file, 'consent' => true]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['cv']);

    expect($response->json('errors.cv.0'))->toContain('mencapai batas maksimal kuota scan CV');
});

test('pdf file size exceeding limit is rejected', function () {
    Storage::fake('local');

    $user = User::factory()->create(['role' => User::ROLE_PELAMAR]);
    Config::set('ai.max_pdf_size_kb', 1000); // 1MB limit

    // Create 2MB genuine PDF file
    $largeContent = "%PDF-1.5\n".str_repeat('X', 1500 * 1024);
    $largeFile = UploadedFile::fake()->createWithContent('large.pdf', $largeContent);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/cv/scan', ['cv' => $largeFile, 'consent' => true]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['cv']);
});

test('global circuit breaker trips when daily limit is reached', function () {
    Config::set('ai.global_daily_limit', 3);

    // Create 3 global usage logs today
    for ($i = 0; $i < 3; $i++) {
        AiUsageLog::create([
            'task' => 'test',
            'ai_provider' => 'gemini',
            'ai_model' => 'gemini-3.5-flash-lite',
            'total_tokens' => 100,
            'created_at' => now(),
        ]);
    }

    $manager = app(AiManager::class);

    expect(fn () => $manager->execute('cv', fn () => true))
        ->toThrow(RuntimeException::class, 'Circuit breaker aktif: batas kuota harian panggilan AI global');
});

test('cv scan records per-user token usage in ai_usage_logs', function () {
    $user = User::factory()->create(['role' => User::ROLE_PELAMAR]);
    $profile = Profile::create([
        'user_id' => $user->id,
        'skills' => [],
    ]);

    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'nama' => 'Token Test',
                                    'jurusan' => 'Informatika',
                                    'skills' => ['PHP'],
                                    'ringkasan' => 'Ringkasan',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => ['totalTokenCount' => 250],
        ]),
    ]);

    $tempPdf = tempnam(sys_get_temp_dir(), 'test_cv_token_').'.pdf';
    file_put_contents($tempPdf, '%PDF-1.4 dummy');

    $service = app(CvScanService::class);
    $service->scan($profile, $tempPdf);

    @unlink($tempPdf);

    $this->assertDatabaseHas('ai_usage_logs', [
        'user_id' => $user->id,
        'task' => 'cv',
        'ai_provider' => 'gemini',
    ]);
});
