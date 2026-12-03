<?php

namespace App\Policies;

use App\Models\RefundRequest;
use App\Models\User;

class RefundRequestPolicy
{
    public function view(User $user, RefundRequest $refund): bool
    {
        return $user->isAdmin() || ($user->isCustomer() && $user->isActive() && $refund->customer_id === $user->id);
    }
}
