<?php

namespace App\Http\Resources;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Company
 */
class CompanyResource extends JsonResource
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
            'nama' => $this->nama,
            'email' => $this->when($request->user() && ($request->user()->id === $this->owner_user_id || $request->user()->isAdmin()), $this->email),
            'bidang' => $this->bidang,
            'deskripsi' => $this->deskripsi,
            'alamat' => $this->alamat,
            'website' => $this->website,
            'source' => $this->source,
            'status' => $this->status,
            'owner_user_id' => $this->owner_user_id,
            'job_openings' => JobOpeningResource::collection($this->whenLoaded('jobOpenings')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
