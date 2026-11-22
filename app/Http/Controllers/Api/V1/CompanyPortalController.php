<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\UpdateCompanyProfileRequest;
use App\Http\Requests\JobOpening\StoreJobOpeningRequest;
use App\Http\Requests\JobOpening\UpdateJobOpeningRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\JobOpeningResource;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompanyPortalController extends Controller
{
    public function getProfile(Request $request): JsonResponse
    {
        $company = $this->getCompany($request);

        return response()->json([
            'company' => new CompanyResource($company->load('jobOpenings')),
        ]);
    }

    public function updateProfile(UpdateCompanyProfileRequest $request): JsonResponse
    {
        $company = $this->getCompany($request);
        $validated = $request->validated();
        $validated['email'] = strtolower(trim($validated['email']));

        $company->update($validated);

        return response()->json([
            'message' => 'Profil perusahaan berhasil diperbarui.',
            'company' => new CompanyResource($company->load('jobOpenings')),
        ]);
    }

    public function listJobOpenings(Request $request): AnonymousResourceCollection
    {
        $company = $this->getCompany($request);

        $openings = $company->jobOpenings()->latest('id')->paginate(15);

        return JobOpeningResource::collection($openings);
    }

    public function storeJobOpening(StoreJobOpeningRequest $request): JsonResponse
    {
        $company = $this->getCompany($request);

        $opening = $company->jobOpenings()->create($request->validated());

        return response()->json([
            'message' => 'Lowongan PKL berhasil dibuat.',
            'job_opening' => new JobOpeningResource($opening),
        ], 201);
    }

    public function updateJobOpening(UpdateJobOpeningRequest $request, int $id): JsonResponse
    {
        $company = $this->getCompany($request);
        $opening = $company->jobOpenings()->findOrFail($id);

        $opening->update($request->validated());

        return response()->json([
            'message' => 'Lowongan PKL berhasil diperbarui.',
            'job_opening' => new JobOpeningResource($opening),
        ]);
    }

    public function destroyJobOpening(Request $request, int $id): JsonResponse
    {
        $company = $this->getCompany($request);
        $opening = $company->jobOpenings()->findOrFail($id);

        $opening->delete();

        return response()->json([
            'message' => 'Lowongan PKL berhasil dihapus.',
        ]);
    }

    private function getCompany(Request $request): Company
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        if (! $company) {
            /** @var Company $company */
            $company = Company::create([
                'owner_user_id' => $user->id,
                'nama' => $user->name,
                'email' => $user->email,
                'source' => Company::SOURCE_PORTAL,
                'status' => Company::STATUS_PENDING,
            ]);
        }

        return $company;
    }
}
