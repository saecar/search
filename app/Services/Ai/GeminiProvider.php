<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\AiProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiProvider implements AiProvider
{
    public function __construct(
        protected string $apiKey,
        protected string $model,
        protected string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        protected int $timeout = 30
    ) {}

    public function getName(): string
    {
        return 'gemini';
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function scanCv(string $pdfPath): array
    {
        if (! file_exists($pdfPath)) {
            throw new RuntimeException("File PDF tidak ditemukan: {$pdfPath}");
        }

        $config = json_decode((string) file_get_contents(resource_path('prompts/cv_scan.json')), true);
        $pdfData = base64_encode((string) file_get_contents($pdfPath));

        $parts = [
            ['text' => $config['system']."\n\n".$config['prompt']],
            [
                'inlineData' => [
                    'mimeType' => 'application/pdf',
                    'data' => $pdfData,
                ],
            ],
        ];

        $result = $this->callGenerateContent($parts, $config['schema']);

        return [
            'nama' => (string) ($result['nama'] ?? ''),
            'jurusan' => (string) ($result['jurusan'] ?? ''),
            'skills' => array_values((array) ($result['skills'] ?? [])),
            'ringkasan' => (string) ($result['ringkasan'] ?? ''),
            'provider' => $this->getName(),
            'model' => $this->getModel(),
        ];
    }

    public function matchCompanies(array $profile, array $companies): array
    {
        $config = json_decode((string) file_get_contents(resource_path('prompts/company_match.json')), true);

        $prompt = $config['system']."\n\n".$config['prompt']."\n\n";
        $prompt .= 'PROFIL PELAMAR:\n'.json_encode($profile, JSON_UNESCAPED_UNICODE)."\n\n";
        $prompt .= 'DAFTAR PERUSAHAAN:\n'.json_encode($companies, JSON_UNESCAPED_UNICODE);

        $parts = [['text' => $prompt]];
        $result = $this->callGenerateContent($parts, $config['schema']);

        if (! is_array($result)) {
            throw new RuntimeException('Gemini output bukan array untuk match companies.');
        }

        return array_map(function ($item) {
            return [
                'id' => (int) ($item['id'] ?? 0),
                'skor' => (int) ($item['skor'] ?? 0),
                'label' => (string) ($item['label'] ?? 'ragu'),
                'alasan' => (string) ($item['alasan'] ?? ''),
                'provider' => $this->getName(),
                'model' => $this->getModel(),
            ];
        }, $result);
    }

    public function generateDraft(array $profile, array $company): array
    {
        $config = json_decode((string) file_get_contents(resource_path('prompts/draft_outreach.json')), true);

        $prompt = $config['system']."\n\n".$config['prompt']."\n\n";
        $prompt .= 'PROFIL PELAMAR:\n'.json_encode($profile, JSON_UNESCAPED_UNICODE)."\n\n";
        $prompt .= 'PERUSAHAAN TUJUAN:\n'.json_encode($company, JSON_UNESCAPED_UNICODE);

        $parts = [['text' => $prompt]];
        $result = $this->callGenerateContent($parts, $config['schema']);

        return [
            'subjek' => (string) ($result['subjek'] ?? ''),
            'isi' => (string) ($result['isi'] ?? ''),
            'provider' => $this->getName(),
            'model' => $this->getModel(),
        ];
    }

    /**
     * @param  array<int, mixed>  $parts
     * @param  array<string, mixed>  $schema
     */
    protected function callGenerateContent(array $parts, array $schema): mixed
    {
        $endpoint = rtrim($this->baseUrl, '/')."/models/{$this->model}:generateContent?key={$this->apiKey}";

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ];

        $response = Http::timeout($this->timeout)->post($endpoint, $payload);

        if (! $response->successful()) {
            Log::error('Gemini API Error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new RuntimeException("Gemini API error ({$response->status()}): {$response->body()}");
        }

        $data = $response->json();
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if ($text === null) {
            throw new RuntimeException('Gemini API tidak mengembalikan konten teks.');
        }

        $decoded = json_decode($text, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Gagal mendecode JSON dari Gemini: '.json_last_error_msg());
        }

        Log::info('Gemini AI call success', [
            'model' => $this->model,
            'usage' => $data['usageMetadata'] ?? [],
        ]);

        return $decoded;
    }
}
