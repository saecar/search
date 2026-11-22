<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * Get authenticated user's profile.
     */
    public function show(Request $request): ProfileResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Profile $profile */
        $profile = $user->profile()->firstOrCreate([], [
            'cv_scan_status' => 'idle',
            'skills' => [],
        ]);

        return ProfileResource::make($profile);
    }

    /**
     * Update/correct profile data.
     */
    public function update(UpdateProfileRequest $request): ProfileResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Profile $profile */
        $profile = $user->profile()->firstOrCreate([], [
            'cv_scan_status' => 'idle',
            'skills' => [],
        ]);

        $data = $request->validated();
        $profile->update($data);

        return ProfileResource::make($profile->fresh());
    }
}
