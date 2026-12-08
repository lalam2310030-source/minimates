<?php

namespace App\Features\Disputes;

use App\Models\Dispute;
use App\Models\DisputeEvidence;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DisputeEvidenceController
{
    public function store(DisputeContributionRequest $request, Dispute $dispute, DisputeService $service)
    {
        $service->upload($request->user(), $dispute->id, (int) $request->validated('expected_version'), $request->file('evidence'));

        return back()->with('status', 'Private evidence has been saved.');
    }

    public function show(Dispute $dispute, DisputeEvidence $evidence)
    {
        Gate::authorize('viewEvidence', $dispute);
        abort_unless($evidence->dispute_id === $dispute->id, 404);
        abort_unless(Storage::disk('dispute-evidence')->exists($evidence->storage_path), 404);
        $extension = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$evidence->mime_type] ?? 'bin';

        return Storage::disk('dispute-evidence')->download($evidence->storage_path, $dispute->reference.'-evidence-'.$evidence->id.'.'.$extension,
            ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }
}
