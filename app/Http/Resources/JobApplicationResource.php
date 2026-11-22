<?php

namespace App\Http\Resources;

use App\Models\JobApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JobApplication
 *
 * @property JobApplication $resource
 */
class JobApplicationResource extends JsonResource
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
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'job_opening_id' => $this->job_opening_id,
            'job_opening' => $this->whenLoaded('jobOpening', fn () => [
                'id' => $this->jobOpening->id,
                'judul' => $this->jobOpening->judul,
                'deskripsi' => $this->jobOpening->deskripsi,
                'kuota' => $this->jobOpening->kuota,
                'skills_dicari' => $this->jobOpening->skills_dicari,
                'aktif' => $this->jobOpening->aktif,
                'company' => $this->jobOpening->relationLoaded('company') ? [
                    'id' => $this->jobOpening->company->id,
                    'nama' => $this->jobOpening->company->nama,
                    'bidang' => $this->jobOpening->company->bidang,
                    'alamat' => $this->jobOpening->company->alamat,
                ] : null,
            ]),
            'cv_path' => $this->cv_path,
            'status' => $this->status,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
