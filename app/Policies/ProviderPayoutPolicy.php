<?php

namespace App\Policies;

use App\Models\ProviderPayout;
use App\Models\User;

class ProviderPayoutPolicy
{
    public function view(User $user, ProviderPayout $payout): bool
    {
        return $user->isAdmin() || ($user->isProvider() && $user->isActive() && $payout->provider_id === $user->id);
    }
}
