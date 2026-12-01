<?php

namespace App\Policies;

use App\Models\TaskAssignment;
use App\Models\User;

class TaskAssignmentPolicy
{
    public function viewAsProvider(User $user, TaskAssignment $assignment): bool
    {
        return $user->account_type === 'provider' && $assignment->provider_id === $user->id;
    }

    public function acknowledge(User $user, TaskAssignment $assignment): bool
    {
        // Eligibility is rechecked under locks by the service; repeats remain idempotent.
        return $this->viewAsProvider($user, $assignment);
    }

    public function viewAsCustomer(User $user, TaskAssignment $assignment): bool
    {
        return $user->account_type === 'customer' && $assignment->post?->customer_id === $user->id;
    }
}
