<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function create(User $user): bool
    {
        return $user->isCustomer() && $user->isActive();
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->isAdmin() || ($this->create($user) && $payment->customer_id === $user->id);
    }

    public function pay(User $user, Payment $payment): bool
    {
        return $this->create($user) && $payment->customer_id === $user->id;
    }
}
