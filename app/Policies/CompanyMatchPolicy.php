<?php

namespace App\Policies;

use App\Models\CompanyMatch;
use App\Models\User;

class CompanyMatchPolicy
{
    protected function isWhitelisted(User $user): bool
    {
        $whitelist = config('automation.whitelist', []);

        return in_array(strtolower(trim($user->email)), $whitelist, true);
    }

    public function viewAny(User $user): bool
    {
        return $this->isWhitelisted($user);
    }

    public function view(User $user, CompanyMatch $match): bool
    {
        return $this->isWhitelisted($user) && $match->user_id === $user->id;
    }

    public function update(User $user, CompanyMatch $match): bool
    {
        return $this->isWhitelisted($user) && $match->user_id === $user->id;
    }
}
