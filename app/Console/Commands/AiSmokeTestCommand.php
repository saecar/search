<?php

namespace App\Console\Commands;

use App\Services\Ai\AiManager;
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
                            {--force : Force execution without interactive confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Opt-in smoke test that makes ONE real AI API call with dummy data per provider (NO emails sent).';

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

        $allSuccess = true;

        foreach ($providers as $providerName) {
            $this->newLine();
            $this->info("--> Menguji AI Provider [{$providerName}]...");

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

            $start = microtime(true);

            try {
                $provider = $aiManager->provider($providerName);
                $result = $provider->generateDraft($dummyProfile, $dummyCompany);

                $elapsed = round(microtime(true) - $start, 2);

                $this->info("    [OK] Sukses dalam {$elapsed} detik!");
                $this->line("    Subjek: \"{$result['subjek']}\"");
                $this->line('    Isi    : '.mb_substr($result['isi'], 0, 120).'...');
                $this->line("    Model Terpakai: {$result['model']}");
                $ucProvider = ucfirst($providerName);
                $this->info("    Smoke test {$ucProvider} AI berhasil merespons dengan format yang valid!");
            } catch (Throwable $e) {
                $elapsed = round(microtime(true) - $start, 2);
                $this->error("    [GAGAL] ({$elapsed}s)");
                $this->displayCategorizedError($e->getMessage(), $providerName);
                $allSuccess = false;
            }
        }

        return $allSuccess ? self::SUCCESS : self::FAILURE;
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
