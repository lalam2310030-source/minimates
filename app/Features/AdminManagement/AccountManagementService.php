<?php

namespace App\Features\AdminManagement;

use App\Models\User;

class AccountManagementService
{
    public function change(User $actor, int $id, string $role, bool $suspend, array $data): void
    {
        ManagementService::authorize($actor);
        ManagementService::transaction(function () use ($actor, $id, $role, $suspend, $data) {
            $user = User::lockForUpdate()->findOrFail($id);
            abort_unless(in_array($role, ['customer', 'provider'], true) && $user->account_type === $role && $actor->id !== $user->id, 403);
            $before = $suspend ? 'active' : 'suspended';
            ManagementService::expect($user->account_status, $data['expected_status']);
            ManagementService::expect($user->account_status, $before);
            $after = $suspend ? 'suspended' : 'active';
            $user->forceFill(['account_status' => $after])->save();
            ManagementService::audit($actor, $role.($suspend ? '_suspended' : '_reactivated'), 'user', $id, $before, $after, $data['reason']);
        });
    }
}
