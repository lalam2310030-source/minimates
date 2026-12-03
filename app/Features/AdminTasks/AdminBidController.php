<?php

namespace App\Features\AdminTasks;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\Bid;
use Illuminate\Http\Request;

class AdminBidController
{
    public function index(Request $request)
    {
        $statuses = ['submitted', 'withdrawn'];
        $filters = AdminFilters::read($request, $statuses);
        $query = Bid::with(['provider', 'post', 'selectedAssignment']);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term, $filters) {
                if (ctype_digit(trim($filters['q']))) {
                    $q->where('id', trim($filters['q']));
                }
                $q->orWhereHas('post', function ($post) use ($term) {
                    AdminFilters::search($post, ['title'], $term);
                })->orWhereHas('provider', function ($provider) use ($term) {
                    AdminFilters::search($provider, ['name', 'email'], $term);
                });
            });
        }

        return view('features.admin-tasks.bids', ['bids' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }
}
