<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompanyController extends Controller
{
    /**
     * Display a listing of verified companies with search & filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Company::verified()
            ->where(function ($q) {
                $q->where('source', '!=', Company::SOURCE_EXCEL)
                    ->orWhere('status', Company::STATUS_VERIFIED);
            })
            ->with(['jobOpenings' => fn ($q) => $q->where('aktif', true)])
            ->latest('id');

        // Search q across nama & bidang (uses pg_trgm trigram index)
        if ($q = $request->input('q')) {
            $query->where(function ($sub) use ($q) {
                $sub->where('nama', 'ILIKE', "%{$q}%")
                    ->orWhere('bidang', 'ILIKE', "%{$q}%")
                    ->orWhere('deskripsi', 'ILIKE', "%{$q}%");
            });
        }

        // Filter by bidang
        if ($bidang = $request->input('bidang')) {
            $query->where('bidang', 'ILIKE', "%{$bidang}%");
        }

        // Filter by lokasi (alamat)
        if ($lokasi = $request->input('lokasi')) {
            $query->where('alamat', 'ILIKE', "%{$lokasi}%");
        }

        // Filter by skill requested in job openings
        if ($skill = $request->input('skill')) {
            $query->whereHas('jobOpenings', function ($sub) use ($skill) {
                $sub->where('aktif', true)->whereRaw('skills_dicari::text ILIKE ?', ["%{$skill}%"]);
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return CompanyResource::collection($query->paginate($perPage));
    }

    /**
     * Display the specified company.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $company = Company::with(['jobOpenings' => fn ($q) => $q->where('aktif', true)])->findOrFail($id);

        $currentUser = $request->user();
        $isOwnerOrAdmin = $currentUser && ($currentUser->id === $company->owner_user_id || $currentUser->isAdmin());

        if (($company->status !== Company::STATUS_VERIFIED || ($company->source === Company::SOURCE_EXCEL && $company->status !== Company::STATUS_VERIFIED)) && ! $isOwnerOrAdmin) {
            return response()->json([
                'message' => 'Perusahaan ini belum diverifikasi.',
            ], 404);
        }

        return response()->json([
            'company' => new CompanyResource($company),
        ]);
    }
}
