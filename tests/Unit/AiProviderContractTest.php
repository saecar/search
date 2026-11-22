<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\AiOutputSanitizer;
use App\Services\Ai\ClaudeProvider;
use App\Services\Ai\GeminiProvider;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

test('gemini provider parses cv scan correctly', function () {
    Http::fake([
        '*models/gemini-2.5-flash:generateContent*' => Http::response([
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

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-2.5-flash');
    $result = $provider->scanCv($tempPdf);

    @unlink($tempPdf);

    expect($result)->toBeArray()
        ->and($result['nama'])->toBe('Budi Santoso')
        ->and($result['jurusan'])->toBe('Teknik Informatika')
        ->and($result['skills'])->toBe(['Laravel', 'PostgreSQL', 'Docker'])
        ->and($result['ringkasan'])->toContain('Mahasiswa semester 6')
        ->and($result['provider'])->toBe('gemini')
        ->and($result['model'])->toBe('gemini-2.5-flash');
});

test('gemini provider parses company match correctly', function () {
    Http::fake([
        '*models/gemini-2.5-flash:generateContent*' => Http::response([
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

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-2.5-flash');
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
        '*models/gemini-2.5-flash:generateContent*' => Http::response([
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

    $provider = new GeminiProvider(apiKey: 'fake-key', model: 'gemini-2.5-flash');
    $result = $provider->generateDraft(
        ['nama' => 'Budi Santoso', 'jurusan' => 'TI', 'skills' => ['PHP']],
        ['id' => 1, 'nama_pt' => 'PT Maju Bersama', 'bidang' => 'Software']
    );

    expect($result)->toBeArray()
        ->and($result['subjek'])->toBe('Permohonan Magang PKL - Budi Santoso')
        ->and($result['isi'])->toContain('PT Maju Bersama')
        ->and($result['provider'])->toBe('gemini');
});

test('claude provider parses cv scan via tool use correctly', function () {
    Http::fake([
        '*api.anthropic.com/v1/messages*' => Http::response([
            'content' => [
                [
                    'type' => 'tool_use',
                    'name' => 'extract_cv',
                    'input' => [
                        'nama' => 'Siti Nurhaliza',
                        'jurusan' => 'Sistem Informasi',
                        'skills' => ['Python', 'SQL', 'Data Analysis'],
                        'ringkasan' => 'Tertarik pada pengolahan data dan business intelligence.',
                    ],
                ],
            ],
            'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
        ]),
    ]);

    $tempPdf = tempnam(sys_get_temp_dir(), 'test_cv_claude_').'.pdf';
    file_put_contents($tempPdf, '%PDF-1.4 fake pdf content');

    $provider = new ClaudeProvider(apiKey: 'fake-anthropic-key', model: 'claude-3-7-sonnet-20250219');
    $result = $provider->scanCv($tempPdf);

    @unlink($tempPdf);

    expect($result)->toBeArray()
        ->and($result['nama'])->toBe('Siti Nurhaliza')
        ->and($result['jurusan'])->toBe('Sistem Informasi')
        ->and($result['skills'])->toBe(['Python', 'SQL', 'Data Analysis'])
        ->and($result['provider'])->toBe('claude')
        ->and($result['model'])->toBe('claude-3-7-sonnet-20250219');
});

test('claude provider parses company match correctly', function () {
    Http::fake([
        '*api.anthropic.com/v1/messages*' => Http::response([
            'content' => [
                [
                    'type' => 'tool_use',
                    'name' => 'match_companies',
                    'input' => [
                        'matches' => [
                            [
                                'id' => 10,
                                'skor' => 92,
                                'label' => 'cocok',
                                'alasan' => 'Sangat cocok dengan stack cloud.',
                            ],
                            [
                                'id' => 11,
                                'skor' => 30,
                                'label' => 'tidak_cocok',
                                'alasan' => 'Bidang tidak relevan.',
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $provider = new ClaudeProvider(apiKey: 'fake-key', model: 'claude-3-7-sonnet-20250219');
    $result = $provider->matchCompanies(
        ['jurusan' => 'TI', 'skills' => ['AWS', 'Docker']],
        [
            ['id' => 10, 'nama_pt' => 'PT Cloud Services', 'bidang' => 'Cloud'],
            ['id' => 11, 'nama_pt' => 'PT Tekstil', 'bidang' => 'Manufaktur'],
        ]
    );

    expect($result)->toHaveCount(2)
        ->and($result[0]['id'])->toBe(10)
        ->and($result[0]['skor'])->toBe(92)
        ->and($result[0]['label'])->toBe('cocok')
        ->and($result[0]['provider'])->toBe('claude')
        ->and($result[1]['label'])->toBe('tidak_cocok');
});

test('claude provider parses draft generation correctly', function () {
    Http::fake([
        '*api.anthropic.com/v1/messages*' => Http::response([
            'content' => [
                [
                    'type' => 'tool_use',
                    'name' => 'generate_draft',
                    'input' => [
                        'subjek' => 'Lamaran PKL Claude - Siti Nurhaliza',
                        'isi' => 'Yth HRD PT Cloud Services, saya bermaksud mengajukan lamaran...',
                    ],
                ],
            ],
        ]),
    ]);

    $provider = new ClaudeProvider(apiKey: 'fake-key', model: 'claude-3-7-sonnet-20250219');
    $result = $provider->generateDraft(
        ['nama' => 'Siti', 'jurusan' => 'SI', 'skills' => ['Python']],
        ['id' => 10, 'nama_pt' => 'PT Cloud Services', 'bidang' => 'Cloud']
    );

    expect($result)->toBeArray()
        ->and($result['subjek'])->toBe('Lamaran PKL Claude - Siti Nurhaliza')
        ->and($result['isi'])->toContain('PT Cloud Services')
        ->and($result['provider'])->toBe('claude');
});

test('ai output sanitizer strips html tags and email header injections', function () {
    $rawDraft = [
        'subjek' => "Lamaran PKL\r\nBcc: hacker@evil.com\r\nSubject: Injected",
        'isi' => "Halo HRD <script>alert('xss')</script>\nSaya tertarik pada PT Maju.",
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
    ];

    $sanitized = AiOutputSanitizer::sanitizeDraft($rawDraft);

    // Subject must NOT contain \r or \n
    expect($sanitized['subjek'])->not->toContain("\r")
        ->and($sanitized['subjek'])->not->toContain("\n")
        ->and($sanitized['isi'])->not->toContain('<script>')
        ->and($sanitized['isi'])->toContain('Saya tertarik pada PT Maju.');
});

test('ai manager retries once and fails over to fallback provider on failure', function () {
    Config::set('ai.default', 'gemini');
    Config::set('ai.fallback', 'claude');
    Config::set('ai.tasks.cv', 'gemini');

    // Gemini fails both attempts, then Claude succeeds
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response(['error' => 'API quota exceeded'], 429),
        '*api.anthropic.com/v1/messages*' => Http::response([
            'content' => [
                [
                    'type' => 'tool_use',
                    'name' => 'extract_cv',
                    'input' => [
                        'nama' => 'Fallback Candidate',
                        'jurusan' => 'Teknik Komputer',
                        'skills' => ['C++', 'Linux'],
                        'ringkasan' => 'Extracted via Claude fallback.',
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
        ->and($result['provider'])->toBe('claude');
});
