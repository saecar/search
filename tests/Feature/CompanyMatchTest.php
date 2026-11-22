<?php

use App\Jobs\MatchCompaniesJob;
use App\Models\Company;
use App\Models\CompanyMatch;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('automation.whitelist', ['whitelist1@example.com', 'whitelist2@example.com']);
});

test('match companies dispatches job for whitelisted user', function () {
    Queue::fake();

    $user = User::factory()->create(['email' => 'whitelist1@example.com']);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/automation/matches');

    $response->assertStatus(202)
        ->assertJsonPath('message', 'Pencocokan AI sedang diproses di background queue.');

    Queue::assertPushed(MatchCompaniesJob::class);
});

test('match companies job evaluates companies using ai and saves results per user', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Profile::create([
        'user_id' => $user->id,
        'jurusan' => 'Rekayasa Perangkat Lunak',
        'skills' => ['Laravel', 'PostgreSQL', 'Docker'],
        'ringkasan' => 'Tertarik backend engineering.',
    ]);

    $company1 = Company::factory()->create([
        'nama' => 'PT Backend Solusi',
        'bidang' => 'Web Development',
        'deskripsi' => 'Fokus sistem informasi Laravel',
        'status' => Company::STATUS_VERIFIED,
    ]);

    $company2 = Company::factory()->create([
        'nama' => 'PT Desain Grafis',
        'bidang' => 'Percetakan',
        'deskripsi' => 'Percetakan dan sablon',
        'status' => Company::STATUS_VERIFIED,
    ]);

    // Mock Gemini API
    Http::fake([
        '*generativelanguage.googleapis.com*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    [
                                        'id' => $company1->id,
                                        'skor' => 88,
                                        'label' => 'cocok',
                                        'alasan' => 'Sangat cocok dengan keahlian Laravel.',
                                    ],
                                    [
                                        'id' => $company2->id,
                                        'skor' => 25,
                                        'label' => 'tidak_cocok',
                                        'alasan' => 'Bidang percetakan tidak sesuai dengan profil software engineering.',
                                    ],
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $job = new MatchCompaniesJob($user->id);
    app()->call([$job, 'handle']);

    $this->assertDatabaseHas('company_matches', [
        'user_id' => $user->id,
        'company_id' => $company1->id,
        'skor' => 88,
        'label' => 'cocok',
    ]);

    $this->assertDatabaseHas('company_matches', [
        'user_id' => $user->id,
        'company_id' => $company2->id,
        'skor' => 25,
        'label' => 'tidak_cocok',
    ]);
});

test('user can review matches override label and select for draft', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    $company = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    $match = CompanyMatch::create([
        'user_id' => $user->id,
        'company_id' => $company->id,
        'skor' => 55,
        'label' => CompanyMatch::LABEL_RAGU,
        'alasan' => 'Perusahaan IT tapi deskripsi umum.',
        'is_selected' => false,
    ]);

    // User checks list
    $listResponse = $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/automation/matches?label=ragu');

    $listResponse->assertStatus(200)
        ->assertJsonCount(1, 'data');

    // User overrides label to cocok and selects for outreach
    $updateResponse = $this->actingAs($user, 'sanctum')
        ->patchJson("/api/v1/automation/matches/{$match->id}", [
            'label_override' => CompanyMatch::LABEL_COCOK,
            'is_selected' => true,
        ]);

    $updateResponse->assertStatus(200)
        ->assertJsonPath('data.label_override', 'cocok')
        ->assertJsonPath('data.effective_label', 'cocok')
        ->assertJsonPath('data.is_selected', true);

    $match->refresh();
    expect($match->label_override)->toBe('cocok')
        ->and($match->is_selected)->toBeTrue();
});

test('user can bulk select matches', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    $company1 = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);
    $company2 = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    $match1 = CompanyMatch::create([
        'user_id' => $user->id,
        'company_id' => $company1->id,
        'skor' => 80,
        'label' => 'cocok',
        'alasan' => 'Alasan 1',
        'is_selected' => false,
    ]);

    $match2 = CompanyMatch::create([
        'user_id' => $user->id,
        'company_id' => $company2->id,
        'skor' => 75,
        'label' => 'cocok',
        'alasan' => 'Alasan 2',
        'is_selected' => false,
    ]);

    $response = $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/automation/matches/bulk-select', [
            'match_ids' => [$match1->id, $match2->id],
            'is_selected' => true,
        ]);

    $response->assertStatus(200)
        ->assertJsonPath('updated_count', 2);

    expect($match1->fresh()->is_selected)->toBeTrue()
        ->and($match2->fresh()->is_selected)->toBeTrue();
});

test('match companies automatically splits chunk if response is truncated or invalid json', function () {
    $user = User::factory()->create(['email' => 'whitelist1@example.com']);
    Profile::create([
        'user_id' => $user->id,
        'jurusan' => 'Informatika',
        'skills' => ['Laravel'],
        'ringkasan' => 'Ringkasan',
    ]);

    $c1 = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);
    $c2 = Company::factory()->create(['status' => Company::STATUS_VERIFIED]);

    $calls = 0;
    Http::fake([
        '*generativelanguage.googleapis.com*' => function (Request $request) use (&$calls, $c1, $c2) {
            $calls++;
            $data = json_decode($request->body(), true);
            $text = $data['contents'][0]['parts'][0]['text'] ?? '';

            // First call has both companies and returns truncated invalid JSON
            if (str_contains($text, '"id":'.$c1->id) && str_contains($text, '"id":'.$c2->id)) {
                return Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => '[{"id":'.$c1->id.',"skor":80,"label":"cocok","alasan":"Truncated here...'],
                                ],
                            ],
                        ],
                    ],
                ]);
            }

            // Split calls have 1 company each and return valid JSON
            $targetId = str_contains($text, '"id":'.$c1->id) ? $c1->id : $c2->id;

            return Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        [
                                            'id' => $targetId,
                                            'skor' => 85,
                                            'label' => 'cocok',
                                            'alasan' => 'Sukses setelah auto split',
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]);
        },
    ]);

    $job = new MatchCompaniesJob($user->id, [$c1->id, $c2->id]);
    app()->call([$job, 'handle']);

    $this->assertDatabaseHas('company_matches', [
        'user_id' => $user->id,
        'company_id' => $c1->id,
        'skor' => 85,
    ]);

    $this->assertDatabaseHas('company_matches', [
        'user_id' => $user->id,
        'company_id' => $c2->id,
        'skor' => 85,
    ]);
});
