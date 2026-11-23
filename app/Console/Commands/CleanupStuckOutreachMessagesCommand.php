<?php

namespace App\Console\Commands;

use App\Models\OutreachMessage;
use App\Models\SendLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class CleanupStuckOutreachMessagesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'outreach:cleanup-stuck 
                            {--threshold-minutes=15 : Minutes before a sending message is considered stuck}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up outreach messages stuck in sending status older than 15 minutes to needs_review.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $thresholdMinutes = max(1, (int) $this->option('threshold-minutes'));
        $cutoffTime = Carbon::now()->subMinutes($thresholdMinutes);

        $stuckMessages = OutreachMessage::where('status', OutreachMessage::STATUS_SENDING)
            ->where('updated_at', '<=', $cutoffTime)
            ->get();

        if ($stuckMessages->isEmpty()) {
            $this->info("Tidak ada pesan outreach yang macet dalam status 'sending' (> {$thresholdMinutes} menit).");

            return self::SUCCESS;
        }

        $count = 0;
        foreach ($stuckMessages as $message) {
            $message->update([
                'status' => OutreachMessage::STATUS_NEEDS_REVIEW,
                'error' => "Pesan macet dalam status 'sending' lebih lama dari {$thresholdMinutes} menit. Dialihkan ke needs_review untuk verifikasi manual.",
            ]);

            SendLog::create([
                'outreach_message_id' => $message->id,
                'attempt' => $message->attempts,
                'result' => 'needs_review',
                'error' => "Stuck in sending status > {$thresholdMinutes} minutes",
            ]);

            Log::warning("Pesan outreach #{$message->id} (Company #{$message->company_id}, User #{$message->user_id}) macet dalam status 'sending' > {$thresholdMinutes} menit. Dialihkan ke needs_review.");
            $count++;
        }

        $this->info("Berhasil mengalihkan {$count} pesan outreach macet ke status 'needs_review'.");

        return self::SUCCESS;
    }
}
