<?php

namespace App\Features\Provider;

use App\Features\PaymentMethods\CashMonitoring;
use App\Models\BiddingPost;
use App\Models\Dispute;
use App\Models\ProviderCommissionObligation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ProviderDashboardController
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $stats = [
            'Available tasks' => BiddingPost::available()->count(),
            'Total bids' => $user->bids()->count(),
            'Submitted bids' => $user->bids()->where('status', 'submitted')->count(),
            'Withdrawn bids' => $user->bids()->where('status', 'withdrawn')->count(),
            'Accepted selections' => $user->selections()->count(),
            'Total Assignments' => $user->selections()->count(),
            'Awaiting Acknowledgement' => $user->selections()->where('status', 'selected')->count(),
            'Acknowledged Assignments' => $user->selections()->where('status', 'acknowledged')->count(),
            'In Progress' => $user->selections()->where('status', 'in_progress')->count(),
            'Awaiting Customer Confirmation' => $user->selections()->where('status', 'completion_submitted')->count(),
            'Completed Tasks' => $user->selections()->where('status', 'completed')->count(),
        ];

        return view('features.provider.dashboard', [
            'commissionRecords' => ProviderCommissionObligation::where('provider_id', $user->id)->where('financial_status', '!=', 'financially_closed')->with('assignment.post', 'assignment.commissionObligation')->oldest('id')->limit(5)->get(),
            'cashPayments' => CashMonitoring::awaitingProvider($user->id)->with(['customer:id,name', 'assignment.post', 'cashConfirmations' => fn ($q) => $q->where('scope', 'handover')])->oldest('id')->limit(5)->get(),
            'cashAwaitingCount' => CashMonitoring::awaitingProvider($user->id)->count(),
            'recentDisputes' => Dispute::forParticipant($user)->latest('updated_at')->latest('id')->limit(5)->get(),
            'stats' => $stats, 'profile' => $user->providerProfile,
            'recentAssignments' => $user->selections()->with('post.customer:id,name,account_type', 'acceptedBid', 'provider:id,name,account_type', 'commissionObligation')->latest('selected_at')->latest('id')->limit(3)->get(),
            'feature' => 'task-assignment',
            'tasks' => BiddingPost::available()->latest('created_at')->latest('id')->limit(4)->get(),
            'recentBids' => $user->bids()->with('post.selection')->latest('created_at')->latest('id')->limit(3)->get(),
            'recentMessages' => $user->unreadNotifications()->where('data->event', 'message_received')->latest()->limit(5)->get(),
            'categories' => config('tasks.categories'), 'activePage' => 'dashboard', 'pageLabel' => 'Provider dashboard',
        ]);
    }
}
