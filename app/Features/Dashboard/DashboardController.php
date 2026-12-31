<?php

/*
 * Feature: Customer dashboard.
 * How it works: Queries only the signed-in customer's booking totals and five newest booking records.
 */

namespace App\Features\Dashboard;

use App\Models\Dispute;
use App\Models\TaskAssignment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Feature: Dashboard. Coordinate the request flow for this feature; keep persistence in actions and models. */
class DashboardController
{
    public function __invoke(Request $request): View
    {
        // Dashboard step 1: all totals and recent rows are scoped to the authenticated customer.
        $customerName = $request->user()->name;
        $recentDisputes = Dispute::forParticipant($request->user())->latest('updated_at')->latest('id')->limit(5)->get();
        $recentAssignments = TaskAssignment::whereHas('post', fn ($query) => $query->where('customer_id', $request->user()->id))
            ->with('post', 'provider:id,name', 'acceptedBid', 'commissionObligation')->latest('selected_at')->latest('id')->limit(5)->get();
        $customerFirstName = explode(' ', $customerName)[0];
        $stats = $request->user()->bookings()->selectRaw("COUNT(*) AS total, COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed, COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending, COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled")->first()->getAttributes();
        // Dashboard step 2: cap the visible history at five; browser filtering never fetches other users.
        $recentBookings = $request->user()->bookings()->latest('created_at')->latest('id')->limit(5)->get()->toArray();
        $hasBookings = (int) $stats['total'] > 0;
        $hasPending = (int) $stats['pending'] > 0;
        $nextTitle = $hasPending ? 'Take a look at your pending activity' : ($hasBookings ? 'Pick up where you left off' : 'Start with the help you need');
        $nextCopy = $hasPending ? 'Review your pending booking records below, or explore the service catalog.' : 'Explore the service catalog and keep your saved activity in view.';

        return view('features.dashboard.index', compact('recentDisputes', 'recentAssignments', 'customerName', 'customerFirstName', 'stats', 'recentBookings', 'hasBookings', 'hasPending', 'nextTitle', 'nextCopy') + config('catalog') + ['today' => now()->format('l, F j, Y'), 'activePage' => 'dashboard', 'pageLabel' => 'Dashboard']);
    }
}
