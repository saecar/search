<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\JobApplication\ApplyJobRequest;
use App\Http\Resources\JobApplicationResource;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class JobApplicationController extends Controller
{
    /**
     * List applications for candidate, company owner, or admin.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $query = JobApplication::query()->latest('id');

        if ($user->role === User::ROLE_PELAMAR) {
            $query->where('user_id', $user->id)
                ->with(['jobOpening.company']);
        } elseif ($user->role === User::ROLE_PERUSAHAAN) {
            $company = Company::where('owner_user_id', $user->id)->first();
            if (! $company) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('jobOpening', function ($q) use ($company) {
                    $q->where('company_id', $company->id);
                })->with(['user.profile', 'jobOpening.company']);
            }
        } elseif ($user->role === User::ROLE_ADMIN) {
            $query->with(['user', 'jobOpening.company']);
        }

        return JobApplicationResource::collection($query->paginate($perPage));
    }

    /**
     * Apply to a specific job opening.
     */
    public function apply(ApplyJobRequest $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var JobOpening $opening */
        $opening = JobOpening::where('aktif', true)
            ->whereHas('company', fn ($q) => $q->where('status', Company::STATUS_VERIFIED))
            ->findOrFail($id);

        // Check duplicate application
        $exists = JobApplication::where('user_id', $user->id)
            ->where('job_opening_id', $opening->id)
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Anda sudah melamar ke lowongan ini sebelumnya.',
            ], 409);
        }

        // Determine CV path
        $cvPath = null;
        if ($request->hasFile('cv')) {
            $cvPath = (string) $request->file('cv')?->store('cv', 'local');
        } elseif ($request->filled('cv_path')) {
            $cvPath = (string) $request->input('cv_path');
        } elseif ($user->profile?->cv_path) {
            $cvPath = $user->profile->cv_path;
        }

        if (! $cvPath) {
            return response()->json([
                'message' => 'File CV wajib dilampirkan atau unggah CV ke profil terlebih dahulu.',
            ], 422);
        }

        $application = JobApplication::create([
            'user_id' => $user->id,
            'job_opening_id' => $opening->id,
            'cv_path' => $cvPath,
            'status' => JobApplication::STATUS_PENDING,
        ]);

        $application->load(['jobOpening.company', 'user']);

        return response()->json([
            'message' => 'Lamaran berhasil dikirim.',
            'data' => JobApplicationResource::make($application),
        ], 201);
    }
}
