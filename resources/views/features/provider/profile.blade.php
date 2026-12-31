@extends('layouts.provider')
@section('title', 'Professional profile')
@section('content')
@php
    // Validation can flash arrays for text fields. Render only scalar values back into controls.
    $field = function ($key, $default = '') { $value = old($key, $default); return is_scalar($value) ? $value : ''; };
    $selectedCategories = old('categories', $profile?->categories ?? []);
    $selectedCategories = is_array($selectedCategories) ? $selectedCategories : [];
@endphp
<section class="provider-welcome"><div><span class="eyebrow">INTRODUCE YOUR EXPERTISE</span><h1>Your professional profile.</h1><p>Tell us what you do best and where you work.</p></div></section>
<form method="post" action="{{ route('provider.profile.update') }}" class="provider-panel provider-profile-form">
    @csrf @method('PUT')
    <label>Full name<input name="name" required minlength="2" maxlength="100" autocomplete="name" value="{{ $field('name', $user->name) }}"></label>
    <label>Phone number<input type="tel" name="phone" required maxlength="20" autocomplete="tel" value="{{ $field('phone', $user->phone) }}"></label>
    <label class="provider-wide">Professional headline<input name="headline" required minlength="5" maxlength="150" placeholder="e.g. Experienced residential electrician" value="{{ $field('headline', $profile?->headline) }}"></label>
    <label class="provider-wide">About your work<textarea name="bio" required minlength="20" maxlength="5000" rows="6" placeholder="Share your skills, experience and approach to customer work.">{{ $field('bio', $profile?->bio) }}</textarea></label>
    <fieldset class="provider-wide"><legend>Service categories <span>(choose at least one)</span></legend><div class="provider-category-options">@foreach($categories as $key => $label)<label><input type="checkbox" name="categories[]" value="{{ $key }}" @checked(in_array($key, $selectedCategories, true))>{{ $label }}</label>@endforeach</div></fieldset>
    <label class="provider-wide">Service area<input name="service_area" required minlength="3" maxlength="255" placeholder="e.g. Dhanmondi, Mohammadpur, Dhaka" value="{{ $field('service_area', $profile?->service_area) }}"></label>
    <fieldset class="provider-wide"><legend>Approximate service location (optional)</legend>
        <p>Choose a public service-area center, not your home address. Coordinates are rounded to two decimal places before storage (roughly a kilometer). Customers see only approximate distance. Clear both fields to remove this location.</p>
        <label>Service latitude<input type="number" name="service_latitude" min="-90" max="90" step="any" value="{{ $field('service_latitude', $profile?->service_latitude) }}"></label>
        <label>Service longitude<input type="number" name="service_longitude" min="-180" max="180" step="any" value="{{ $field('service_longitude', $profile?->service_longitude) }}"></label>
    </fieldset>
    <label>Years of experience<input type="number" name="years_experience" required min="0" max="80" step="1" value="{{ $field('years_experience', $profile?->years_experience ?? 0) }}"></label>
    <label>Hourly rate in BDT (optional)<input type="number" name="hourly_rate" min="0.01" max="99999999.99" step="0.01" value="{{ $field('hourly_rate', $profile?->hourly_rate) }}"></label>
    <div class="provider-wide"><button class="button button-primary" type="submit">Save professional profile</button><p class="provider-form-help">Your account email stays {{ $user->email }}. Profile details are self-reported.</p></div>
</form>
@include('features.provider-verification.status')
<section class="provider-panel" aria-labelledby="provider-reviews-title"><h2 id="provider-reviews-title">Customer reviews</h2><p>{{ $reviewCount }} {{ Str::plural('verified review', $reviewCount) }} · {{ $reviewCount ? number_format($ratingAverage, 1).' / 5 average rating' : 'No reviews yet' }}</p><a class="button button-outline" href="{{ route('provider.reviews', $user->id) }}">View all reviews</a>@foreach($reviews as $review)<article><h3>{{ $review->rating }} / 5 stars</h3><p>{{ $review->comment }}</p><small>Completed task review by {{ $review->customer->name }}</small></article>@endforeach</section>
@endsection
