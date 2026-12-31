<?php

namespace App\Features\Disputes;

use App\Models\Dispute;

class DisputeResponseController
{
    public function store(DisputeContributionRequest $request, Dispute $dispute, DisputeService $service)
    {
        $service->respond($request->user(), $dispute->id, $request->validated());

        return back()->with('status', 'Your response has been recorded.');
    }
}
