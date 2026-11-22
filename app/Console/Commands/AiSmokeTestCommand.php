<?php

namespace App\Console\Commands;

use App\Services\Ai\AiManager;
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
                            {--provider= : Target provider to test (gemini, claude, or all)} 
                            {--force : Force execution without interactive confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Opt-in smoke test that makes ONE real AI API call per provider with dummy data (NO emails sent).';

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

        if (! $this->option('force') && ! $this->confirm('Lanjutkan pemanggilan API AI sungguhan?', false)) {
            $this->info('Smoke test AI dibatalkan.');

            return self::SUCCESS;
        }

        $targetProvider = strtolower(trim((string) $this->option('provider')));
        $providersToTest = match ($targetProvider) {
            'gemini' => ['gemini'],
            'claude' => ['claude'],
            default => ['gemini', 'claude'],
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

        $hasError = false;

        foreach ($providersToTest as $providerName) {
            $this->newLine();
            $this->info("--> Menguji AI Provider [{$providerName}]...");

            $apiKey = config("ai.{$providerName}.api_key");
            $model = config("ai.{$providerName}.model");

            if (empty($apiKey)) {
                $this->error("API Key untuk provider [{$providerName}] belum diatur di .env.");
                $hasError = true;

                continue;
            }

            $this->line("    Model: {$model}");
            $start = microtime(true);

            try {
                $provider = $aiManager->provider($providerName);
                $result = $provider->generateDraft($dummyProfile, $dummyCompany);

                $elapsed = round(microtime(true) - $start, 2);

                $this->info("    [OK] Sukses dalam {$elapsed} detik!");
                $this->line("    Subjek: \"{$result['subjek']}\"");
                $this->line('    Isi    : '.mb_substr($result['isi'], 0, 120).'...');
                $this->line("    Model Terpakai: {$result['model']}");
            } catch (Throwable $e) {
                $elapsed = round(microtime(true) - $start, 2);
                $this->error("    [GAGAL] ({$elapsed}s): {$e->getMessage()}");
                $hasError = true;
            }
        }

        $this->newLine();
        if ($hasError) {
            $this->warn('Smoke test selesai dengan beberapa catatan/kegagalan.');

            return self::FAILURE;
        }

        $this->info('Semua provider AI yang diuji berhasil merespons dengan format yang valid!');

        return self::SUCCESS;
    }
}
