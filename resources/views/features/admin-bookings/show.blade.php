@extends('layouts.admin')
@section('title', 'Booking #'.$booking->id)
@section('content')
<a class="admin-back" href="{{ route('admin.bookings.index') }}">&larr; All bookings</a>
<section class="admin-panel admin-detail"><h2>{{ $booking->service_name }}</h2><dl class="admin-facts"><div><dt>Customer</dt><dd>{{ $booking->customer?->name }}</dd></div><div><dt>Display provider</dt><dd>{{ $booking->provider_name }}</dd></div><div><dt>Booking date</dt><dd>{{ $booking->booking_date->format('d M Y') }}</dd></div><div><dt>Amount</dt><dd>BDT {{ number_format($booking->amount, 2) }}</dd></div><div><dt>Status</dt><dd>{{ ucfirst($booking->status) }}</dd></div><div><dt>Created</dt><dd>{{ $booking->created_at->format('d M Y, H:i') }}</dd></div><div><dt>Service address</dt><dd>{{ $booking->service_address ?? 'Not recorded' }}</dd></div></dl><h3>Customer notes</h3><p class="admin-prose">{{ $booking->customer_notes ?? 'No notes provided.' }}</p><p class="admin-note">The display provider comes from the service catalog. Provider confirmation and payment status are unavailable.</p></section>
@endsection
