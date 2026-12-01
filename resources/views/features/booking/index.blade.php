{{-- Feature: My Bookings. Display only the current customer's paginated booking snapshots. --}}
@extends('layouts.customer', ['feature' => 'booking'])
@section('title', 'My Bookings')
@section('body-class', 'booking-page')
@section('content')
<div class="booking-container">
    <nav class="booking-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('dashboard') }}">Dashboard</a><span aria-hidden="true">/</span><span aria-current="page">My Bookings</span></nav>
    <header class="booking-heading booking-heading-actions"><div><span class="booking-kicker">YOUR EVERYDAY, ORGANIZED</span><h1>My Bookings</h1><p>All your requests and recorded service history, in one place.</p></div><a class="booking-submit booking-link-button" href="{{ route('services.index') }}">Explore Services <span aria-hidden="true">&rarr;</span></a></header>
    @if($bookings->isEmpty())
        <section class="booking-empty"><span class="booking-empty-symbol" aria-hidden="true">&#9719;</span><h2>You haven't requested any services yet.</h2><p>A little help starts with finding the right service.</p><a class="booking-submit booking-link-button" href="{{ route('services.index') }}">Explore Services</a></section>
    @else
        <div class="booking-list" aria-label="Your bookings">
            @foreach($bookings as $booking)
                <article class="booking-list-item">
                    <div><span class="booking-reference">#MM-{{ $booking->id }}</span><h2><a href="{{ route('bookings.show', $booking) }}">{{ $booking->service_name }}</a></h2><p>Preferred date: {{ $booking->booking_date->format('M j, Y') }}</p></div>
                    <div class="booking-list-price"><span>Recorded starting amount</span><strong>BDT {{ number_format((float) $booking->amount, 2) }}</strong></div>
                    <span class="booking-status booking-status-{{ $booking->status }}">{{ ucfirst($booking->status) }}</span>
                    <a class="booking-text-link" href="{{ route('bookings.show', $booking) }}" aria-label="View booking #MM-{{ $booking->id }}">View details <span aria-hidden="true">&rarr;</span></a>
                </article>
            @endforeach
        </div>
        <nav class="booking-pagination" aria-label="Booking history pages">
            <p>{{ $bookings->firstItem() }}–{{ $bookings->lastItem() }} of {{ $bookings->total() }} bookings</p>
            <div>@if($bookings->previousPageUrl())<a class="booking-secondary" href="{{ $bookings->previousPageUrl() }}" rel="prev">Previous</a>@endif @if($bookings->nextPageUrl())<a class="booking-secondary" href="{{ $bookings->nextPageUrl() }}" rel="next">Next</a>@endif</div>
        </nav>
        <p class="booking-history-note">Pending requests are not confirmed appointments. Provider acceptance and payments are not available.</p>
    @endif
</div>
@endsection
