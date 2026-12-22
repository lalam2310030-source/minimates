<?php

namespace App\Features\Provider;

use App\Models\BiddingPost;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TaskDiscoveryController
{
    public function index(TaskFilterRequest $request): View
    {
        $filters = $request->validated();
        $query = BiddingPost::available();
        // Use a portable literal substring match: escape LIKE's wildcards with '!'.
        $pattern = fn (string $value) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
        if ($request->filled('q')) {
            $value = $pattern($filters['q']);
            $query->where(fn ($q) => $q->whereRaw("title LIKE ? ESCAPE '!'", [$value])
                ->orWhereRaw("description LIKE ? ESCAPE '!'", [$value]));
        }
        if ($request->filled('location')) {
            $query->whereRaw("location LIKE ? ESCAPE '!'", [$pattern($filters['location'])]);
        }
        if ($request->filled('category')) {
            $query->where('category', $filters['category']);
        }
        // Budget filters select tasks whose offered range overlaps the requested range.
        if ($request->filled('budget_min')) {
            $query->where('budget_max', '>=', $filters['budget_min']);
        }
        if ($request->filled('budget_max')) {
            $query->where('budget_min', '<=', $filters['budget_max']);
        }
        [$column, $direction] = match ($filters['sort'] ?? 'newest') {
            'deadline' => ['bidding_deadline', 'asc'], 'budget_high' => ['budget_max', 'desc'],
            'budget_low' => ['budget_min', 'asc'], default => ['created_at', 'desc'],
        };
        $tasks = $query->orderBy($column, $direction)->orderByDesc('id')->paginate(12)->withQueryString();

        return view('features.provider.tasks', compact('tasks', 'filters') + [
            'categories' => config('tasks.categories'), 'activePage' => 'tasks', 'pageLabel' => 'Find tasks',
        ]);
    }

    public function show(Request $request, int $task): View
    {
        // Unavailable tasks remain visible only to providers with their own recorded bid.
        $post = BiddingPost::whereKey($task)->where(function ($query) use ($request) {
            $query->where(fn ($available) => $available->available())
                ->orWhereHas('bids', fn ($bids) => $bids->where('provider_id', $request->user()->id));
        })->where(function ($q) use ($request) {
            $q->where('moderation_status', 'visible')->orWhereHas('selection', fn ($selection) => $selection->where('provider_id', $request->user()->id));
        })->with('customer:id,name')->firstOrFail();

        return view('features.provider.task', [
            'task' => $post, 'bid' => $request->user()->bids()->where('post_id', $post->id)->first(),
            'available' => BiddingPost::available()->whereKey($post->id)->exists(),
            'categories' => config('tasks.categories'), 'activePage' => 'tasks', 'pageLabel' => 'Task details',
        ]);
    }
}
