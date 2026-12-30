<?php

namespace App\Features\Reviews;

use App\Models\Review;
use App\Models\TaskAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReviewController
{
    public function create(int $assignment): View
    {
        $task = TaskAssignment::with(['post', 'provider'])->whereHas('post', fn ($q) => $q->where('customer_id', auth()->id()))->findOrFail($assignment);
        abort_unless($task->status === 'completed' && $task->completed_at !== null, 403);

        return view('features.reviews.create', compact('task') + ['feature' => 'provider', 'activePage' => 'bidding-posts', 'pageLabel' => 'Reviews']);
    }

    public function store(StoreReviewRequest $request, int $assignment): RedirectResponse
    {
        $task = TaskAssignment::with('post')->whereHas('post', fn ($q) => $q->where('customer_id', $request->user()->id))->findOrFail($assignment);
        abort_unless($task->status === 'completed' && $task->completed_at !== null, 403);
        if (Review::where('assignment_id', $task->id)->exists()) {
            return back()->withErrors(['review' => 'This completed task has already been reviewed.']);
        }
        Review::create(['assignment_id' => $task->id, 'customer_id' => $request->user()->id, 'provider_id' => $task->provider_id] + $request->validated());

        return redirect()->route('provider.reviews', $task->provider_id)->with('status', 'Your review was submitted.');
    }

    public function index(int $provider): View
    {
        $reviews = Review::where('provider_id', $provider)->latest()->paginate(10);
        $average = (float) Review::where('provider_id', $provider)->avg('rating');

        return view('features.reviews.index', compact('reviews', 'average', 'provider') + ['feature' => 'provider', 'activePage' => 'profile', 'pageLabel' => 'Provider reviews']);
    }
}
