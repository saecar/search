<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\UpdateDraftRequest;
use App\Http\Resources\OutreachMessageResource;
use App\Jobs\GenerateDraftJob;
use App\Models\OutreachMessage;
use App\Models\User;
use App\Services\Ai\DraftLinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DraftController extends Controller
{
    /**
     * Dispatch AI draft generation for approved/selected companies.
     */
    public function generate(Request $request): JsonResponse
    {
        $this->authorize('viewAny', OutreachMessage::class);

        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'match_ids' => ['nullable', 'array'],
            'match_ids.*' => ['integer', 'exists:company_matches,id'],
        ]);

        $matchIds = $request->input('match_ids');

        GenerateDraftJob::dispatch($user->id, $matchIds);

        return response()->json([
            'message' => 'Pembuatan draft AI sedang diproses di background queue.',
            'user_id' => $user->id,
        ], 202);
    }

    /**
     * List drafts with filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', OutreachMessage::class);

        /** @var User $user */
        $user = $request->user();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $query = OutreachMessage::where('user_id', $user->id)
            ->with('company')
            ->latest('id');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        return OutreachMessageResource::collection($query->paginate($perPage));
    }

    /**
     * Show draft details.
     */
    public function show(Request $request, int $id): OutreachMessageResource
    {
        /** @var User $user */
        $user = $request->user();

        $draft = OutreachMessage::where('user_id', $user->id)
            ->with('company')
            ->findOrFail($id);

        $this->authorize('view', $draft);

        return OutreachMessageResource::make($draft);
    }

    /**
     * Edit draft content. Sent messages are strictly read-only.
     */
    public function update(UpdateDraftRequest $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $draft = OutreachMessage::where('user_id', $user->id)
            ->with('company')
            ->findOrFail($id);

        $this->authorize('update', $draft);

        if ($draft->status === OutreachMessage::STATUS_SENT) {
            return response()->json([
                'message' => 'Pesan outreach yang sudah terkirim (sent) bersifat read-only dan tidak dapat diubah.',
            ], 422);
        }

        if ($draft->isLockedFromResend()) {
            return response()->json([
                'message' => "Pesan outreach berstatus '{$draft->status}' bersifat read-only dan tidak dapat diubah.",
            ], 422);
        }

        $draft->update($request->validated());

        return response()->json([
            'message' => 'Draft berhasil diperbarui.',
            'data' => OutreachMessageResource::make($draft->fresh(['company'])),
        ]);
    }

    /**
     * Approve draft: change status from draft to queued after quality linting check.
     */
    public function approve(Request $request, int $id, DraftLinter $linter): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $draft = OutreachMessage::where('user_id', $user->id)
            ->with('company')
            ->findOrFail($id);

        $this->authorize('approve', $draft);

        if ($draft->isLockedFromResend()) {
            $message = $draft->status === OutreachMessage::STATUS_SENT
                ? 'Pesan sudah berstatus terkirim.'
                : "Pesan berstatus '{$draft->status}' mengunci pengiriman dan tidak dapat dimasukkan ulang ke antrean.";

            return response()->json([
                'message' => $message,
            ], 422);
        }

        // Quality and safety linting before queuing
        $candidateSkills = $user->profile ? (array) $user->profile->skills : [];
        $lint = $linter->lint($draft->subject, $draft->body, $candidateSkills);

        if (! $lint['is_valid']) {
            return response()->json([
                'message' => 'Draft tidak memenuhi standar kualitas dan tidak dapat dimasukkan ke antrean: '.$lint['reason'],
                'violations' => $lint['violations'],
            ], 422);
        }

        $updatePayload = [
            'status' => OutreachMessage::STATUS_QUEUED,
            'queued_at' => now(),
            'dispatched_at' => null,
            'error' => null,
        ];

        if ($draft->status === OutreachMessage::STATUS_SIMULATED) {
            $updatePayload['attempts'] = 0;
        }

        $draft->update($updatePayload);

        return response()->json([
            'message' => 'Draft berhasil disetujui dan dimasukkan ke antrean pengiriman.',
            'data' => OutreachMessageResource::make($draft->fresh(['company'])),
        ]);
    }

    /**
     * Bulk approve multiple drafts into queued state with quality linting.
     */
    public function bulkApprove(Request $request, DraftLinter $linter): JsonResponse
    {
        $this->authorize('viewAny', OutreachMessage::class);

        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:outreach_messages,id'],
        ]);

        $candidateSkills = $user->profile ? (array) $user->profile->skills : [];

        $messages = OutreachMessage::where('user_id', $user->id)
            ->whereIn('id', $data['ids'])
            ->whereNotIn('status', OutreachMessage::LOCKED_STATUSES)
            ->get();

        $approvedCount = 0;
        $rejectedCount = 0;

        foreach ($messages as $msg) {
            $lint = $linter->lint($msg->subject, $msg->body, $candidateSkills);
            if ($lint['is_valid']) {
                $updatePayload = [
                    'status' => OutreachMessage::STATUS_QUEUED,
                    'queued_at' => now(),
                    'dispatched_at' => null,
                    'error' => null,
                ];
                if ($msg->status === OutreachMessage::STATUS_SIMULATED) {
                    $updatePayload['attempts'] = 0;
                }
                $msg->update($updatePayload);
                $approvedCount++;
            } else {
                $msg->update([
                    'status' => OutreachMessage::STATUS_INVALID,
                    'error' => $lint['reason'],
                ]);
                $rejectedCount++;
            }
        }

        return response()->json([
            'message' => "Berhasil memproses antrean: {$approvedCount} disetujui, {$rejectedCount} ditolak karena tidak lolos linter kualitas.",
            'updated_count' => $approvedCount,
            'rejected_count' => $rejectedCount,
        ]);
    }
}
