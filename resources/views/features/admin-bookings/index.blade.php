@extends('layouts.admin')
@section('title', 'Bookings')
@section('intro', 'Monitor direct service requests and their recorded status.')
@section('content')
@include('features.admin-dashboard.filters', ['placeholder' => 'Customer or service'])
<p class="admin-note">Catalog provider names are display information. A booking does not establish provider acceptance.</p>
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Bookings" tabindex="0"><table class="admin-table"><caption>Service bookings · sorted by creation date</caption><thead><tr><th>Reference</th><th>Customer</th><th>Service / display provider</th><th>Booking date</th><th>Amount</th><th>Status</th><th>Created</th></tr></thead><tbody>@forelse($bookings as $booking)<tr><td><a href="{{ route('admin.bookings.show', $booking->id) }}">#{{ $booking->id }}</a></td><td>{{ $booking->customer?->name }}</td><td><strong>{{ $booking->service_name }}</strong><small>{{ $booking->provider_name }}</small></td><td>{{ $booking->booking_date->format('d M Y') }}</td><td>BDT {{ number_format($booking->amount, 2) }}</td><td><span class="admin-pill">{{ ucfirst($booking->status) }}</span></td><td>{{ $booking->created_at->format('d M Y, H:i') }}</td></tr>@empty<tr><td colspan="7" class="admin-empty">No bookings match these filters.</td></tr>@endforelse</tbody></table></div>@include('features.admin-dashboard.pagination', ['paginator' => $bookings])</section>
@endsection
