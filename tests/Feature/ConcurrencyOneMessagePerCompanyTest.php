<?php

use App\Models\Company;
use App\Models\CompanyMatch;
use App\Models\OutreachMessage;
use App\Models\Profile;
use App\Models\User;
use App\Services\DraftService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('automation.whitelist', ['user1@example.com', 'user2@example.com']);
});

test('concurrent draft generation for the same company catches 23505 unique violation and skips without failure', function () {
    $userA = User::factory()->create(['email' => 'user1@example.com', 'name' => 'Kandidat A']);
    $userB = User::factory()->create(['email' => 'user2@example.com', 'name' => 'Kandidat B']);

    Profile::create([
        'user_id' => $userA->id,
        'jurusan' => 'Informatika',
        'skills' => ['Laravel'],
        'ringkasan' => 'Profil A',
    ]);

    Profile::create([
        'user_id' => $userB->id,
        'jurusan' => 'Informatika',
        'skills' => ['Laravel'],
        'ringkasan' => 'Profil B',
    ]);

    $company = Company::factory()->create([
        'nama' => 'PT Target Bersama',
        'email' => 'target@bersama.com',
        'status' => Company::STATUS_VERIFIED,
    ]);

    $matchA = CompanyMatch::create([
        'user_id' => $userA->id,
        'company_id' => $company->id,
        'skor' => 95,
        'label' => 'cocok',
        'alasan' => 'Cocok A',
        'is_selected' => true,
    ]);

    $matchB = CompanyMatch::create([
        'user_id' => $userB->id,
        'company_id' => $company->id,
        'skor' => 90,
        'label' => 'cocok',
        'alasan' => 'Cocok B',
        'is_selected' => true,
    ]);

    // Mock AI HTTP response
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'subjek' => 'Lamaran PKL - PT Target Bersama',
                                    'isi' => 'Yth HRD, saya mengajukan lamaran PKL...',
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $draftService = app(DraftService::class);

    // Process A generates draft
    $draftsA = $draftService->generateDrafts($userA, [$matchA->id]);
    expect($draftsA)->toHaveCount(1);

    // Process B generates draft concurrently for the same company
    $draftsB = $draftService->generateDrafts($userB, [$matchB->id]);
    // Process B must skip gracefully because company already has outreach
    expect($draftsB)->toHaveCount(0);

    // Verify exactly ONE outreach record exists globally in database
    expect(OutreachMessage::where('company_id', $company->id)->count())->toBe(1)
        ->and(OutreachMessage::where('company_id', $company->id)->first()->user_id)->toBe($userA->id);
});

test('direct race condition insert triggers unique constraint and is caught safely', function () {
    $userA = User::factory()->create(['email' => 'user1@example.com']);
    $userB = User::factory()->create(['email' => 'user2@example.com']);

    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    // First insert succeeds
    OutreachMessage::create([
        'company_id' => $company->id,
        'user_id' => $userA->id,
        'subject' => 'Pesan A',
        'body' => 'Isi A',
        'status' => 'draft',
    ]);

    // Second parallel insert triggers PostgreSQL unique constraint
    // Use SAVEPOINT so PostgreSQL transaction doesn't abort for subsequent test assertions
    DB::statement('SAVEPOINT race_test');
    $caught = false;
    try {
        OutreachMessage::create([
            'company_id' => $company->id,
            'user_id' => $userB->id,
            'subject' => 'Pesan B',
            'body' => 'Isi B',
            'status' => 'draft',
        ]);
    } catch (QueryException $e) {
        DB::statement('ROLLBACK TO SAVEPOINT race_test');
        if ($e->getCode() === '23505' || str_contains($e->getMessage(), '23505')) {
            $caught = true;
        }
    }

    expect($caught)->toBeTrue()
        ->and(OutreachMessage::where('company_id', $company->id)->count())->toBe(1);
});
