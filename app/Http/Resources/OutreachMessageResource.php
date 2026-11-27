<?php

namespace App\Http\Resources;

use App\Models\OutreachMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OutreachMessage
 */
class OutreachMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn () => [
                'id' => $this->company->id,
                'nama' => $this->company->nama,
                'email' => $this->company->email,
                'bidang' => $this->company->bidang,
                'deskripsi' => $this->company->deskripsi,
            ]),
            'user_id' => $this->user_id,
            'subject' => $this->subject,
            'body' => $this->body,
            /**
             * Status pesan outreach (`draft`, `queued`, `sending`, `sent`, `simulated`, `failed`, `needs_review`, `invalid`). Status `simulated` berarti pesan hanya disimulasikan di mode `dry_run`, `dry_run_safety_fallback`, atau `allowlist_skipped` tanpa panggilan Gmail API dan tidak mengunci pengiriman ulang.
             */
            'status' => $this->status,
            'attempts' => $this->attempts,
            'queued_at' => $this->queued_at?->toISOString(),
            'sent_at' => $this->sent_at?->toISOString(),
            'error' => $this->error,
            'ai_provider' => $this->ai_provider,
            'ai_model' => $this->ai_model,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
