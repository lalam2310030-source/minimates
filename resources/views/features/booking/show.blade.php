{{-- Feature: Booking details. Show the saved snapshot without implying a provider assignment. --}}
@extends('layouts.customer', ['feature' => 'booking'])
@section('title', 'Booking #MM-'.$booking->id)
@section('body-class', 'booking-page')
@section('content')
<div class="booking-container">
    <nav class="booking-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('bookings.index') }}">My Bookings</a><span aria-hidden="true">/</span><span aria-current="page">#MM-{{ $booking->id }}</span></nav>
    <header class="booking-heading"><span class="booking-kicker">YOUR SAVED REQUEST</span><h1>Booking #MM-{{ $booking->id }}</h1><p>{{ $booking->service_name }}</p></header>
    @if(session('success'))<div class="booking-success" role="status">{{ session('success') }}</div>@endif
    @if($booking->status === 'pending')
        <div class="booking-notice booking-confirmation"><span class="booking-status booking-status-pending">Pending request</span><h2>Request recorded. Confirmation is still pending.</h2><p>Your booking request has been recorded. Provider confirmation is not available in the current version.</p></div>
    @else
        <div class="booking-notice"><span class="booking-status booking-status-{{ $booking->status }}">{{ ucfirst($booking->status) }}</span><p>This page displays your saved booking history. It does not provide live provider updates.</p></div>
    @endif
    <section class="booking-details booking-form-card" aria-labelledby="booking-details-title">
        <div class="booking-card-heading"><span class="booking-step">#</span><div><h2 id="booking-details-title">Booking details</h2><p>Saved values stay the same when the sample catalog changes.</p></div></div>
        <dl class="booking-detail-grid">
            <div><dt>Service</dt><dd>{{ $booking->service_name }}</dd></div>
            <div><dt>Recorded provider name</dt><dd>{{ $booking->provider_name }}</dd></div>
            <div><dt>Preferred service date</dt><dd>{{ $booking->booking_date->format('l, F j, Y') }}</dd></div>
            <div><dt>Recorded starting amount</dt><dd class="booking-detail-amount">BDT {{ number_format((float) $booking->amount, 2) }}</dd></div>
            <div><dt>Status</dt><dd><span class="booking-status booking-status-{{ $booking->status }}">{{ ucfirst($booking->status) }}</span></dd></div>
            <div><dt>Requested / recorded at ({{ config('app.timezone') }})</dt><dd>{{ $booking->created_at->timezone(config('app.timezone'))->format('M j, Y, g:i a') }}</dd></div>
            <div class="booking-detail-wide"><dt>Service location</dt><dd>{{ $booking->service_address ?? 'Not recorded for this historical booking.' }}</dd></div>
            <div class="booking-detail-wide"><dt>Service instructions</dt><dd class="booking-notes">{{ $booking->customer_notes ?? 'No instructions recorded.' }}</dd></div>
            <div><dt>Catalog reference</dt><dd>{{ $booking->service_catalog_id ?? 'Historical booking' }}</dd></div>
        </dl>
        <p class="booking-history-note">For catalog requests, provider names and starting amounts are sample information. This record is not a verified quote, assignment or payment.</p>
    </section>
    <div class="booking-actions"><a class="booking-submit booking-link-button" href="{{ route('bookings.index') }}">Back to My Bookings</a><a class="booking-secondary" href="{{ route('dashboard') }}">Customer Dashboard</a></div>
</div>
@if($booking->created_at->gte(now()->subDays(180)))
<p><a class="button button-outline" href="{{ route('disputes.create', ['service_type' => 'booking', 'service_id' => $booking->id]) }}">Open a service dispute</a></p>
@else<p>New service cases must be opened within 180 days of booking creation.</p>@endif
<p class="booking-notice">Payment unavailable until service confirmation is implemented.</p>
@endsection
