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
                            {--provider=gemini : Target provider to test (default: gemini)} 
                            {--list-models : List available Gemini Flash models using the configured API key}
                            {--force : Force execution without interactive confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Opt-in smoke test that makes ONE real AI API call with dummy data (NO emails sent).';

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

        $apiKey = (string) config('ai.gemini.api_key');

        // Feature: --list-models option
        if ($this->option('list-models')) {
            if (empty($apiKey)) {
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
                $this->displayCategorizedError($e->getMessage());

                return self::FAILURE;
            }
        }

        if (! $this->option('force') && ! $this->confirm('Lanjutkan pemanggilan API AI sungguhan?', false)) {
            $this->info('Smoke test AI dibatalkan.');

            return self::SUCCESS;
        }

        $targetProvider = strtolower(trim((string) $this->option('provider')));
        if ($targetProvider !== 'gemini') {
            $this->warn("Proyek ini telah distandardisasi Gemini-only. Mengalihkan provider ke 'gemini'.");
            $targetProvider = 'gemini';
        }

        if (empty($apiKey)) {
            $this->error('[DIAGNOSIS: KEY BELUM DIISI] GEMINI_API_KEY kosong di .env. Silakan isi API key terlebih dahulu.');

            return self::FAILURE;
        }

        $model = (string) config('ai.gemini.model');
        $this->newLine();
        $this->info("--> Menguji AI Provider [{$targetProvider}]...");
        $this->line("    Model Terkonfigurasi: {$model}");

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
            $provider = $aiManager->provider($targetProvider);
            $result = $provider->generateDraft($dummyProfile, $dummyCompany);

            $elapsed = round(microtime(true) - $start, 2);

            $this->info("    [OK] Sukses dalam {$elapsed} detik!");
            $this->line("    Subjek: \"{$result['subjek']}\"");
            $this->line('    Isi    : '.mb_substr($result['isi'], 0, 120).'...');
            $this->line("    Model Terpakai: {$result['model']}");

            $this->newLine();
            $this->info('Smoke test Gemini AI berhasil merespons dengan format yang valid!');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $elapsed = round(microtime(true) - $start, 2);
            $this->error("    [GAGAL] ({$elapsed}s)");
            $this->displayCategorizedError($e->getMessage());

            return self::FAILURE;
        }
    }

    protected function displayCategorizedError(string $rawMessage): void
    {
        if (str_contains($rawMessage, '404') || str_contains($rawMessage, 'NOT_FOUND') || str_contains($rawMessage, 'tidak ditemukan')) {
            $this->error('    [DIAGNOSIS: MODEL TIDAK DITEMUKAN]');
            $this->line('    Model yang Anda minta tidak tersedia atau telah dideprecasi oleh Google.');
            $this->line('    Solusi: Jalankan "php artisan ai:smoke --list-models" untuk melihat model yang tersedia.');
        } elseif (str_contains($rawMessage, '429') || str_contains($rawMessage, 'RESOURCE_EXHAUSTED') || str_contains($rawMessage, 'kuota terlampaui')) {
            $this->error('    [DIAGNOSIS: KENA RATE LIMIT / KUOTA]');
            $this->line('    Permintaan melebihi batas RPM/RPD Google Gemini API untuk key Anda.');
            $this->line('    Solusi: Tunggu beberapa saat atau sesuaikan GEMINI_RPM di .env.');
        } elseif (str_contains($rawMessage, '401') || str_contains($rawMessage, '403') || str_contains($rawMessage, 'API Key')) {
            $this->error('    [DIAGNOSIS: KEY TIDAK VALID / DITOLAK]');
            $this->line('    Kredensial API key ditolak oleh Google API.');
        } elseif (str_contains($rawMessage, '503') || str_contains($rawMessage, '500') || str_contains($rawMessage, 'overload') || str_contains($rawMessage, 'high demand')) {
            $this->error('    [DIAGNOSIS: SERVER OVERLOAD / TEMPORARY ERROR]');
            $this->line('    Model Gemini sedang mengalami lonjakan beban sementara. Fallback model dapat digunakan.');
        } else {
            $this->error("    [DETAIL ERROR]: {$rawMessage}");
        }
    }
}
