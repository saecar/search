<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Http\Controllers\Controller;
use App\Models\OutreachMessage;
use App\Models\SendLog;
use App\Models\User;
use App\Services\GmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

class QueueStatusController extends Controller
{
    /**
     * Get queue status, mode warnings, daily quota progress, exact counts per outreach status, and recent logs.
     *
     * Status `simulated` marks outreach messages evaluated only in `dry_run`, `dry_run_safety_fallback`, or `allowlist_skipped`
     * mode without ever contacting Gmail API or consuming daily sending quota. Simulated messages can be requeued via
     * `php artisan outreach:requeue-simulated` after switching to an active sending mode.
     */
    public function index(Request $request, GmailService $gmailService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $modeInfo = $gmailService->resolveOutreachMode();
        $timezone = (string) config('app.timezone', 'UTC');
        $todayStart = Carbon::now($timezone)->startOfDay();
        $dailyLimit = (int) config('automation.daily_limit', 25);

        $sentToday = OutreachMessage::where('user_id', $user->id)
            ->where('status', OutreachMessage::STATUS_SENT)
            ->where('sent_at', '>=', $todayStart)
            ->count();

        $remainingToday = (int) max(0, $dailyLimit - $sentToday);

        $counts = OutreachMessage::where('user_id', $user->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $draftCount = (int) ($counts[OutreachMessage::STATUS_DRAFT] ?? 0);
        $queuedCount = (int) ($counts[OutreachMessage::STATUS_QUEUED] ?? 0);
        $sendingCount = (int) ($counts[OutreachMessage::STATUS_SENDING] ?? 0);
        $sentTotal = (int) ($counts[OutreachMessage::STATUS_SENT] ?? 0);
        $simulatedTotal = (int) ($counts[OutreachMessage::STATUS_SIMULATED] ?? 0);
        $failedCount = (int) ($counts[OutreachMessage::STATUS_FAILED] ?? 0);
        $needsReviewCount = (int) ($counts[OutreachMessage::STATUS_NEEDS_REVIEW] ?? 0);
        $invalidCount = (int) ($counts[OutreachMessage::STATUS_INVALID] ?? 0);

        $recentLogs = SendLog::whereHas('outreachMessage', fn ($q) => $q->where('user_id', $user->id))
            ->with(['outreachMessage.company'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (SendLog $log) => [
                'id' => $log->id,
                'outreach_message_id' => $log->outreach_message_id,
                'company_nama' => $log->outreachMessage?->company?->nama,
                'company_email' => $log->outreachMessage?->company?->email,
                'attempt' => $log->attempt,
                'result' => $log->result,
                'error' => $log->error,
                'created_at' => $log->created_at?->toISOString(),
            ]);

        return response()->json([
            'configured_mode' => $modeInfo['configured_mode'],
            'effective_mode' => $modeInfo['effective_mode'],
            'warning' => $modeInfo['warning'],
            'daily_limit' => $dailyLimit,
            'sent_today' => $sentToday,
            'remaining_today' => $remainingToday,
            'timezone' => $timezone,
            'draft_count' => $draftCount,
            'queued_count' => $queuedCount,
            'sending_count' => $sendingCount,
            'sent_total' => $sentTotal,
            /**
             * Total pesan berstatus simulated (dry_run, dry_run_safety_fallback, atau allowlist_skipped): hanya simulasi lokal tanpa panggilan Gmail API, tidak memakai kuota harian, dan dapat di-requeue ke queued via artisan outreach:requeue-simulated.
             */
            'simulated_total' => $simulatedTotal,
            'failed_count' => $failedCount,
            'needs_review_count' => $needsReviewCount,
            'invalid_count' => $invalidCount,
            /**
             * Rincian jumlah pesan outreach per status untuk user saat ini.
             */
            'status_counts' => [
                /** Jumlah pesan berstatus draft (belum disetujui masuk antrean). */
                OutreachMessage::STATUS_DRAFT => $draftCount,
                /** Jumlah pesan berstatus queued (siap dikirim oleh worker/outreach:send). */
                OutreachMessage::STATUS_QUEUED => $queuedCount,
                /** Jumlah pesan berstatus sending (sedang diproses oleh SendOutreachJob; mengunci pengiriman ulang). */
                OutreachMessage::STATUS_SENDING => $sendingCount,
                /** Jumlah pesan berstatus sent (email sudah benar-benar terkirim melalui Gmail API; final). */
                OutreachMessage::STATUS_SENT => $sentTotal,
                /** Jumlah pesan berstatus simulated (hasil dry_run, dry_run_safety_fallback, atau allowlist_skipped; email tidak terkirim ke Gmail dan dapat dikembalikan ke antrean dengan outreach:requeue-simulated). */
                OutreachMessage::STATUS_SIMULATED => $simulatedTotal,
                /** Jumlah pesan berstatus failed (gagal setelah batas percobaan maksimal). */
                OutreachMessage::STATUS_FAILED => $failedCount,
                /** Jumlah pesan berstatus needs_review (membutuhkan peninjauan manual, misal CV hilang atau timeout ambigu; mengunci pengiriman ulang). */
                OutreachMessage::STATUS_NEEDS_REVIEW => $needsReviewCount,
                /** Jumlah pesan berstatus invalid (draft tidak lolos linter kualitas). */
                OutreachMessage::STATUS_INVALID => $invalidCount,
            ],
            'recent_logs' => $recentLogs,
        ]);
    }

    /**
     * Trigger immediate sending of queued messages.
     */
    public function sendNow(Request $request): JsonResponse
    {
        Artisan::call('outreach:send');
        $output = Artisan::output();

        return response()->json([
            'message' => 'Proses pengiriman pesan antrean telah dipicu.',
            'output' => trim($output),
        ]);
    }
}
