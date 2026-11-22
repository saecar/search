<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyMatch;
use App\Models\OutreachMessage;
use App\Models\User;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiOutputSanitizer;
use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\DraftLinter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DraftService
{
    public function __construct(
        protected AiManager $aiManager,
        protected DraftLinter $linter
    ) {}

    /**
     * Generate AI outreach draft for approved companies.
     * Strictly enforces 1 PT = 1 Pesan globally.
     *
     * @param  array<int, int>|null  $matchIds
     * @return Collection<int, OutreachMessage>
     */
    public function generateDrafts(User $user, ?array $matchIds = null): Collection
    {
        $profile = $user->profile;
        if (! $profile) {
            throw new RuntimeException('Profil pelamar tidak ditemukan.');
        }

        $profileData = [
            'nama' => (string) ($user->name ?? 'Pelamar PKL'),
            'jurusan' => (string) ($profile->jurusan ?? ''),
            'skills' => (array) ($profile->skills ?? []),
            'ringkasan' => (string) ($profile->ringkasan ?? ''),
        ];

        // Fetch matches to process
        $query = CompanyMatch::where('user_id', $user->id)
            ->with('company');

        if (! empty($matchIds)) {
            $query->whereIn('id', $matchIds);
        } else {
            // By default process selected matches or matches where effective label is 'cocok'
            $query->where(function ($q) {
                $q->where('is_selected', true)
                    ->orWhere(fn ($sq) => $sq->whereNull('label_override')->where('label', CompanyMatch::LABEL_COCOK))
                    ->orWhere('label_override', CompanyMatch::LABEL_COCOK);
            });
        }

        $matches = $query->get();
        $createdMessages = collect();

        foreach ($matches as $match) {
            /** @var Company $company */
            $company = $match->company;

            // Global 1 PT = 1 Pesan check: skip if company already has outreach message anywhere
            if (OutreachMessage::where('company_id', $company->id)->exists()) {
                Log::info("Skipping company #{$company->id} ({$company->nama}): already has an outreach message.");

                continue;
            }

            $companyData = [
                'id' => $company->id,
                'nama_pt' => $company->nama,
                'bidang' => (string) ($company->bidang ?? ''),
                'deskripsi' => (string) ($company->deskripsi ?? ''),
            ];

            /** @var array{subjek: string, isi: string, provider: string, model: string} $rawDraft */
            $rawDraft = $this->aiManager->execute('draft', function (AiProvider $provider) use ($profileData, $companyData) {
                return $provider->generateDraft($profileData, $companyData);
            });

            // Sanitize draft output to prevent CRLF injection in subject and unwanted markup
            $draft = AiOutputSanitizer::sanitizeDraft($rawDraft);

            $candidateSkills = (array) ($profile->skills ?? []);
            $lintResult = $this->linter->lint($draft['subjek'], $draft['isi'], $candidateSkills);

            // If initial linting fails (word count, quality, forbidden content), regenerate once
            if (! $lintResult['is_valid']) {
                Log::warning("Draft for company #{$company->id} failed initial linting: {$lintResult['reason']}. Regenerating once.");

                $companyDataWithFeedback = $companyData;
                $companyDataWithFeedback['catatan_revisi'] = "PERBAIKAN DRAF SEBELUMNYA: {$lintResult['reason']}. Pastikan panjang antara 80-180 kata, tanpa URL, email, nomor HP, placeholder, atau klaim skill yang tidak tercantum di profil kandidat.";

                $retryDraft = $this->aiManager->execute('draft', function (AiProvider $provider) use ($profileData, $companyDataWithFeedback) {
                    return $provider->generateDraft($profileData, $companyDataWithFeedback);
                });

                $draft = AiOutputSanitizer::sanitizeDraft($retryDraft);
                $lintResult = $this->linter->lint($draft['subjek'], $draft['isi'], $candidateSkills);
            }

            $status = $lintResult['is_valid'] ? OutreachMessage::STATUS_DRAFT : OutreachMessage::STATUS_INVALID;
            $lintError = $lintResult['is_valid'] ? null : $lintResult['reason'];

            // Atomic insertion with race-condition guard against duplicate SQLSTATE 23505
            try {
                $message = OutreachMessage::create([
                    'company_id' => $company->id,
                    'user_id' => $user->id,
                    'subject' => $draft['subjek'],
                    'body' => $draft['isi'],
                    'status' => $status,
                    'error' => $lintError,
                    'ai_provider' => $draft['provider'] ?: 'gemini',
                    'ai_model' => $draft['model'] ?: config('ai.gemini.model'),
                ]);

                $createdMessages->push($message);
            } catch (QueryException $e) {
                // Catch unique violation SQLSTATE 23505
                if ($e->getCode() === '23505' || str_contains($e->getMessage(), '23505')) {
                    Log::warning("Race condition caught: Company #{$company->id} outreach was inserted concurrently. Skipping.");

                    continue;
                }

                throw $e;
            }
        }

        Log::info("Draft generation completed for user #{$user->id}: {$createdMessages->count()} drafts created.");

        return $createdMessages;
    }
}
