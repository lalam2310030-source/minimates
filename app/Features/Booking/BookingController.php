<?php

/* Feature: Customer booking requests. Render the form, persist requests and show only owned history. */

namespace App\Features\Booking;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BookingController
{
    public function create(Request $request, BookingService $bookings): View
    {
        $id = $request->query('service');
        abort_unless(is_string($id), 404);
        $service = $bookings->catalogService($id);
        $previousToken = old('submission_token');
        $submissionToken = is_string($previousToken) && Str::isUuid($previousToken)
            ? $previousToken : (string) Str::uuid();

        return view('features.booking.create', compact('service', 'submissionToken') + [
            'activePage' => 'bookings', 'pageLabel' => 'Request a booking',
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $booking = $bookings->store($request->user(), $request->validated());

        return redirect()->route('bookings.show', $booking)->with('success',
            $booking->wasRecentlyCreated ? 'Your booking request has been recorded.' : 'This request has already been recorded.');
    }

    public function index(Request $request): View
    {
        $bookings = $request->user()->bookings()->latest('created_at')->latest('id')->paginate(10);

        return view('features.booking.index', compact('bookings') + [
            'activePage' => 'bookings', 'pageLabel' => 'My bookings',
        ]);
    }

    public function show(Request $request, string $booking): View
    {
        // A scoped query returns the same 404 for missing and unowned references.
        $booking = $request->user()->bookings()->findOrFail($booking);

        return view('features.booking.show', compact('booking') + [
            'activePage' => 'bookings', 'pageLabel' => 'Booking details',
        ]);
    }
}
