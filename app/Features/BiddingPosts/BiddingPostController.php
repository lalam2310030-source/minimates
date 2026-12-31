<?php

/*
 * Feature: Bidding posts.
 * How it works: Lists owned requests, restores form input and delegates writes to ManageBiddingPost with success feedback.
 */

namespace App\Features\BiddingPosts;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Feature: BiddingPosts. Coordinate the request flow for this feature; keep persistence in actions and models. */
class BiddingPostController
{
    public function index(Request $request): View
    {
        // Listing step 1: validate navigation input before finding an owned editable post.
        $request->validate(['edit' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1']]);
        $editId = $request->integer('edit') ?: null;
        $fields = array_fill_keys(['title', 'category', 'description', 'location', 'public_service_area', 'service_latitude', 'service_longitude', 'budget_min', 'budget_max', 'preferred_date', 'service_start_time', 'service_end_time', 'bidding_deadline'], '');
        if ($editId) {
            $post = $request->user()->biddingPosts()->findOrFail($editId);
            abort_unless($post->canEdit(), 404);
            $fields = array_merge($fields, $post->only(array_keys($fields)));
            $fields['preferred_date'] = $post->preferred_date->format('Y-m-d');
            $fields['service_start_time'] = $post->service_start_time ? substr($post->service_start_time, 0, 5) : '';
            $fields['service_end_time'] = $post->service_end_time ? substr($post->service_end_time, 0, 5) : '';
            $fields['bidding_deadline'] = $post->bidding_deadline->format('Y-m-d\TH:i');
        }
        // Listing step 2: restore submitted values after validation fails.
        if ($request->old('action') === 'save') {
            $fields = array_merge($fields, collect($request->old())->only(array_keys($fields))->all());
            $editId = $request->old('post_id') ? (int) $request->old('post_id') : null;
        }
        // Listing step 3: paginate only this customer's posts with their recorded offer counts.
        $paginator = $request->user()->biddingPosts()->with('selection.provider', 'selection.commissionObligation')->withCount('bids')->latest('created_at')->latest('id')->paginate(10);
        $posts = $paginator->getCollection()->map(fn ($p) => array_merge($p->getAttributes(), ['bid_count' => $p->bids_count, 'selection' => $p->selection]))->all();

        return view('features.bidding-posts.index', compact('fields', 'editId', 'posts') + [
            'page' => $paginator->currentPage(), 'pages' => $paginator->lastPage(), 'total' => $paginator->total(),
            'message' => session('status'), 'categories' => config('tasks.categories'),
            'today' => now()->format('Y-m-d'), 'activePage' => 'bidding-posts', 'pageLabel' => 'My bidding posts',
        ]);
    }

    /** Bidding posts: validate, delegate the write, then give action-specific confirmation. */
    public function store(ManageBiddingPostRequest $request, ManageBiddingPost $action): RedirectResponse
    {
        $data = $request->validated();
        $post = $action->handle($request->user(), $data);
        $verb = match ($data['action']) {
            'closed' => 'closed',
            'cancelled' => 'cancelled',
            'reopen' => 'reopened',
            default => $post->wasRecentlyCreated ? 'created' : 'updated',
        };

        return redirect()->route('bidding-posts.index')->with('status', 'Post #'.$post->id.' '.$verb.' successfully.');
    }

    public function show(Request $request, int $post): View
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $task = $request->user()->biddingPosts()->with('selection.provider', 'selection.acceptedBid')->withCount([
            'bids as submitted_bids_count' => fn ($query) => $query->where('status', 'submitted'),
        ])->findOrFail($post);
        $bids = $task->bids()->with('provider:id,name', 'post.selection')->latest('created_at')->latest('id')
            ->paginate(10)->withQueryString();

        return view('features.bidding-posts.show', compact('task', 'bids') + [
            'feature' => 'provider-bidding', 'activePage' => 'bidding-posts', 'pageLabel' => 'Received proposals',
            'categories' => config('tasks.categories'),
        ]);
    }
}
