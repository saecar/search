<?php

namespace App\Console\Commands;

use App\Models\OutreachMessage;
use App\Models\Profile;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PruneExpiredCvFilesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cv:prune-retention 
                            {--days= : Retention days threshold (default: config CV_RETENTION_DAYS or 30)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Prune uploaded CV files older than retention policy (default: 30 days) to protect user privacy.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('ai.cv_retention_days', 30));
        $cutoff = Carbon::now()->subDays($days);

        $expiredProfiles = Profile::whereNotNull('cv_path')
            ->where('updated_at', '<=', $cutoff)
            ->whereDoesntHave('user.outreachMessages', function ($query): void {
                $query->whereIn('status', [
                    OutreachMessage::STATUS_QUEUED,
                    OutreachMessage::STATUS_SENDING,
                ]);
            })
            ->get();

        if ($expiredProfiles->isEmpty()) {
            $this->info("Tidak ada berkas CV yang kedaluwarsa (> {$days} hari).");

            return self::SUCCESS;
        }

        $count = 0;
        foreach ($expiredProfiles as $profile) {
            $cvPath = $profile->cv_path;
            if ($cvPath && Storage::disk('local')->exists($cvPath)) {
                Storage::disk('local')->delete($cvPath);
            }

            $profile->update([
                'cv_path' => null,
                'cv_scan_status' => 'expired',
            ]);

            Log::info("Berkas CV profile #{$profile->id} dihapus otomatis karena melebihi batas retensi {$days} hari.");
            $count++;
        }

        $this->info("Berhasil membersihkan {$count} berkas CV yang melebihi retensi {$days} hari.");

        return self::SUCCESS;
    }
}
