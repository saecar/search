<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\ReviewMatchRequest;
use App\Http\Resources\CompanyMatchResource;
use App\Jobs\MatchCompaniesJob;
use App\Models\CompanyMatch;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MatchController extends Controller
{
    /**
     * Dispatch AI match job for user against verified companies.
     */
    public function match(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CompanyMatch::class);

        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'company_ids' => ['nullable', 'array'],
            'company_ids.*' => ['integer', 'exists:companies,id'],
        ]);

        $companyIds = $request->input('company_ids');

        MatchCompaniesJob::dispatch($user->id, $companyIds);

        return response()->json([
            'message' => 'Pencocokan AI sedang diproses di background queue.',
            'user_id' => $user->id,
        ], 202);
    }

    /**
     * List AI matched companies for user with filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CompanyMatch::class);

        /** @var User $user */
        $user = $request->user();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $query = CompanyMatch::where('user_id', $user->id)
            ->with('company')
            ->latest('id');

        // Filter by label
        if ($label = $request->input('label')) {
            $query->where(function ($q) use ($label) {
                $q->where('label_override', $label)
                    ->orWhere(fn ($sq) => $sq->whereNull('label_override')->where('label', $label));
            });
        }

        // Filter by is_selected
        if ($request->has('is_selected')) {
            $query->where('is_selected', $request->boolean('is_selected'));
        }

        return CompanyMatchResource::collection($query->paginate($perPage));
    }

    /**
     * Show match details.
     */
    public function show(Request $request, int $id): CompanyMatchResource
    {
        /** @var User $user */
        $user = $request->user();

        $match = CompanyMatch::where('user_id', $user->id)
            ->with('company')
            ->findOrFail($id);

        $this->authorize('view', $match);

        return CompanyMatchResource::make($match);
    }

    /**
     * User review: override match label and/or select for outreach.
     */
    public function update(ReviewMatchRequest $request, int $id): CompanyMatchResource
    {
        /** @var User $user */
        $user = $request->user();

        $match = CompanyMatch::where('user_id', $user->id)
            ->with('company')
            ->findOrFail($id);

        $this->authorize('update', $match);

        $match->update($request->validated());

        return CompanyMatchResource::make($match->fresh(['company']));
    }

    /**
     * Bulk select/unselect matches for draft generation.
     */
    public function bulkSelect(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CompanyMatch::class);

        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'match_ids' => ['required', 'array'],
            'match_ids.*' => ['integer', 'exists:company_matches,id'],
            'is_selected' => ['required', 'boolean'],
        ]);

        $updated = CompanyMatch::where('user_id', $user->id)
            ->whereIn('id', $data['match_ids'])
            ->update(['is_selected' => $data['is_selected']]);

        return response()->json([
            'message' => "Berhasil memperbarui {$updated} data kecocokan.",
            'updated_count' => $updated,
        ]);
    }
}
