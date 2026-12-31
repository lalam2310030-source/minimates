<?php

namespace App\Policies;

use App\Models\Dispute;
use App\Models\User;

class DisputePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive() && in_array($user->account_type, ['customer', 'provider'], true);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin() || ($this->viewAny($user) && in_array($user->id, [$dispute->complainant_id, $dispute->respondent_id], true));
    }

    public function respond(User $user, Dispute $dispute): bool
    {
        return ! $user->isAdmin() && $this->view($user, $dispute) && $dispute->acceptsContributions();
    }

    public function uploadEvidence(User $user, Dispute $dispute): bool
    {
        return $this->respond($user, $dispute);
    }

    public function viewEvidence(User $user, Dispute $dispute): bool
    {
        return $this->view($user, $dispute);
    }

    public function investigate(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin();
    }

    public function resolve(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin();
    }

    public function dismiss(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin();
    }

    public function escalate(User $user, Dispute $dispute): bool
    {
        return $user->isAdmin();
    }
}
