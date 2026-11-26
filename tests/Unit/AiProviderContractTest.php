<?php

use App\Exceptions\AiPermanentException;
use App\Jobs\GenerateDraftJob;
use App\Jobs\MatchCompaniesJob;
use App\Jobs\ScanCvJob;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiOutputSanitizer;
use App\Services\Ai\GeminiProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

test('gemini provider parses cv scan correctly', function () {
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'nama' => 'Budi Santoso',
                                    'jurusan' => 'Teknik Informatika',
                                    'skills' => ['Laravel', 'PostgreSQL', 'Docker'],
                                    'ringkasan' => 'Mahasiswa semester 6 yang antusias dengan web development.',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
            'usageMetadata' => ['totalTokenCount' => 150],
        ]),
    ]);

    $tempPdf = tempnam(sys_get_temp_dir(), 'test_cv_').'.pdf';
    file_put_contents($tempPdf, '%PDF-1.4 fake pdf content');

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-3.8-flash');
    $result = $provider->scanCv($tempPdf);

    @unlink($tempPdf);

    expect($result)->toBeArray()
        ->and($result['nama'])->toBe('Budi Santoso')
        ->and($result['jurusan'])->toBe('Teknik Informatika')
        ->and($result['skills'])->toBe(['Laravel', 'PostgreSQL', 'Docker'])
        ->and($result['ringkasan'])->toContain('Mahasiswa semester 6')
        ->and($result['provider'])->toBe('gemini')
        ->and($result['model'])->toBe('gemini-3.8-flash');
});

test('gemini provider parses company match correctly', function () {
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    [
                                        'id' => 1,
                                        'skor' => 85,
                                        'label' => 'cocok',
                                        'alasan' => 'Perusahaan butuh Laravel dan pelamar menguasai Laravel.',
                                    ],
                                    [
                                        'id' => 2,
                                        'skor' => 50,
                                        'label' => 'ragu',
                                        'alasan' => 'Bidang tidak spesifik.',
                                    ],
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-3.8-flash');
    $result = $provider->matchCompanies(
        ['jurusan' => 'Teknik Informatika', 'skills' => ['Laravel']],
        [
            ['id' => 1, 'nama_pt' => 'PT Maju Bersama', 'bidang' => 'IT'],
            ['id' => 2, 'nama_pt' => 'PT Anonim', 'bidang' => 'Umum'],
        ]
    );

    expect($result)->toHaveCount(2)
        ->and($result[0]['id'])->toBe(1)
        ->and($result[0]['skor'])->toBe(85)
        ->and($result[0]['label'])->toBe('cocok')
        ->and($result[0]['provider'])->toBe('gemini')
        ->and($result[1]['label'])->toBe('ragu');
});

test('gemini provider parses draft outreach correctly', function () {
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'subjek' => 'Permohonan Magang PKL - Budi Santoso',
                                    'isi' => 'Yth. HRD PT Maju Bersama, saya tertarik magang...',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-3.8-flash');
    $result = $provider->generateDraft(
        ['nama' => 'Budi Santoso', 'jurusan' => 'TI', 'skills' => ['PHP']],
        ['id' => 1, 'nama_pt' => 'PT Maju Bersama', 'bidang' => 'Software']
    );

    expect($result)->toBeArray()
        ->and($result['subjek'])->toBe('Permohonan Magang PKL - Budi Santoso')
        ->and($result['isi'])->toContain('PT Maju Bersama')
        ->and($result['provider'])->toBe('gemini');
});

test('gemini provider listFlashModels filters flash models correctly', function () {
    Http::fake([
        '*generativelanguage.googleapis.com/v1beta/models*' => Http::response([
            'models' => [
                ['name' => 'models/gemini-3.8-flash', 'displayName' => 'Gemini 3.8 Flash', 'description' => 'Fast flash model'],
                ['name' => 'models/gemini-3.5-flash-lite', 'displayName' => 'Gemini 3.5 Flash Lite', 'description' => 'Lightweight model'],
                ['name' => 'models/gemini-pro', 'displayName' => 'Gemini Pro', 'description' => 'Pro model'],
            ],
        ]),
    ]);

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-3.8-flash');
    $models = $provider->listFlashModels();

    expect($models)->toHaveCount(2)
        ->and($models[0]['id'])->toBe('gemini-3.8-flash')
        ->and($models[1]['id'])->toBe('gemini-3.5-flash-lite');
});

test('ai output sanitizer strips html tags and email header injections', function () {
    $rawDraft = [
        'subjek' => "Lamaran PKL\r\nBcc: hacker@evil.com\r\nSubject: Injected",
        'isi' => "Halo HRD <script>alert('xss')</script>\nSaya tertarik pada PT Maju.",
        'provider' => 'gemini',
        'model' => 'gemini-3.8-flash',
    ];

    $sanitized = AiOutputSanitizer::sanitizeDraft($rawDraft);

    expect($sanitized['subjek'])->not->toContain("\r")
        ->and($sanitized['subjek'])->not->toContain("\n")
        ->and($sanitized['isi'])->not->toContain('<script>')
        ->and($sanitized['isi'])->toContain('Saya tertarik pada PT Maju.');
});

