<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerifyCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminCompanyController extends Controller
{
    /**
     * Display a listing of all companies (filter by status).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Company::with(['owner', 'jobOpenings'])->latest('id');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($source = $request->input('source')) {
            $query->where('source', $source);
        }

        if ($q = $request->input('q')) {
            $query->where(function ($sub) use ($q) {
                $sub->where('nama', 'ILIKE', "%{$q}%")
                    ->orWhere('email', 'ILIKE', "%{$q}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return CompanyResource::collection($query->paginate($perPage));
    }

    /**
     * Verify or reject a company.
     */
    public function verify(VerifyCompanyRequest $request, int $id): JsonResponse
    {
        $company = Company::findOrFail($id);

        $company->update([
            'status' => $request->validated('status'),
        ]);

        return response()->json([
            'message' => 'Status perusahaan berhasil diperbarui menjadi '.$company->status.'.',
            'company' => new CompanyResource($company),
        ]);
    }
}
