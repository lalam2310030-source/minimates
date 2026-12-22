<?php

namespace App\Features\AdminDashboard;

use App\Features\AdminFinancialAnalytics\FinancialAnalytics;
use App\Models\Bid;
use App\Models\BiddingPost;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\ProviderVerificationRequest;
use App\Models\Report;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Contracts\View\View;

class AdminDashboardController
{
    public function index(): View
    {
        $stats = [
            'Total customers' => User::where('account_type', 'customer')->count(),
            'Total providers' => User::where('account_type', 'provider')->count(),
            'Total bookings' => Booking::count(),
            'Pending bookings' => Booking::where('status', 'pending')->count(),
            'Total task posts' => BiddingPost::count(),
            'Open tasks' => BiddingPost::where('status', 'open')->count(),
            'Submitted bids' => Bid::where('status', 'submitted')->count(),
            'Selected / assigned tasks' => TaskAssignment::count(),
            'Completed tasks' => TaskAssignment::where('status', 'completed')->count(),
            'Suspended customers' => User::where('account_type', 'customer')->where('account_status', 'suspended')->count(),
            'Suspended providers' => User::where('account_type', 'provider')->where('account_status', 'suspended')->count(),
            'Pending verifications' => ProviderVerificationRequest::where('status', 'pending')->count(),
            'Open reports' => Report::whereIn('status', ['submitted', 'under_review'])->count(),
            'Hidden tasks' => BiddingPost::where('moderation_status', 'hidden')->count(),
            'Total disputes' => Dispute::count(),
            'Submitted disputes' => Dispute::where('status', 'submitted')->count(),
            'Disputes under review' => Dispute::where('status', 'under_review')->count(),
            'Awaiting dispute responses' => Dispute::where('status', 'awaiting_response')->count(),
            'Resolved disputes' => Dispute::where('status', 'resolved')->count(),
        ];
        $activity = collect();
        foreach ([
            [User::whereIn('account_type', ['customer', 'provider']), 'Registration', 'admin.users'],
            [Booking::query(), 'Booking', 'admin.bookings.show'],
            [BiddingPost::query(), 'Task post', 'admin.tasks.show'],
            [Bid::query(), 'Bid', 'admin.bids.index'],
            [TaskAssignment::query(), 'Assignment selected', 'admin.assignments.show'],
            [TaskAssignment::where('status', 'completed'), 'Task completed', 'admin.assignments.show'],
        ] as [$query, $label, $route]) {
            $date = $label === 'Task completed' ? 'completed_at' : ($label === 'Assignment selected' ? 'selected_at' : 'created_at');
            foreach ($query->whereNotNull($date)->orderByDesc($date)->orderByDesc('id')->limit(5)->get() as $record) {
                $url = match ($route) {
                    'admin.users' => route('admin.'.($record->isProvider() ? 'providers' : 'customers').'.show', $record->id),
                    'admin.bids.index' => route($route, ['q' => (string) $record->id]),
                    default => route($route, $record->id),
                };
                $activity->push(['label' => $label, 'description' => $record->name ?? $record->title ?? '#'.$record->id, 'at' => $record->$date, 'url' => $url]);
            }
        }

        return view('features.admin-dashboard.index', ['stats' => $stats, 'financialStats' => FinancialAnalytics::metrics(), 'activity' => $activity->sortByDesc('at')->take(15), 'recentDisputes' => Dispute::latest('updated_at')->latest('id')->limit(5)->get()]);
    }
}