test('ai manager retries once and fails over to lighter fallback model on failure', function () {
    Config::set('ai.default', 'gemini');
    Config::set('ai.gemini.model', 'gemini-3.8-flash');
    Config::set('ai.gemini.fallback_model', 'gemini-3.5-flash-lite');
    Config::set('ai.tasks.cv', 'gemini');

    // Primary model (gemini-3.8-flash) fails, fallback model (gemini-3.5-flash-lite) succeeds
    Http::fake([
        '*models/gemini-3.8-flash:generateContent*' => Http::response(['error' => ['message' => '503 Service Unavailable']], 503),
        '*models/gemini-3.5-flash-lite:generateContent*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'nama' => 'Fallback Candidate',
                                    'jurusan' => 'Teknik Komputer',
                                    'skills' => ['C++', 'Linux'],
                                    'ringkasan' => 'Extracted via fallback model.',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $tempPdf = tempnam(sys_get_temp_dir(), 'test_cv_fallback_').'.pdf';
    file_put_contents($tempPdf, '%PDF-1.4 fake pdf content');

    $manager = app(AiManager::class);
    $result = $manager->execute('cv', fn ($p) => $p->scanCv($tempPdf));

    @unlink($tempPdf);

    expect($result)->toBeArray()
        ->and($result['nama'])->toBe('Fallback Candidate')
        ->and($result['model'])->toBe('gemini-3.5-flash-lite');
});

test('default gemini fallback model is active gemini-3.1-flash-lite and works during failover', function () {
    $aiConfigContents = file_get_contents(config_path('ai.php'));

    expect($aiConfigContents)
        ->toContain("'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-3.1-flash-lite')");

    Config::set('ai.default', 'gemini');
    Config::set('ai.gemini.model', 'gemini-3.5-flash-lite');
    Config::set('ai.gemini.fallback_model', 'gemini-3.1-flash-lite');
    Config::set('ai.tasks.draft', 'gemini');

    Http::fake([
        '*models/gemini-3.5-flash-lite:generateContent*' => Http::response(['error' => ['message' => '503 Service Unavailable']], 503),
        '*models/gemini-3.1-flash-lite:generateContent*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'subjek' => 'Permohonan Kerja Praktek',
                                    'isi' => 'Halo HRD, saya melamar posisi magang.',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $result = app(AiManager::class)->execute(
        'draft',
        fn ($provider) => $provider->generateDraft(
            ['nama' => 'Siti', 'jurusan' => 'TI', 'skills' => ['Laravel']],
            ['id' => 10, 'nama_pt' => 'PT Nusantara', 'bidang' => 'IT']
        )
    );

    expect($result['subjek'])->toBe('Permohonan Kerja Praktek')
        ->and($result['isi'])->toContain('melamar posisi magang')
        ->and($result['model'])->toBe('gemini-3.1-flash-lite')
        ->and($result)->not->toHaveKey('error');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'models/gemini-3.1-flash-lite:generateContent'));
});

test('gemini provider handles http 429 with exponential backoff and retry-after header', function () {
    $attempts = 0;
    Http::fake([
        '*generativelanguage.googleapis.com*' => function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                return Http::response(
                    ['error' => ['message' => 'Resource exhausted (rate limit)']],
                    429,
                    ['Retry-After' => '1']
                );
            }

            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'subjek' => 'Subjek Setelah 429 Backoff',
                                        'isi' => 'Isi setelah retry.',
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-3.5-flash-lite');
    $result = $provider->generateDraft(
        ['nama' => 'Budi', 'jurusan' => 'TI', 'skills' => ['PHP']],
        ['id' => 1, 'nama_pt' => 'PT Sukses', 'bidang' => 'IT']
    );

    expect($attempts)->toBe(2)
        ->and($result['subjek'])->toBe('Subjek Setelah 429 Backoff');
});

test('gemini provider throws permanent exception on http 404 model not found without retrying', function () {
    $attempts = 0;
    Http::fake([
        '*generativelanguage.googleapis.com*' => function () use (&$attempts) {
            $attempts++;

            return Http::response(
                ['error' => ['code' => 404, 'message' => 'models/unknown-model is not found']],
                404
            );
        },
    ]);

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'unknown-model');

    expect(fn () => $provider->generateDraft(
        ['nama' => 'Budi', 'jurusan' => 'TI', 'skills' => ['PHP']],
        ['id' => 1, 'nama_pt' => 'PT Sukses', 'bidang' => 'IT']
    ))->toThrow(AiPermanentException::class, 'tidak ditemukan atau sudah tidak tersedia');

    // Permanent errors must not be retried in the loop
    expect($attempts)->toBe(1);
});

test('ai jobs define rate limited middleware for gemini-api', function () {
    $scanJob = new ScanCvJob(1, 'dummy/path');
    $matchJob = new MatchCompaniesJob(1);
    $draftJob = new GenerateDraftJob(1);

    expect($scanJob->middleware())->toHaveCount(1)
        ->and($matchJob->middleware())->toHaveCount(1)
        ->and($draftJob->middleware())->toHaveCount(1);
});
