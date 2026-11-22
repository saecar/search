<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyMatch;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiOutputSanitizer;
use App\Services\Ai\Contracts\AiProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CompanyMatchService
{
    public function __construct(
        protected AiManager $aiManager
    ) {}

    /**
     * Match candidate companies against candidate profile and skills.
     *
     * @param  array<int, int>|null  $companyIds
     * @return Collection<int, CompanyMatch>
     */
    public function match(User $user, ?array $companyIds = null): Collection
    {
        $profile = $user->profile;
        if (! $profile || (empty($profile->skills) && empty($profile->jurusan))) {
            throw new RuntimeException('Profil dan skill pelamar diperlukan sebelum melakukan pencocokan AI. Silakan scan CV atau lengkapi profil.');
        }

        $profileData = [
            'jurusan' => (string) ($profile->jurusan ?? ''),
            'skills' => array_values(array_map('strval', (array) ($profile->skills ?? []))),
            'ringkasan' => (string) ($profile->ringkasan ?? ''),
        ];

        // Retrieve target companies: verified, no outreach message, matching specific IDs or not yet matched by this user
        $query = Company::verified()->whereDoesntHave('outreachMessage');

        if (! empty($companyIds)) {
            $query->whereIn('id', $companyIds);
        } else {
            $query->whereDoesntHave('matches', fn ($q) => $q->where('user_id', $user->id));
        }

        $companies = $query->get();
        if ($companies->isEmpty()) {
            return collect();
        }

        $matchedRecords = collect();

        // Process in chunks of 15 (requirement: max 10-20 companies per AI call)
        $companies->chunk(15)->each(function (Collection $chunk) use ($user, $profileData, &$matchedRecords) {
            $companiesPayload = $chunk->map(fn (Company $c) => [
                'id' => $c->id,
                'nama_pt' => $c->nama,
                'bidang' => $c->bidang ?? '',
                'deskripsi' => $c->deskripsi ?? '',
            ])->values()->all();

            $rawResults = $this->matchChunkWithAutoSplit($profileData, $companiesPayload);

            // Sanitize all AI outputs before storing
            $sanitizedResults = AiOutputSanitizer::sanitizeCompanyMatches($rawResults);

            foreach ($sanitizedResults as $result) {
                $skor = $result['skor'];
                // Thresholds: >= 70 cocok, 40-69 ragu, < 40 tidak cocok
                $label = $skor >= 70 ? CompanyMatch::LABEL_COCOK : ($skor >= 40 ? CompanyMatch::LABEL_RAGU : CompanyMatch::LABEL_TIDAK_COCOK);

                $match = CompanyMatch::updateOrCreate([
                    'user_id' => $user->id,
                    'company_id' => $result['id'],
                ], [
                    'skor' => $skor,
                    'label' => $label,
                    'alasan' => $result['alasan'],
                    'ai_provider' => $result['provider'] ?: 'gemini',
                    'ai_model' => $result['model'] ?: config('ai.gemini.model'),
                ]);

                $matchedRecords->push($match);
            }
        });

        Log::info("AI Match completed for user #{$user->id}: {$matchedRecords->count()} companies evaluated.");

        return $matchedRecords;
    }

    /**
     * Evaluate a chunk of companies with automatic splitting if response is truncated or invalid JSON.
     *
     * @param  array{nama?: string, jurusan?: string, skills: array<string>, ringkasan?: string}  $profileData
     * @param  array<int, array{id: int, nama_pt: string, bidang?: string, deskripsi?: string}>  $companiesPayload
     * @return array<int, array{id: int, skor: int, label: string, alasan: string, provider: string, model: string}>
     */
    protected function matchChunkWithAutoSplit(array $profileData, array $companiesPayload): array
    {
        try {
            return $this->aiManager->execute('match', function (AiProvider $provider) use ($profileData, $companiesPayload) {
                return $provider->matchCompanies($profileData, $companiesPayload);
            });
        } catch (Throwable $e) {
            // If output error / JSON truncation occurs and chunk can be split
            if (count($companiesPayload) > 1 && (
                str_contains($e->getMessage(), 'JSON') ||
                str_contains($e->getMessage(), 'bukan array') ||
                str_contains($e->getMessage(), 'konten teks')
            )) {
                Log::warning('Company match chunk failed ('.count($companiesPayload)." PTs), auto-splitting: {$e->getMessage()}");
                $half = (int) ceil(count($companiesPayload) / 2);
                $firstHalf = array_slice($companiesPayload, 0, $half);
                $secondHalf = array_slice($companiesPayload, $half);

                $results1 = $this->matchChunkWithAutoSplit($profileData, $firstHalf);
                $results2 = $this->matchChunkWithAutoSplit($profileData, $secondHalf);

                return array_merge($results1, $results2);
            }

            throw $e;
        }
    }
}
