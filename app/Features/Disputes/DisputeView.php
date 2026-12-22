<?php

namespace App\Features\Disputes;

use App\Models\Dispute;
use Illuminate\Http\Request;

class DisputeView
{
    public static function data(Request $request, Dispute $dispute, bool $admin = false): array
    {
        $request->validate(['messages_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'history_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $dispute->load(['complainant:id,name,account_type', 'respondent:id,name,account_type', 'assignedAdmin:id,name', 'requestedParticipant:id,name', 'booking', 'assignment.post', 'assignment.provider:id,name', 'assignment.acceptedBid']);
        $messages = $dispute->messages()->with('author:id,name,account_type')->when(! $admin, fn ($q) => $q->where('visibility', 'shared'))->orderBy('id')->paginate(15, ['*'], 'messages_page')->withQueryString();
        $history = $dispute->history()->with('actor:id,name,account_type')->when(! $admin, fn ($q) => $q->where('action', '!=', 'dispute_note'))->orderBy('id')->paginate(20, ['*'], 'history_page')->withQueryString();
        // Per-case maximum ten files, enforced under the case lock.
        $evidence = $dispute->evidence()->with('uploader:id,name')->orderBy('id')->limit(10)->get();

        return compact('dispute', 'messages', 'history', 'evidence', 'admin');
    }
}
