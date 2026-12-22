<?php

namespace App\Policies;

use App\Models\TaskAssignment;
use App\Models\User;

class TaskAssignmentPolicy
{
    public function start(User $user, TaskAssignment $assignment): bool
    {
        return $this->viewAsProvider($user, $assignment);
    }

    public function addProgress(User $user, TaskAssignment $assignment): bool
    {
        return $this->viewAsProvider($user, $assignment);
    }

    public function submitCompletion(User $user, TaskAssignment $assignment): bool
    {
        return $this->viewAsProvider($user, $assignment);
    }

    public function reviewCompletion(User $user, TaskAssignment $assignment): bool
    {
        return $this->viewAsCustomer($user, $assignment);
    }

    public function confirmCompletion(User $user, TaskAssignment $assignment): bool
    {
        return $this->viewAsCustomer($user, $assignment);
    }

    public function requestRevision(User $user, TaskAssignment $assignment): bool
    {
        return $this->viewAsCustomer($user, $assignment);
    }

    public function viewAsProvider(User $user, TaskAssignment $assignment): bool
    {
        return $user->isActive() && $user->account_type === 'provider' && $assignment->provider_id === $user->id;
    }

    public function acknowledge(User $user, TaskAssignment $assignment): bool
    {
        // Eligibility is rechecked under locks by the service; repeats remain idempotent.
        return $this->viewAsProvider($user, $assignment);
    }

    public function viewAsCustomer(User $user, TaskAssignment $assignment): bool
    {
        return $user->isActive() && $user->account_type === 'customer' && $assignment->post?->customer_id === $user->id;
    }
}
