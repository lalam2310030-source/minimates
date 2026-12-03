<?php

namespace App\Features\AdminTasks;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\AdminAuditLog;
use App\Models\BiddingPost;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminTaskController
{
    public function index(Request $request)
    {
        $statuses = ['open', 'closed', 'cancelled'];
        $categories = array_keys(config('tasks.categories', []));
        $filters = AdminFilters::read($request, $statuses, ['category' => ['nullable', Rule::in($categories)], 'moderation' => ['nullable', Rule::in(['visible', 'hidden'])]]);
        $query = BiddingPost::with(['customer', 'selection'])->withCount('bids');
        if (! empty($filters['moderation'])) {
            $query->where('moderation_status', $filters['moderation']);
        }
        foreach (['status', 'category'] as $key) {
            if (! empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if ($term = AdminFilters::term($filters)) {
            AdminFilters::search($query, ['title', 'description', 'location'], $term);
        }

        return view('features.admin-tasks.index', ['posts' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses, 'categories' => $categories]);
    }

    public function show(Request $request, BiddingPost $post)
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'audit_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $post->load(['customer', 'selection.provider']);
        $bids = $post->bids()->with(['provider', 'post', 'selectedAssignment'])->latest('id')->paginate(15);

        $logs = AdminAuditLog::with('admin')->where('target_type', 'bidding_post')->where('target_id', $post->id)->latest('id')->paginate(10, ['*'], 'audit_page')->withQueryString();

        return view('features.admin-tasks.show', compact('post', 'bids', 'logs'));
    }
}
