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
     * Get queue status, configured/effective outreach mode, daily quota progress, and recent send logs.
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

        $remainingToday = max(0, $dailyLimit - $sentToday);

        $counts = OutreachMessage::where('user_id', $user->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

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
            'queued_count' => (int) ($counts[OutreachMessage::STATUS_QUEUED] ?? 0),
            'draft_count' => (int) ($counts[OutreachMessage::STATUS_DRAFT] ?? 0),
            'failed_count' => (int) ($counts[OutreachMessage::STATUS_FAILED] ?? 0),
            'simulated_total' => (int) ($counts[OutreachMessage::STATUS_SIMULATED] ?? 0),
            'sent_total' => (int) ($counts[OutreachMessage::STATUS_SENT] ?? 0),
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
