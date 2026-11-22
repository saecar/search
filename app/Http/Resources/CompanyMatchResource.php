<?php

namespace App\Http\Resources;

use App\Models\CompanyMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CompanyMatch
 */
class CompanyMatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', function () {
                $comp = $this->company;

                return $comp ? [
                    'id' => $comp->id,
                    'nama' => $comp->nama,
                    'email' => $comp->email,
                    'bidang' => $comp->bidang,
                    'deskripsi' => $comp->deskripsi,
                    'alamat' => $comp->alamat,
                    'website' => $comp->website,
                ] : null;
            }),
            'skor' => $this->skor,
            'label' => $this->label,
            'label_override' => $this->label_override,
            'effective_label' => $this->effective_label,
            'alasan' => $this->alasan,
            'is_selected' => $this->is_selected,
            'ai_provider' => $this->ai_provider,
            'ai_model' => $this->ai_model,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
