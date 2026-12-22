<?php

namespace App\Features\AdminAnalytics;

use App\Models\Bid;
use App\Models\BiddingPost;
use App\Models\Booking;
use App\Models\TaskAssignment;
use App\Models\User;

class AdminAnalyticsController
{
    public function index()
    {
        $start = now()->startOfMonth()->subMonths(11);
        $end = now()->startOfMonth()->addMonth();
        $monthly = function ($query) use ($start, $end) {
            $expression = $query->getConnection()->getDriverName() === 'sqlite'
                ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')";

            return $query->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->selectRaw("$expression as period, COUNT(*) as total")->groupByRaw($expression)->orderBy('period')->pluck('total', 'period')->all();
        };
        $registrations = $monthly(User::whereIn('account_type', ['customer', 'provider']));
        $submitted = $monthly(Bid::where('status', 'submitted'));
        $periods = [];
        for ($i = 0; $i < 12; $i++) {
            $periods[] = $start->copy()->addMonths($i)->format('Y-m');
        }
        $fill = fn ($data) => array_replace(array_fill_keys($periods, 0), $data);
        $group = fn ($query, $column) => $query->selectRaw("$column, COUNT(*) as total")->groupBy($column)->pluck('total', $column)->all();
        $charts = [
            'New registrations · last 12 months' => $fill($registrations),
            'Customers and providers · all time' => $group(User::whereIn('account_type', ['customer', 'provider']), 'account_type'),
            'Bookings by status · all time' => $group(Booking::query(), 'status'),
            'Task posts by status · all time' => $group(BiddingPost::query(), 'status'),
            'Currently submitted bids by creation month · last 12 months' => $fill($submitted),
            'Assignments by state · all time' => $group(TaskAssignment::query(), 'status'),
        ];

        return view('features.admin-analytics.index', compact('charts'));
    }
}
