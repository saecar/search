<?php

namespace App\Console\Commands;

use App\Jobs\SendOutreachJob;
use App\Models\OutreachMessage;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendQueuedOutreachCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'outreach:send';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send queued outreach messages according to daily quota and random delays.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $whitelistEmails = config('automation.whitelist', []);
        $dailyLimit = (int) config('automation.daily_limit', 25);
        $minDelay = (int) config('automation.delay_min', 60);
        $maxDelay = (int) config('automation.delay_max', 180);
        $timezone = (string) config('app.timezone', 'UTC');

        $users = User::whereIn('email', $whitelistEmails)
            ->whereHas('googleToken')
            ->get();

        if ($users->isEmpty()) {
            $this->info('Tidak ada user whitelist dengan akun Google yang terhubung.');

            return self::SUCCESS;
        }

        $totalDispatched = 0;

        foreach ($users as $user) {
            $todayStart = Carbon::now($timezone)->startOfDay();
            $sentToday = OutreachMessage::where('user_id', $user->id)
                ->where('status', OutreachMessage::STATUS_SENT)
                ->where('sent_at', '>=', $todayStart)
                ->count();

            $remainingQuota = max(0, $dailyLimit - $sentToday);
            if ($remainingQuota <= 0) {
                $this->info("User {$user->email} telah mencapai kuota harian ({$sentToday}/{$dailyLimit}).");

                continue;
            }

            $queuedMessages = OutreachMessage::where('user_id', $user->id)
                ->where('status', OutreachMessage::STATUS_QUEUED)
                ->orderBy('queued_at')
                ->limit($remainingQuota)
                ->get();

            $cumulativeDelay = 0;

            foreach ($queuedMessages as $message) {
                $randomDelay = rand($minDelay, $maxDelay);
                $cumulativeDelay += $randomDelay;

                SendOutreachJob::dispatch($message->id)->delay(now()->addSeconds($cumulativeDelay));
                $totalDispatched++;
            }

            $this->info("User {$user->email}: {$queuedMessages->count()} pesan dijadwalkan (jeda {$minDelay}-{$maxDelay}s).");
        }

        $this->info("Total {$totalDispatched} pesan outreach berhasil dimasukkan ke antrean pengiriman.");

        return self::SUCCESS;
    }
}
