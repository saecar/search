<?php

use App\Models\OutreachMessage;
use App\Models\SendLog;
use App\Services\GmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('ai smoke test command runs opt-in dummy check and sends NO emails', function () {
    Config::set('ai.gemini.api_key', 'test-gemini-key');
    Config::set('ai.gemini.model', 'gemini-3.8-flash');

    // Mock Gemini API
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'subjek' => 'Smoke Test Permohonan Magang',
                                    'isi' => 'Yth HRD, ini adalah draft hasil smoke test...',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    // Ensure Gmail fake is not called
    $emailCalled = false;
    GmailService::fake(function () use (&$emailCalled) {
        $emailCalled = true;

        return ['message_id' => '1', 'thread_id' => '1'];
    });

    $exitCode = Artisan::call('ai:smoke', [
        '--force' => true,
    ]);

    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Menguji AI Provider [gemini]')
        ->and($output)->toContain('Smoke test Gemini AI berhasil merespons')
        ->and($emailCalled)->toBeFalse();

    // Verify absolutely no email record or log was created
    expect(OutreachMessage::count())->toBe(0)
        ->and(SendLog::count())->toBe(0);

    GmailService::stopFaking();
});

test('ai smoke test command lists models via --list-models option', function () {
    Config::set('ai.gemini.api_key', 'test-gemini-key');

    Http::fake([
        '*generativelanguage.googleapis.com/v1beta/models*' => Http::response([
            'models' => [
                ['name' => 'models/gemini-3.8-flash', 'displayName' => 'Gemini 3.8 Flash', 'description' => 'Fast flash model'],
                ['name' => 'models/gemini-3.5-flash-lite', 'displayName' => 'Gemini 3.5 Flash Lite', 'description' => 'Lightweight model'],
            ],
        ]),
    ]);

    $exitCode = Artisan::call('ai:smoke', [
        '--list-models' => true,
    ]);

    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('gemini-3.8-flash')
        ->and($output)->toContain('gemini-3.5-flash-lite');
});

test('ai smoke test command fails gracefully when API key is missing', function () {
    Config::set('ai.gemini.api_key', '');

    $exitCode = Artisan::call('ai:smoke', [
        '--force' => true,
    ]);

    $output = Artisan::output();

    expect($exitCode)->toBe(1)
        ->and($output)->toContain('KEY BELUM DIISI');
});

test('ai smoke test command runs full capability suite with --all flag and validates schemas', function () {
    Config::set('ai.gemini.api_key', 'test-gemini-key');
    Config::set('ai.gemini.model', 'gemini-3.5-flash-lite');

    // Create testing PDF if not exists
    if (! file_exists(storage_path('testing/sample_cv.pdf'))) {
        @mkdir(storage_path('testing'), 0755, true);
        file_put_contents(storage_path('testing/sample_cv.pdf'), '%PDF-1.4 sample pdf content');
    }

    $callSequence = 0;
    Http::fake([
        '*generativelanguage.googleapis.com*' => function () use (&$callSequence) {
            $callSequence++;
            // 1. scanCv response
            if ($callSequence === 1) {
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    [
                                        'text' => json_encode([
                                            'nama' => 'Budi Santoso',
                                            'jurusan' => 'Teknik Informatika',
                                            'skills' => ['Laravel', 'PostgreSQL', 'Docker'],
                                            'ringkasan' => 'Mahasiswa tingkat akhir fokus pada web backend.',
                                        ]),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]);
            }
            // 2. matchCompanies response
            if ($callSequence === 2) {
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    [
                                        'text' => json_encode([
                                            ['id' => 101, 'skor' => 88, 'label' => 'cocok', 'alasan' => 'Cocok bidang cloud'],
                                            ['id' => 102, 'skor' => 92, 'label' => 'cocok', 'alasan' => 'Cocok laravel backend'],
                                            ['id' => 103, 'skor' => 20, 'label' => 'tidak_cocok', 'alasan' => 'Bidang agrikultur tidak relevan'],
                                            ['id' => 104, 'skor' => 45, 'label' => 'ragu', 'alasan' => 'Bidang percetakan butuh skill desain'],
                                        ]),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]);
            }

            // 3. generateDraft response
            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'subjek' => 'Permohonan Magang PKL - Budi Santoso',
                                        'isi' => 'Yth. HRD PT Kreasi Web Media, saya ingin mengajukan PKL...',
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $exitCode = Artisan::call('ai:smoke', [
        '--all' => true,
        '--force' => true,
    ]);

    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('[1/3] Uji Coba scanCv')
        ->and($output)->toContain('[2/3] Uji Coba matchCompanies')
        ->and($output)->toContain('[3/3] Uji Coba generateDraft')
        ->and($output)->toContain('Seluruh kapabilitas AI (gemini) valid terhadap schema JSON');

    // Ensure no DB changes or email records
    expect(OutreachMessage::count())->toBe(0)
        ->and(SendLog::count())->toBe(0);
});
