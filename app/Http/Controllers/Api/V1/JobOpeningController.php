<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JobOpeningResource;
use App\Models\Company;
use App\Models\JobOpening;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class JobOpeningController extends Controller
{
    /**
     * Display a listing of active job openings from verified companies.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = JobOpening::aktif()
            ->whereHas('company', fn ($q) => $q->where('status', Company::STATUS_VERIFIED))
            ->with('company')
            ->latest('id');

        // Search query across judul, deskripsi, company nama, company bidang
        if ($q = $request->input('q')) {
            $query->where(function ($sub) use ($q) {
                $sub->where('judul', 'ILIKE', "%{$q}%")
                    ->orWhere('deskripsi', 'ILIKE', "%{$q}%")
                    ->orWhereHas('company', fn ($cq) => $cq->where('nama', 'ILIKE', "%{$q}%")->orWhere('bidang', 'ILIKE', "%{$q}%"));
            });
        }

        // Filter by bidang (from company)
        if ($bidang = $request->input('bidang')) {
            $query->whereHas('company', fn ($q) => $q->where('bidang', 'ILIKE', "%{$bidang}%"));
        }

        // Filter by skill requested
        if ($skill = $request->input('skill')) {
            $query->whereRaw('skills_dicari::text ILIKE ?', ["%{$skill}%"]);
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return JobOpeningResource::collection($query->paginate($perPage));
    }
}
