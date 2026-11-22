<?php

namespace App\Services\Ai;

class DraftLinter
{
    /**
     * Recognized skills list to detect ungrounded skill claims / hallucinations.
     *
     * @var array<string>
     */
    protected const RECOGNIZED_TECH_SKILLS = [
        'react', 'vue', 'angular', 'svelte', 'flutter', 'python', 'java',
        'kotlin', 'swift', 'docker', 'kubernetes', 'golang', 'c++', 'c#',
        'rust', 'aws', 'gcp', 'azure', 'figma', 'photoshop', 'illustrator',
        'devops', 'machine learning', 'deep learning', 'cybersecurity',
        'php', 'laravel', 'nodejs', 'express', 'mysql', 'postgresql',
        'mongodb', 'redis', 'tailwind', 'bootstrap', 'django', 'fastapi',
        'spring boot', 'graphql', 'ruby', 'rails',
    ];

    /**
     * Lint email outreach draft against quality, security, and hallucination rules.
     *
     * @param  array<string>  $candidateSkills
     * @return array{is_valid: bool, reason: ?string, violations: array<string>}
     */
    public function lint(string $subject, string $body, array $candidateSkills = []): array
    {
        $violations = [];
        $combinedText = $subject."\n".$body;

        // 1. URL check (http:// or https:// or www.)
        if (preg_match('/https?:\/\/[^\s]+|www\.[^\s]+/i', $combinedText)) {
            $violations[] = 'Terdapat URL atau tautan web dalam draft.';
        }

        // 2. Email address check
        if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $combinedText)) {
            $violations[] = 'Terdapat alamat email dalam teks draft.';
        }

        // 3. Phone / HP number check (e.g. 08xx or +62xx)
        if (preg_match('/(?:\+62|62|08)[0-9\-\s]{7,14}/', $combinedText)) {
            $violations[] = 'Terdapat nomor telepon/HP dalam teks draft.';
        }

        // 4. Remaining template placeholders (e.g. [nama], {perusahaan}, [posisi])
        if (preg_match('/\[[a-zA-Z0-9_\-\s]+\]|\{[a-zA-Z0-9_\-\s]+\}/', $combinedText)) {
            $violations[] = 'Terdapat placeholder yang belum terisi (seperti [nama] atau {perusahaan}).';
        }

        // 5. Skill hallucination check:
        // Candidate profile declared skills (lowercased)
        $normalizedCandidateSkills = array_map(function ($s) {
            return strtolower(trim((string) $s));
        }, $candidateSkills);

        $bodyLower = strtolower($body);

        foreach (self::RECOGNIZED_TECH_SKILLS as $skill) {
            // Check if skill is mentioned as a whole word in body
            $skillPattern = '/\b'.preg_quote($skill, '/').'\b/i';
            if (preg_match($skillPattern, $bodyLower)) {
                // If the candidate does NOT have this skill in their profile
                $hasSkill = false;
                foreach ($normalizedCandidateSkills as $cSkill) {
                    if (str_contains($cSkill, $skill) || str_contains($skill, $cSkill)) {
                        $hasSkill = true;
                        break;
                    }
                }

                if (! $hasSkill) {
                    $violations[] = "Klaim skill '{$skill}' tidak tercantum di profil kandidat (halusinasi).";
                }
            }
        }

        // 6. Word count check (80 - 180 words)
        $words = preg_split('/\s+/u', trim($body), -1, PREG_SPLIT_NO_EMPTY);
        $wordCount = is_array($words) ? count($words) : 0;

        if ($wordCount < 80) {
            $violations[] = "Jumlah kata ({$wordCount} kata) kurang dari batas minimal 80 kata.";
        } elseif ($wordCount > 180) {
            $violations[] = "Jumlah kata ({$wordCount} kata) melebihi batas maksimal 180 kata.";
        }

        $isValid = empty($violations);

        return [
            'is_valid' => $isValid,
            'reason' => $isValid ? null : implode(' | ', $violations),
            'violations' => $violations,
            'word_count' => $wordCount,
        ];
    }
}
