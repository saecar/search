<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\AiProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ClaudeProvider implements AiProvider
{
    public function __construct(
        protected string $apiKey,
        protected string $model,
        protected string $version = '2023-06-01',
        protected string $baseUrl = 'https://api.anthropic.com/v1',
        protected int $timeout = 30
    ) {}

    public function getName(): string
    {
        return 'claude';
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

        $messages = [
            [
                'role' => 'user',
                'content' => [
                    [
                        'type' => 'document',
                        'source' => [
                            'type' => 'base64',
                            'media_type' => 'application/pdf',
                            'data' => $pdfData,
                        ],
                    ],
                    [
                        'type' => 'text',
                        'text' => $config['prompt'],
                    ],
                ],
            ],
        ];

        $result = $this->callMessages($messages, $config['system'], 'extract_cv', $config['schema']);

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

        $prompt = $config['prompt']."\n\n";
        $prompt .= 'PROFIL PELAMAR:\n'.json_encode($profile, JSON_UNESCAPED_UNICODE)."\n\n";
        $prompt .= 'DAFTAR PERUSAHAAN:\n'.json_encode($companies, JSON_UNESCAPED_UNICODE);

        $messages = [
            [
                'role' => 'user',
                'content' => $prompt,
            ],
        ];

        // Claude tool schema needs object wrapper if root is array
        $toolSchema = [
            'type' => 'object',
            'properties' => [
                'matches' => $config['schema'],
            ],
            'required' => ['matches'],
        ];

        $result = $this->callMessages($messages, $config['system'], 'match_companies', $toolSchema);
        $matches = $result['matches'] ?? $result;

        if (! is_array($matches)) {
            throw new RuntimeException('Claude output bukan array untuk match companies.');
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
        }, $matches);
    }

    public function generateDraft(array $profile, array $company): array
    {
        $config = json_decode((string) file_get_contents(resource_path('prompts/draft_outreach.json')), true);

        $prompt = $config['prompt']."\n\n";
        $prompt .= 'PROFIL PELAMAR:\n'.json_encode($profile, JSON_UNESCAPED_UNICODE)."\n\n";
        $prompt .= 'PERUSAHAAN TUJUAN:\n'.json_encode($company, JSON_UNESCAPED_UNICODE);

        $messages = [
            [
                'role' => 'user',
                'content' => $prompt,
            ],
        ];

        $result = $this->callMessages($messages, $config['system'], 'generate_draft', $config['schema']);

        return [
            'subjek' => (string) ($result['subjek'] ?? ''),
            'isi' => (string) ($result['isi'] ?? ''),
            'provider' => $this->getName(),
            'model' => $this->getModel(),
        ];
    }

    /**
     * @param  array<int, mixed>  $messages
     * @param  array<string, mixed>  $schema
     */
    protected function callMessages(array $messages, string $systemPrompt, string $toolName, array $schema): mixed
    {
        $endpoint = rtrim($this->baseUrl, '/').'/messages';

        $payload = [
            'model' => $this->model,
            'max_tokens' => 2048,
            'system' => $systemPrompt,
            'messages' => $messages,
            'tools' => [
                [
                    'name' => $toolName,
                    'description' => 'Extract structured response according to schema',
                    'input_schema' => $schema,
                ],
            ],
            'tool_choice' => [
                'type' => 'tool',
                'name' => $toolName,
            ],
        ];

        $response = Http::timeout($this->timeout)
            ->withHeaders([
                'x-api-key' => $this->apiKey,
                'anthropic-version' => $this->version,
                'content-type' => 'application/json',
            ])
            ->post($endpoint, $payload);

        if (! $response->successful()) {
            Log::error('Claude API Error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new RuntimeException("Claude API error ({$response->status()}): {$response->body()}");
        }

        $data = $response->json();
        $content = $data['content'] ?? [];

        foreach ($content as $block) {
            if (($block['type'] ?? '') === 'tool_use' && ($block['name'] ?? '') === $toolName) {
                Log::info('Claude AI call success (tool_use)', [
                    'model' => $this->model,
                    'usage' => $data['usage'] ?? [],
                ]);

                return $block['input'];
            }
        }

        // Fallback: check text block if tool_use was not returned
        foreach ($content as $block) {
            if (($block['type'] ?? '') === 'text' && ! empty($block['text'])) {
                $decoded = json_decode($block['text'], true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        throw new RuntimeException('Claude API tidak mengembalikan tool_use atau output JSON yang valid.');
    }
}
