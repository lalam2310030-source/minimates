<?php

namespace App\Features\BidAcceptance;

use App\Models\BiddingPost;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BidAcceptanceController
{
    private function task(Request $request, int $post): BiddingPost
    {
        return $request->user()->biddingPosts()->with('selection.provider', 'selection.acceptedBid')->findOrFail($post);
    }

    private function page(): array
    {
        return ['feature' => 'bid-acceptance', 'activePage' => 'bidding-posts', 'pageLabel' => 'Provider selection'];
    }

    public function index(Request $request, int $post): View
    {
        $request->validate(['sort' => ['nullable', 'in:lowest,highest,newest'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $task = $this->task($request, $post)->load('selection.review');
        $sort = $request->input('sort', 'newest');
        $query = $task->bids()->with('provider.providerProfile', 'post.selection');
        if (in_array($sort, ['lowest', 'highest'], true)) {
            $query->orderBy('amount', $sort === 'lowest' ? 'asc' : 'desc');
        }
        $bids = $query->latest('created_at')->latest('id')->paginate(10)->withQueryString();
        $eligibleCount = $task->bids()->where('status', 'submitted')->whereHas('provider', fn ($q) => $q->where('account_type', 'provider'))->count();

        return view('features.bid-acceptance.index', compact('task', 'bids', 'sort', 'eligibleCount') + $this->page());
    }

    public function confirm(Request $request, int $post, int $bid): View
    {
        $task = $this->task($request, $post);
        $proposal = $task->bids()->with('provider.providerProfile')->findOrFail($bid);
        abort_unless($task->canSelectBid() && $proposal->status === 'submitted' && $proposal->provider?->account_type === 'provider', 409, 'This proposal is no longer available for selection.');

        return view('features.bid-acceptance.confirm', ['task' => $task, 'bid' => $proposal] + $this->page());
    }

    public function accept(AcceptBidRequest $request, int $post, int $bid, BidAcceptanceService $service): RedirectResponse
    {
        $service->accept($request->user(), $post, $bid);

        return redirect()->route('customer.bids.selection', $post)->with('status', 'Provider selected successfully.');
    }

    public function show(Request $request, int $post): View
    {
        $task = $this->task($request, $post);
        abort_unless($task->selection, 404);

        $task->load('selection.review');

        return view('features.bid-acceptance.show', compact('task') + $this->page());
    }

    public function complete(Request $request, int $post): RedirectResponse
    {
        DB::transaction(function () use ($request, $post): void {
            $task = $request->user()->biddingPosts()->lockForUpdate()->findOrFail($post);
            $assignment = $task->selection()->lockForUpdate()->firstOrFail();
            if ($assignment->status !== 'selected') {
                abort(409, 'This assignment cannot be marked complete.');
            }
            $assignment->update(['status' => 'completed']);
        });

        return redirect()->route('customer.bids.selection', $post)->with('status', 'Task marked complete. You can now leave a review.');
    }
}
