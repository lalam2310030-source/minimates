<?php

namespace App\Features\AdminUsers;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AdminUserController
{
    public function index(Request $request)
    {
        $role = $request->route('accountRole');
        $filters = AdminFilters::read($request, ['active', 'suspended']);
        $query = User::where('account_type', $role)->with(['providerProfile', 'approvedVerification', 'latestVerification'])->withCount([
            'bookings', 'biddingPosts', 'bids as submitted_bids_count' => fn ($q) => $q->where('status', 'submitted'),
            'selections', 'selections as completed_count' => fn ($q) => $q->where('status', 'completed'),
        ]);
        if (! empty($filters['status'])) {
            $query->where('account_status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            AdminFilters::search($query, ['name', 'email'], $term);
        }

        return view('features.admin-users.index', ['users' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'role' => $role, 'statuses' => ['active', 'suspended']]);
    }

    public function show(Request $request, User $user)
    {
        $role = $request->route('accountRole');
        abort_unless($user->account_type === $role, 404);
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'audit_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $user->load(['providerProfile', 'approvedVerification', 'latestVerification'])->loadCount(['bookings', 'biddingPosts', 'bids', 'selections',
            'selections as completed_count' => fn ($q) => $q->where('status', 'completed')]);
        $history = $role === 'customer'
            ? $user->biddingPosts()->withCount('bids')->latest('id')->paginate(15)
            : $user->selections()->with(['post.customer', 'acceptedBid'])->latest('id')->paginate(15);

        $logs = AdminAuditLog::with('admin')->where('target_type', 'user')->where('target_id', $user->id)->latest('id')->paginate(10, ['*'], 'audit_page')->withQueryString();

        return view('features.admin-users.show', compact('user', 'role', 'history', 'logs'));
    }
}
