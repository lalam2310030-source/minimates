<?php

namespace App\Policies;

use App\Models\ProviderCommissionObligation;
use App\Models\User;

class ProviderCommissionObligationPolicy
{
    public function view(User $user, ProviderCommissionObligation $obligation): bool
    {
        return $user->isAdmin() || ($user->isActive() && $user->isProvider() && $obligation->provider_id === $user->id);
    }

    public function pay(User $user, ProviderCommissionObligation $obligation): bool
    {
        return $user->isActive() && $user->isProvider() && $obligation->provider_id === $user->id;
    }
}
