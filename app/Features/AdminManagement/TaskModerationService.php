<?php

namespace App\Features\AdminManagement;

use App\Models\BiddingPost;
use App\Models\User;

class TaskModerationService
{
    public function change(User $actor, int $id, bool $hide, array $data): void
    {
        ManagementService::authorize($actor);
        ManagementService::transaction(function () use ($actor, $id, $hide, $data) {
            // Same first lock as bidding, selection and task progress.
            $post = BiddingPost::lockForUpdate()->findOrFail($id);
            ManagementService::expect($post->moderation_status, $data['expected_status']);
            $before = $hide ? 'visible' : 'hidden';
            ManagementService::expect($post->moderation_status, $before);
            $after = $hide ? 'hidden' : 'visible';
            $post->forceFill(['moderation_status' => $after])->save();
            ManagementService::audit($actor, $hide ? 'task_hidden' : 'task_restored', 'bidding_post', $id, $before, $after, $data['reason']);
        });
    }
}
