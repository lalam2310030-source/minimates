<?php

namespace App\Features\AdminBookings;

use App\Features\AdminDashboard\AdminFilters;
use App\Models\Booking;
use Illuminate\Http\Request;

class AdminBookingController
{
    public function index(Request $request)
    {
        $statuses = ['pending', 'completed', 'cancelled'];
        $filters = AdminFilters::read($request, $statuses);
        $query = Booking::with('customer');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if ($term = AdminFilters::term($filters)) {
            $query->where(function ($q) use ($term) {
                $q->whereRaw("service_name LIKE ? ESCAPE '!'", [$term])->orWhereHas('customer', function ($customer) use ($term) {
                    AdminFilters::search($customer, ['name', 'email'], $term);
                });
            });
        }

        return view('features.admin-bookings.index', ['bookings' => AdminFilters::apply($query, $filters)->paginate(20)->withQueryString(), 'statuses' => $statuses]);
    }

    public function show(Booking $booking)
    {
        return view('features.admin-bookings.show', ['booking' => $booking->load('customer')]);
    }
}
