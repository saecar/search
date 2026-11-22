<?php

namespace App\Policies;

use App\Models\OutreachMessage;
use App\Models\User;

class OutreachMessagePolicy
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

    public function view(User $user, OutreachMessage $message): bool
    {
        return $this->isWhitelisted($user) && $message->user_id === $user->id;
    }

    public function update(User $user, OutreachMessage $message): bool
    {
        return $this->isWhitelisted($user) && $message->user_id === $user->id;
    }

    public function approve(User $user, OutreachMessage $message): bool
    {
        return $this->isWhitelisted($user) && $message->user_id === $user->id;
    }
}
