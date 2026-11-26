<?php

namespace App\Jobs;

use App\Models\OutreachMessage;
use App\Models\SendLog;
use App\Services\GmailService;
use App\Support\LogMasker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SendOutreachJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Tries is set to 1 so worker tries do not conflict with application-level retry logic.
     */
    public int $tries = 1;

    public int $uniqueFor = 600;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 180, 360];

    public function __construct(
        public int $outreachMessageId
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->outreachMessageId;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->outreachMessageId))->dontRelease()];
    }

    public function handle(GmailService $gmailService): void
    {
        // 1. Atomic claim: UPDATE ... WHERE status='queued'
        $affected = OutreachMessage::where('id', $this->outreachMessageId)
            ->where('status', OutreachMessage::STATUS_QUEUED)
            ->update([
                'status' => OutreachMessage::STATUS_SENDING,
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            Log::info("Outreach message #{$this->outreachMessageId} could not be atomically claimed from 'queued'. Skipping.");

            return;
        }

        /** @var OutreachMessage $message */
        $message = OutreachMessage::with(['company', 'user.googleToken', 'user.profile'])
            ->findOrFail($this->outreachMessageId);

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

        // Daily quota check per account in APP_TIMEZONE (counting sent today)
        $timezone = (string) config('app.timezone', 'UTC');
        $todayStart = Carbon::now($timezone)->startOfDay();
        $dailyLimit = (int) config('automation.daily_limit', 25);

        $sentToday = OutreachMessage::where('user_id', $user->id)
            ->where('status', OutreachMessage::STATUS_SENT)
            ->where('sent_at', '>=', $todayStart)
            ->count();

        if ($sentToday >= $dailyLimit) {
            Log::warning("User #{$user->id} reached daily quota ({$sentToday}/{$dailyLimit}). Reverting message #{$message->id} to queued.");
            $message->update(['status' => OutreachMessage::STATUS_QUEUED]);

            return;
        }

        $message->increment('attempts');
        $attempt = $message->attempts;

        // Attachment handling: CV PDF attachment is mandatory for outreach
        $cvPath = $user->profile?->cv_path;
        $fullCvPath = null;
        if (is_string($cvPath) && $cvPath !== '') {
            $diskPath = Storage::disk('local')->path($cvPath);
            if (Storage::disk('local')->exists($cvPath) && file_exists($diskPath)) {
                $fullCvPath = $diskPath;
            } elseif (file_exists($cvPath)) {
                $fullCvPath = $cvPath;
            }
        }

        if ($fullCvPath === null) {
            Log::warning("Outreach #{$message->id} halted before sending: CV attachment file is missing or not available.");

            $message->update([
                'status' => OutreachMessage::STATUS_NEEDS_REVIEW,
                'error' => 'Memerlukan review manual: file lampiran CV tidak ditemukan.',
            ]);

            SendLog::create([
                'outreach_message_id' => $message->id,
                'attempt' => $attempt,
                'result' => 'needs_review',
                'error' => 'File lampiran CV tidak ditemukan.',
            ]);

            return;
        }

        // 2. Outreach Mode evaluation (dry_run | allowlist | live)
        $mode = (string) config('automation.mode', 'dry_run');
        $targetEmail = strtolower(trim((string) $company->email));
        $maskedEmail = LogMasker::maskEmail($targetEmail);

        if ($mode === 'dry_run') {
            Log::info("[DRY RUN] Outreach #{$message->id} simulated.", ['recipient' => $maskedEmail]);

            $message->update([
                'status' => OutreachMessage::STATUS_SENT,
                'sent_at' => now(),
                'error' => null,
            ]);

            SendLog::create([
                'outreach_message_id' => $message->id,
                'attempt' => $attempt,
                'result' => 'dry_run',
                'error' => null,
            ]);

            return;
        }

        if ($mode === 'allowlist') {
            $allowlist = array_map(fn ($e) => strtolower(trim((string) $e)), (array) config('automation.allowed_recipients', []));
            if (! in_array($targetEmail, $allowlist, true)) {
                Log::info('[ALLOWLIST] Recipient is not in OUTREACH_ALLOWED_RECIPIENTS. Skipping dispatch.', ['recipient' => $maskedEmail]);

                $message->update([
                    'status' => OutreachMessage::STATUS_SENT,
                    'sent_at' => now(),
                    'error' => 'Skipped: recipient not in allowlist',
                ]);

                SendLog::create([
                    'outreach_message_id' => $message->id,
                    'attempt' => $attempt,
                    'result' => 'allowlist_skipped',
                    'error' => null,
                ]);

                return;
            }
        }

        if ($mode === 'live' && ! app()->isProduction()) {
            Log::warning('[SAFETY GUARD] OUTREACH_MODE=live was set in non-production environment. Downgrading to dry_run.');

            $message->update([
                'status' => OutreachMessage::STATUS_SENT,
                'sent_at' => now(),
                'error' => null,
            ]);

            SendLog::create([
                'outreach_message_id' => $message->id,
                'attempt' => $attempt,
                'result' => 'dry_run_safety_fallback',
                'error' => null,
            ]);

            return;
        }

        // 3. Live transmission with Gmail API
        try {
            $gmailService->sendOutreach(
                token: $token,
                toEmail: $company->email,
                subject: $message->subject,
                body: $message->body,
                cvAttachmentPath: $fullCvPath
            );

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

            Log::info("Outreach #{$message->id} sent successfully.", ['recipient' => $maskedEmail]);
        } catch (Throwable $e) {
            $errorMsg = $e->getMessage();
            $maxAttempts = (int) config('automation.max_attempts', 3);

            // Ambiguous failure / timeout check
            $isAmbiguous = str_contains(strtolower($errorMsg), 'timeout')
                || str_contains(strtolower($errorMsg), 'timed out')
                || str_contains(strtolower($errorMsg), 'curl error 28')
                || str_contains(strtolower($errorMsg), 'ambiguous');

            if ($isAmbiguous) {
                // Timeout after request sent: DO NOT retry automatically, set needs_review
                Log::warning("Ambiguous timeout on Outreach #{$message->id}. Setting status to needs_review.");

                $message->update([
                    'status' => OutreachMessage::STATUS_NEEDS_REVIEW,
                    'error' => "Memerlukan review manual (respons ambigu / timeout): {$errorMsg}",
                ]);

                SendLog::create([
                    'outreach_message_id' => $message->id,
                    'attempt' => $attempt,
                    'result' => 'needs_review',
                    'error' => $errorMsg,
                ]);

                return;
            }

            // Guaranteed-not-sent failure (e.g. 429, 5xx, or pre-send auth failure)
            SendLog::create([
                'outreach_message_id' => $message->id,
                'attempt' => $attempt,
                'result' => 'failed',
                'error' => $errorMsg,
            ]);

            if ($attempt >= $maxAttempts) {
                $message->update([
                    'status' => OutreachMessage::STATUS_FAILED,
                    'error' => "Gagal setelah {$attempt} percobaan: {$errorMsg}",
                ]);
            } else {
                // Revert to queued so it can be retried cleanly
                $message->update([
                    'status' => OutreachMessage::STATUS_QUEUED,
                    'error' => "Percobaan ke-{$attempt} gagal: {$errorMsg}",
                ]);

                $delaySeconds = $this->backoff[$attempt - 1] ?? 180;
                self::dispatch($message->id)->delay(now()->addSeconds($delaySeconds));
            }
        }
    }
}
