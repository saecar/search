<?php

namespace App\Console\Commands;

use App\Services\Ai\AiManager;
use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\GeminiProvider;
use Illuminate\Console\Command;
use Throwable;

class AiSmokeTestCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ai:smoke 
                            {--provider=gemini : Target provider to test: gemini, claude, or all (default: gemini)} 
                            {--list-models : List available Gemini Flash models using the configured API key}
                            {--all : Execute real calls for all AI capabilities (scanCv, matchCompanies, generateDraft) with schema validation}
                            {--force : Force execution without interactive confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Opt-in smoke test that makes real AI API calls with dummy data per provider (NO emails sent, NO DB persistence).';

    /**
     * Execute the console command.
     */
    public function handle(AiManager $aiManager): int
    {
        $this->warn('================================================================');
        $this->warn(' PERINGATAN: SMOKE TEST AI SUNGGUHAN (OPT-IN)                    ');
        $this->warn(' Perintah ini memanggil API AI sungguhan menggunakan API Key.  ');
        $this->warn(' Pengujian ini HANYA menguji response AI dan TIDAK MENGIRIM EMAIL.');
        $this->warn('================================================================');

        $geminiApiKey = (string) config('ai.gemini.api_key');

        // Feature: --list-models option
        if ($this->option('list-models')) {
            if (empty($geminiApiKey)) {
                $this->error('[DIAGNOSIS: KEY BELUM DIISI] GEMINI_API_KEY belum diisi di environment (.env).');

                return self::FAILURE;
            }

            $this->info('Mengambil daftar model Flash aktif dari Google Gemini API...');

            try {
                /** @var GeminiProvider $provider */
                $provider = $aiManager->provider('gemini');
                $models = $provider->listFlashModels();

                if (empty($models)) {
                    $this->warn('Tidak ditemukan model Flash pada API key ini.');

                    return self::SUCCESS;
                }

                $this->table(['ID Model (Gunakan di GEMINI_MODEL)', 'Nama Tampilan', 'Deskripsi'], array_map(fn ($m) => [
                    $m['id'],
                    $m['name'],
                    mb_substr($m['description'], 0, 75).'...',
                ], $models));

                return self::SUCCESS;
            } catch (Throwable $e) {
                $this->displayCategorizedError($e->getMessage(), 'gemini');

                return self::FAILURE;
            }
        }

        if (! $this->option('force') && ! $this->confirm('Lanjutkan pemanggilan API AI sungguhan?', false)) {
            $this->info('Smoke test AI dibatalkan.');

            return self::SUCCESS;
        }

        $target = strtolower(trim((string) $this->option('provider')));
        $providers = match ($target) {
            'all' => ['gemini', 'claude'],
            'claude' => ['claude'],
            default => ['gemini'],
        };

        $runAll = (bool) $this->option('all');
        $allSuccess = true;

        foreach ($providers as $providerName) {
            $this->newLine();
            $this->info("--> Menguji AI Provider [{$providerName}]".($runAll ? ' (Suite Lengkap: scanCv, matchCompanies, generateDraft)...' : '...'));

            $apiKey = (string) config("ai.{$providerName}.api_key");
            $model = (string) config("ai.{$providerName}.model");

            $this->line("    Model Terkonfigurasi: {$model}");

            if (empty($apiKey)) {
                $envName = $providerName === 'claude' ? 'ANTHROPIC_API_KEY' : 'GEMINI_API_KEY';
                $this->warn("    [DIAGNOSIS: KEY BELUM DIISI] {$envName} belum diisi di environment (.env).");
                $this->line("    Panggilan API sungguhan ke {$providerName} dilewati karena kunci belum disediakan.");
                $allSuccess = false;

                continue;
            }

            try {
                $provider = $aiManager->provider($providerName);

                if ($runAll) {
                    $providerSuccess = $this->runFullCapabilitySuite($provider, $providerName);
                    if (! $providerSuccess) {
                        $allSuccess = false;
                    }
                } else {
                    $providerSuccess = $this->runSingleDraftCheck($provider, $providerName);
                    if (! $providerSuccess) {
                        $allSuccess = false;
                    }
                }
            } catch (Throwable $e) {
                $this->error('    [GAGAL INISIALISASI PROVIDER]');
                $this->displayCategorizedError($e->getMessage(), $providerName);
                $allSuccess = false;
            }
        }

        return $allSuccess ? self::SUCCESS : self::FAILURE;
    }

    protected function runSingleDraftCheck(AiProvider $provider, string $providerName): bool
    {
        $dummyProfile = [
            'nama' => 'Budi Santoso',
            'jurusan' => 'Rekayasa Perangkat Lunak',
            'skills' => ['Laravel', 'PostgreSQL', 'Docker'],
            'ringkasan' => 'Mahasiswa tingkat akhir dengan minat backend engineering.',
        ];

        $dummyCompany = [
            'id' => 9999,
            'nama_pt' => 'PT Solusi Teknologi Nusantara',
            'bidang' => 'Sistem Informasi & Cloud',
            'deskripsi' => 'Perusahaan konsultan IT dan cloud architecture.',
        ];

        $start = microtime(true);

        try {
            $result = $provider->generateDraft($dummyProfile, $dummyCompany);
            $elapsed = round(microtime(true) - $start, 2);

            $this->validateDraftSchema($result);

            $this->info("    [OK] generateDraft sukses dalam {$elapsed} detik!");
            $this->line("    Subjek: \"{$result['subjek']}\"");
            $this->line('    Isi    : '.mb_substr($result['isi'], 0, 120).'...');
            $this->line("    Model Terpakai: {$result['model']}");
            $ucProvider = ucfirst($providerName);
            $this->info("    Smoke test {$ucProvider} AI berhasil merespons dengan format yang valid!");

            return true;
        } catch (Throwable $e) {
            $elapsed = round(microtime(true) - $start, 2);
            $this->error("    [GAGAL] ({$elapsed}s)");
            $this->displayCategorizedError($e->getMessage(), $providerName);

            return false;
        }
    }

    protected function runFullCapabilitySuite(AiProvider $provider, string $providerName): bool
    {
        $this->line('    ------------------------------------------------------------');
        $this->line('    [1/3] Uji Coba scanCv dengan berkas PDF contoh...');
        $samplePdfPath = storage_path('testing/sample_cv.pdf');

        if (! file_exists($samplePdfPath)) {
            $this->warn("    File contoh PDF tidak ditemukan di: {$samplePdfPath}");

            return false;
        }

        $profile = [
            'nama' => 'Budi Santoso',
            'jurusan' => 'Teknik Informatika',
            'skills' => ['Laravel', 'PostgreSQL', 'Docker'],
            'ringkasan' => 'Mahasiswa tingkat akhir berfokus pada backend engineering.',
        ];

        try {
            $start = microtime(true);
            $cvResult = $provider->scanCv($samplePdfPath);
            $elapsed = round(microtime(true) - $start, 2);

            $this->validateCvScanSchema($cvResult);

            $this->info("    [OK] scanCv berhasil ({$elapsed}s)");
            $this->table(['Field', 'Hasil Ekstraksi'], [
                ['Nama', $cvResult['nama'] ?: '(tidak terdeteksi)'],
                ['Jurusan', $cvResult['jurusan'] ?: '(tidak terdeteksi)'],
                ['Skills', implode(', ', (array) ($cvResult['skills'] ?? []))],
                ['Ringkasan', mb_substr((string) ($cvResult['ringkasan'] ?? ''), 0, 100).'...'],
                ['Model', $cvResult['model'] ?? '-'],
            ]);

            if (! empty($cvResult['nama'])) {
                $profile['nama'] = $cvResult['nama'];
            }
            if (! empty($cvResult['skills'])) {
                $profile['skills'] = (array) $cvResult['skills'];
            }
        } catch (Throwable $e) {
            $this->error('    [GAGAL scanCv]');
            $this->displayCategorizedError($e->getMessage(), $providerName);

            return false;
        }

        $this->line('    ------------------------------------------------------------');
        $this->line('    [2/3] Uji Coba matchCompanies dengan 4 dummy perusahaan...');

        $dummyCompanies = [
            [
                'id' => 101,
                'nama_pt' => 'PT Solusi Cloud Nusantara',
                'bidang' => 'Cloud Computing & DevOps',
                'deskripsi' => 'Perusahaan konsultan infrastruktur cloud, Docker, dan Kubernetes.',
            ],
            [
                'id' => 102,
                'nama_pt' => 'PT Kreasi Web Media',
                'bidang' => 'Web Development',
                'deskripsi' => 'Software house spesialis Laravel, Vue, dan REST API backend.',
            ],
            [
                'id' => 103,
                'nama_pt' => 'PT Pangan Mandiri Jaya',
                'bidang' => 'Agrikultur & Pertanian',
                'deskripsi' => 'Distributor pupuk dan benih tanaman pangan nusantara.',
            ],
            [
                'id' => 104,
                'nama_pt' => 'CV Desain Visual Grafika',
                'bidang' => 'Percetakan & Desain Grafis',
                'deskripsi' => 'Layanan cetak brosur, sablon, dan desain packaging produk.',
            ],
        ];

        try {
            $start = microtime(true);
            $matchResults = $provider->matchCompanies($profile, $dummyCompanies);
            $elapsed = round(microtime(true) - $start, 2);

            $this->validateMatchSchema($matchResults, count($dummyCompanies));

            $this->info("    [OK] matchCompanies berhasil ({$elapsed}s)");
            $this->table(['Company ID', 'Skor', 'Label', 'Alasan Singkat'], array_map(fn ($m) => [
                $m['id'],
                $m['skor'],
                $m['label'],
                mb_substr((string) ($m['alasan'] ?? ''), 0, 60).'...',
            ], $matchResults));
        } catch (Throwable $e) {
            $this->error('    [GAGAL matchCompanies]');
            $this->displayCategorizedError($e->getMessage(), $providerName);

            return false;
        }

        $this->line('    ------------------------------------------------------------');
        $this->line('    [3/3] Uji Coba generateDraft dengan PT Kreasi Web Media...');

        try {
            $start = microtime(true);
            $draftResult = $provider->generateDraft($profile, $dummyCompanies[1]);
            $elapsed = round(microtime(true) - $start, 2);

            $this->validateDraftSchema($draftResult);

            $this->info("    [OK] generateDraft berhasil ({$elapsed}s)");
            $this->line("    Subjek : \"{$draftResult['subjek']}\"");
            $this->line('    Isi    : '.mb_substr($draftResult['isi'], 0, 150).'...');
            $this->line("    Model  : {$draftResult['model']}");
        } catch (Throwable $e) {
            $this->error('    [GAGAL generateDraft]');
            $this->displayCategorizedError($e->getMessage(), $providerName);

            return false;
        }

        $this->line('    ------------------------------------------------------------');
        $this->info("    [SUKSES] Seluruh kapabilitas AI ({$providerName}) valid terhadap schema JSON dan siap pakai!");

        return true;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function validateCvScanSchema(array $result): void
    {
        if (! array_key_exists('nama', $result) || ! array_key_exists('jurusan', $result) || ! array_key_exists('skills', $result) || ! array_key_exists('ringkasan', $result)) {
            throw new \RuntimeException('Schema validation failed: cv_scan missing required fields (nama, jurusan, skills, ringkasan).');
        }

        if (! is_array($result['skills'])) {
            throw new \RuntimeException('Schema validation failed: cv_scan skills must be an array.');
        }
    }

    /**
     * @param  array<int, mixed>  $results
     */
    protected function validateMatchSchema(array $results, int $expectedCount): void
    {
        if (empty($results)) {
            throw new \RuntimeException('Schema validation failed: matchCompanies returned empty array.');
        }

        foreach ($results as $item) {
            if (! is_array($item) || ! isset($item['id'], $item['skor'], $item['label'], $item['alasan'])) {
                throw new \RuntimeException('Schema validation failed: company_match items must contain id, skor, label, and alasan.');
            }

            if (! in_array($item['label'], ['cocok', 'ragu', 'tidak_cocok'], true)) {
                throw new \RuntimeException("Schema validation failed: invalid label [{$item['label']}].");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function validateDraftSchema(array $result): void
    {
        if (empty($result['subjek']) || empty($result['isi'])) {
            throw new \RuntimeException('Schema validation failed: draft_outreach missing subjek or isi.');
        }
    }

    protected function displayCategorizedError(string $rawMessage, string $provider = 'gemini'): void
    {
        if (str_contains($rawMessage, '404') || str_contains($rawMessage, 'NOT_FOUND') || str_contains($rawMessage, 'not_found_error') || str_contains($rawMessage, 'tidak ditemukan')) {
            $this->error('    [DIAGNOSIS: MODEL TIDAK DITEMUKAN]');
            $this->line('    Model yang Anda minta tidak tersedia atau telah dideprecasi oleh provider.');
            if ($provider === 'gemini') {
                $this->line('    Solusi: Jalankan "php artisan ai:smoke --list-models" untuk melihat model yang tersedia.');
            }
        } elseif (str_contains($rawMessage, '429') || str_contains($rawMessage, 'RESOURCE_EXHAUSTED') || str_contains($rawMessage, 'rate_limit_error') || str_contains($rawMessage, 'kuota terlampaui')) {
            $this->error('    [DIAGNOSIS: KENA RATE LIMIT / KUOTA]');
            $this->line('    Permintaan melebihi batas rate limit untuk key Anda.');
        } elseif (str_contains($rawMessage, '401') || str_contains($rawMessage, '403') || str_contains($rawMessage, 'authentication_error') || str_contains($rawMessage, 'API Key')) {
            $this->error('    [DIAGNOSIS: KEY TIDAK VALID / DITOLAK]');
            $this->line("    Kredensial API key ditolak oleh provider {$provider}.");
        } elseif (str_contains($rawMessage, '503') || str_contains($rawMessage, '500') || str_contains($rawMessage, 'overloaded_error') || str_contains($rawMessage, 'overload') || str_contains($rawMessage, 'high demand')) {
            $this->error('    [DIAGNOSIS: SERVER OVERLOAD / TEMPORARY ERROR]');
            $this->line("    Server {$provider} sedang mengalami lonjakan beban sementara.");
        } else {
            $this->error("    [DETAIL ERROR]: {$rawMessage}");
        }
    }
}
