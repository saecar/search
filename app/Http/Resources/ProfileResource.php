<?php

namespace App\Http\Resources;

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Profile
 */
class ProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'jurusan' => $this->jurusan,
            'skills' => $this->skills ?? [],
            'ringkasan' => $this->ringkasan,
            'cv_path' => $this->cv_path,
            'cv_scan_status' => $this->cv_scan_status,
            'cv_scan_result' => $this->cv_scan_result,
            'ai_provider' => $this->ai_provider,
            'ai_model' => $this->ai_model,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
