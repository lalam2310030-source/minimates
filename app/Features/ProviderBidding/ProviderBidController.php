<?php

namespace App\Features\ProviderBidding;

use App\Models\BiddingPost;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProviderBidController
{
    public function create(Request $request, int $post): View|RedirectResponse
    {
        $existing = $request->user()->bids()->where('post_id', $post)->first();
        if ($existing) {
            return redirect()->route('provider.bids.show', $existing->id)
                ->with('status', 'You already have a proposal for this task.');
        }
        $task = BiddingPost::available()->whereKey($post)->firstOrFail();

        return view('features.provider-bidding.create', compact('task') + [
            'categories' => config('tasks.categories'), 'activePage' => 'tasks', 'pageLabel' => 'Submit proposal',
        ]);
    }

    public function store(StoreBidRequest $request, int $post, BidService $service): RedirectResponse
    {
        $bid = $service->submit($request->user(), $post, $request->validated());

        return redirect()->route('provider.bids.show', $bid->id)->with('status', 'Your proposal has been submitted.');
    }

    public function show(Request $request, int $bid): View
    {
        $proposal = $request->user()->bids()->with('post.customer:id,account_type,account_status', 'post.selection')->findOrFail($bid);

        return view('features.provider-bidding.show', ['bid' => $proposal,
            'activePage' => 'bids', 'pageLabel' => 'Proposal details',
        ]);
    }

    public function withdraw(Request $request, int $bid, BidService $service): RedirectResponse
    {
        $proposal = $service->withdraw($request->user(), $bid);

        return redirect()->route('provider.bids.show', $proposal->id)->with('status', 'Your proposal has been withdrawn. Its history has been kept.');
    }
}
