<?php

namespace App\Jobs;

use App\Models\OutreachMessage;
use App\Models\SendLog;
use App\Services\GmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SendOutreachJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 180, 360];

    public function __construct(
        public int $outreachMessageId
    ) {}

    public function handle(GmailService $gmailService): void
    {
        /** @var OutreachMessage $message */
        $message = OutreachMessage::with(['company', 'user.googleToken', 'user.profile'])
            ->findOrFail($this->outreachMessageId);

        // Status 'sent' is strictly read-only
        if ($message->status === OutreachMessage::STATUS_SENT) {
            Log::info("Outreach message #{$message->id} is already sent. Skipping.");

            return;
        }

        $user = $message->user;
        $company = $message->company;

        if (empty($company->email)) {
            $message->update([
                'status' => OutreachMessage::STATUS_FAILED,
                'error' => 'Perusahaan tidak memiliki alamat email yang valid.',
            ]);

            return;
        }

        $token = $user->googleToken;
        if (! $token) {
            $message->update([
                'status' => OutreachMessage::STATUS_FAILED,
                'error' => 'Akun Google/Gmail user belum terhubung via OAuth.',
            ]);

            return;
        }

        // Daily quota check per account in APP_TIMEZONE
        $timezone = (string) config('app.timezone', 'UTC');
        $todayStart = Carbon::now($timezone)->startOfDay();
        $dailyLimit = (int) config('automation.daily_limit', 25);

        $sentToday = OutreachMessage::where('user_id', $user->id)
            ->where('status', OutreachMessage::STATUS_SENT)
            ->where('sent_at', '>=', $todayStart)
            ->count();

        if ($sentToday >= $dailyLimit) {
            Log::warning("User #{$user->id} has reached daily outreach quota ({$sentToday}/{$dailyLimit}) in timezone {$timezone}. Message #{$message->id} kept queued.");

            return;
        }

        $message->increment('attempts');
        $attempt = $message->attempts;

        // Attachment handling
        $cvPath = $user->profile?->cv_path;
        $fullCvPath = null;
        if ($cvPath) {
            $fullCvPath = Storage::disk('local')->path($cvPath);
            if (! file_exists($fullCvPath) && file_exists($cvPath)) {
                $fullCvPath = $cvPath;
            }
        }

        try {
            $gmailService->sendOutreach(
                token: $token,
                toEmail: $company->email,
                subject: $message->subject,
                body: $message->body,
                cvAttachmentPath: $fullCvPath
            );

            // Status "sent" is ONLY set AFTER Gmail API succeeds
            $message->update([
                'status' => OutreachMessage::STATUS_SENT,
                'sent_at' => now(),
                'error' => null,
            ]);

            SendLog::create([
                'outreach_message_id' => $message->id,
                'attempt' => $attempt,
                'result' => 'success',
                'error' => null,
            ]);

            Log::info("Outreach #{$message->id} sent to {$company->email} successfully.");
        } catch (Throwable $e) {
            $maxAttempts = (int) config('automation.max_attempts', 3);
            $errorMsg = $e->getMessage();

            SendLog::create([
                'outreach_message_id' => $message->id,
                'attempt' => $attempt,
                'result' => 'failed',
                'error' => $errorMsg,
            ]);

            if ($attempt >= $maxAttempts) {
                // Permanently failed on this record (do not create new record)
                $message->update([
                    'status' => OutreachMessage::STATUS_FAILED,
                    'error' => "Gagal setelah {$attempt} percobaan: {$errorMsg}",
                ]);
            } else {
                $message->update([
                    'error' => "Percobaan ke-{$attempt} gagal: {$errorMsg}",
                ]);

                // Rethrow to trigger queue retry with backoff
                throw $e;
            }
        }
    }
}
