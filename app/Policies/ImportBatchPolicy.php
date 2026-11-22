<?php

namespace App\Policies;

use App\Models\ImportBatch;
use App\Models\User;

class ImportBatchPolicy
{
    /**
     * Check if user is in automation whitelist.
     */
    protected function isWhitelisted(User $user): bool
    {
        $whitelist = config('automation.whitelist', []);

        return in_array(strtolower(trim($user->email)), $whitelist, true);
    }

    public function viewAny(User $user): bool
    {
        return $this->isWhitelisted($user);
    }

    public function view(User $user, ImportBatch $batch): bool
    {
        return $this->isWhitelisted($user) && $batch->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $this->isWhitelisted($user);
    }
}
