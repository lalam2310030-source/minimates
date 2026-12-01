{{-- Feature: Booking request form. Submit preferred date and instructions for the selected sample listing. --}}
@extends('layouts.customer', ['feature' => 'booking'])
@section('title', 'Book Your Service')
@section('body-class', 'booking-page')
@section('content')
<div class="booking-container">
    <nav class="booking-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('services.index') }}">Services</a><span aria-hidden="true">/</span>
        <a href="{{ route('services.show', ['service' => $service['id']]) }}">{{ $service['name'] }}</a>
        <span aria-hidden="true">/</span><span aria-current="page">Request booking</span>
    </nav>
    <header class="booking-heading">
        <span class="booking-kicker">A LITTLE HELP, PLANNED AHEAD</span>
        <h1>Book Your Service</h1>
        <p>Tell us when and where. We'll save your request so you can keep track of it.</p>
    </header>
    <div class="booking-layout">
        <section class="booking-form-card" aria-labelledby="booking-form-title">
            <div class="booking-card-heading"><span class="booking-step">01</span><div><h2 id="booking-form-title">Your request details</h2><p>A preferred date is a request, not a reserved appointment.</p></div></div>
            @include('components.form-errors')
            <form id="booking-form" method="POST" action="{{ route('bookings.store') }}" class="booking-form">
                @csrf
                <input type="hidden" name="service_catalog_id" value="{{ $service['id'] }}">
                <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                @error('service_catalog_id')<p class="booking-field-error">{{ $message }}</p>@enderror
                @error('submission_token')<p class="booking-field-error">{{ $message }}</p>@enderror
                <div class="booking-selected"><span>Selected service</span><strong>{{ $service['name'] }}</strong></div>
                <div class="booking-field">
                    <label for="booking-date">Preferred service date <span aria-hidden="true">*</span></label>
                    <input id="booking-date" type="date" name="booking_date" min="{{ now()->toDateString() }}" value="{{ is_string(old('booking_date')) ? old('booking_date') : '' }}" required aria-describedby="booking-date-help" @error('booking_date') aria-invalid="true" @enderror>
                    <p id="booking-date-help">Today or later, in {{ config('app.timezone') }}. Availability is not confirmed.</p>
                    <p class="booking-date-feedback" data-booking-date-feedback role="status" aria-live="polite"></p>
                    @error('booking_date')<p class="booking-field-error">{{ $message }}</p>@enderror
                </div>
                <div class="booking-field">
                    <label for="booking-address">Service location <span aria-hidden="true">*</span></label>
                    <input id="booking-address" type="text" name="service_address" autocomplete="street-address" maxlength="255" placeholder="House, road, area and city" value="{{ is_string(old('service_address')) ? old('service_address') : '' }}" required aria-describedby="booking-address-help" @error('service_address') aria-invalid="true" @enderror>
                    <p id="booking-address-help">Include enough detail to identify your service location.</p>
                    @error('service_address')<p class="booking-field-error">{{ $message }}</p>@enderror
                </div>
                <div class="booking-field">
                    <div class="booking-label-row"><label for="booking-notes">Service instructions <span class="booking-optional">(optional)</span></label><span data-booking-notes-count aria-hidden="true">0 / 2,000</span></div>
                    <textarea id="booking-notes" name="customer_notes" rows="5" maxlength="2000" placeholder="Anything helpful to know about the job or access to your location?" aria-describedby="booking-notes-help" @error('customer_notes') aria-invalid="true" @enderror>{{ is_string(old('customer_notes')) ? old('customer_notes') : '' }}</textarea>
                    <p id="booking-notes-help">Up to 2,000 characters. Please leave out payment details and passwords.</p>
                    @error('customer_notes')<p class="booking-field-error">{{ $message }}</p>@enderror
                </div>
                <div class="booking-customer"><span class="booking-step">02</span><div><h3>Requesting as {{ auth()->user()->name }}</h3><p>{{ auth()->user()->email }}</p><p>{{ auth()->user()->phone }}</p></div></div>
                <p class="booking-required-note">Fields marked * are required. No payment is collected.</p>
            </form>
        </section>
        <aside class="booking-summary-card" aria-labelledby="booking-summary-title">
            <img class="booking-service-image" src="{{ asset('assets/images/'.$service['image']) }}" alt="{{ $service['name'] }} illustration" width="640" height="400">
            <div class="booking-summary-body">
                <span class="booking-kicker">YOUR SERVICE SUMMARY</span>
                <h2 id="booking-summary-title">{{ $service['name'] }}</h2>
                <p>{{ $service['category_label'] }}</p>
                <dl class="booking-summary-facts"><div><dt>Sample provider</dt><dd>{{ $service['provider'] }}</dd></div><div><dt>Request status</dt><dd><span class="booking-status booking-status-pending">Pending</span></dd></div></dl>
                <div class="booking-price"><span>Indicative starting price</span><strong>BDT {{ number_format($service['price'], 2) }}</strong><p>A sample price, not a confirmed quote.</p></div>
                <div class="booking-notice"><strong>A request, with clear expectations.</strong><p>Sample providers are not verified or assigned. Availability and provider confirmation are not available in this version.</p></div>
                <button class="booking-submit" type="submit" form="booking-form">Request Booking <span aria-hidden="true">&rarr;</span></button>
                <p class="booking-submit-note">Saved to your account. No payment required.</p>
            </div>
        </aside>
    </div>
</div>
@endsection
