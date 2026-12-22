<?php

namespace App\Features\AdminManagement;

use App\Models\BiddingPost;

class AdminModerationController
{
    public function update(ManagementRequest $request, BiddingPost $post, TaskModerationService $service)
    {
        $service->change($request->user(), $post->id, $request->route('moderationAction') === 'hide', $request->validated());

        return back()->with('status', 'Task visibility updated. Lifecycle, deadlines and assigned work are unchanged.');
    }
}
