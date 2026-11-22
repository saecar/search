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
    Config::set('ai.gemini.model', 'gemini-2.5-flash');
    Config::set('ai.claude.api_key', 'test-claude-key');
    Config::set('ai.claude.model', 'claude-3-7-sonnet-20250219');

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
        '*api.anthropic.com/v1/messages*' => Http::response([
            'content' => [
                [
                    'type' => 'tool_use',
                    'name' => 'generate_draft',
                    'input' => [
                        'subjek' => 'Smoke Test Claude Draft',
                        'isi' => 'Yth HRD, draft dari Claude smoke test...',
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
        ->and($output)->toContain('Menguji AI Provider [claude]')
        ->and($output)->toContain('Semua provider AI yang diuji berhasil merespons')
        ->and($emailCalled)->toBeFalse();

    // Verify absolutely no email record or log was created
    expect(OutreachMessage::count())->toBe(0)
        ->and(SendLog::count())->toBe(0);

    GmailService::stopFaking();
});
