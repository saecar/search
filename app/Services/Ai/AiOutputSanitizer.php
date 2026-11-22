<?php

namespace App\Services\Ai;

class AiOutputSanitizer
{
    /**
     * Sanitize CV Scan output before saving to database.
     *
     * @param  array{nama?: mixed, jurusan?: mixed, skills?: mixed, ringkasan?: mixed}  $data
     * @return array{nama: string, jurusan: string, skills: array<string>, ringkasan: string}
     */
    public static function sanitizeCvScan(array $data): array
    {
        $nama = self::cleanString((string) ($data['nama'] ?? ''), 255);
        $jurusan = self::cleanString((string) ($data['jurusan'] ?? ''), 255);
        $ringkasan = self::cleanMultiline((string) ($data['ringkasan'] ?? ''), 3000);

        $skills = [];
        if (! empty($data['skills']) && is_array($data['skills'])) {
            foreach ($data['skills'] as $skill) {
                $cleaned = self::cleanString((string) $skill, 100);
                if ($cleaned !== '') {
                    $skills[] = $cleaned;
                }
            }
        }

        return [
            'nama' => $nama,
            'jurusan' => $jurusan,
            'skills' => array_values(array_unique($skills)),
            'ringkasan' => $ringkasan,
        ];
    }

    /**
     * Sanitize company match results before saving to database.
     *
     * @param  array<int, array{id?: mixed, skor?: mixed, label?: mixed, alasan?: mixed, provider?: mixed, model?: mixed}>  $matches
     * @return array<int, array{id: int, skor: int, label: string, alasan: string, provider: string, model: string}>
     */
    public static function sanitizeCompanyMatches(array $matches): array
    {
        $sanitized = [];

        foreach ($matches as $item) {
            $id = (int) ($item['id'] ?? 0);
            $skor = max(0, min(100, (int) ($item['skor'] ?? 0)));
            $rawLabel = strtolower(trim((string) ($item['label'] ?? 'ragu')));

            // Enforce strict label whitelist
            $label = match ($rawLabel) {
                'cocok' => 'cocok',
                'tidak_cocok', 'tidak cocok', 'tidak' => 'tidak_cocok',
                default => 'ragu',
            };

            $alasan = self::cleanString((string) ($item['alasan'] ?? ''), 500);

            $sanitized[] = [
                'id' => $id,
                'skor' => $skor,
                'label' => $label,
                'alasan' => $alasan,
                'provider' => self::cleanString((string) ($item['provider'] ?? ''), 50),
                'model' => self::cleanString((string) ($item['model'] ?? ''), 100),
            ];
        }

        return $sanitized;
    }

    /**
     * Sanitize outreach draft output before saving to database or sending.
     *
     * @param  array{subjek?: mixed, isi?: mixed, provider?: mixed, model?: mixed}  $draft
     * @return array{subjek: string, isi: string, provider: string, model: string}
     */
    public static function sanitizeDraft(array $draft): array
    {
        $rawSubject = (string) ($draft['subjek'] ?? '');
        // CRITICAL: Strip CR and LF completely from email subject to prevent email header injection
        $subjek = str_replace(["\r", "\n", "\t"], ' ', $rawSubject);
        $subjek = self::cleanString($subjek, 255);

        // Sanitize body: strip tags, normalize newlines, limit length
        $rawBody = (string) ($draft['isi'] ?? '');
        $isi = self::cleanMultiline($rawBody, 5000);

        return [
            'subjek' => $subjek,
            'isi' => $isi,
            'provider' => self::cleanString((string) ($draft['provider'] ?? ''), 50),
            'model' => self::cleanString((string) ($draft['model'] ?? ''), 100),
        ];
    }

    /**
     * Clean single-line text: strip tags, strip control characters, collapse whitespace.
     */
    protected static function cleanString(string $input, int $maxLength): string
    {
        // Strip tags
        $clean = strip_tags($input);
        // Remove non-printable / control characters (except common punctuation and letters)
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $clean) ?? '';
        // Normalize whitespace
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $clean = trim($clean);

        return mb_substr($clean, 0, $maxLength);
    }

    /**
     * Clean multiline text: strip tags, normalize newlines to \n, remove control characters except newlines.
     */
    protected static function cleanMultiline(string $input, int $maxLength): string
    {
        // Strip tags
        $clean = strip_tags($input);
        // Normalize line breaks
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);
        // Remove control characters except tab and newline
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? '';
        // Remove excessive empty lines (more than 2 consecutive newlines)
        $clean = preg_replace("/\n{3,}/", "\n\n", $clean) ?? '';
        $clean = trim($clean);

        return mb_substr($clean, 0, $maxLength);
    }
}
