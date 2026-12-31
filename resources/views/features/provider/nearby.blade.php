@extends('layouts.provider')
@section('title', 'Nearby open requests')
@section('content')
<section class="provider-welcome"><div><span class="eyebrow">WORK IN YOUR SERVICE AREA</span><h1>Nearby open requests</h1><p>Matches use your professional profile categories and service area. Nearest first uses your approximate service center, when saved.</p></div></section>
<div class="notice"><p>Distances are rounded approximate straight-line estimates, not driving distance or arrival times. Requests without usable coordinates remain area matches. <a href="{{ route('provider.profile.edit') }}">Update your service profile</a> to change your coverage or service center.</p></div>
<form method="get" action="{{ route('provider.nearby.index') }}" class="provider-filter" aria-label="Filter nearby requests">
    <label>Search request titles<input type="search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}"></label>
    <label>Category<select name="category"><option value="">All my categories</option>@foreach($categories as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label>Area<input name="location" maxlength="255" value="{{ $filters['location'] ?? '' }}"></label>
    <label>Minimum budget<input type="number" name="budget_min" min="0" max="99999999.99" step="0.01" value="{{ $filters['budget_min'] ?? '' }}"></label>
    <label>Maximum budget<input type="number" name="budget_max" min="0" max="99999999.99" step="0.01" value="{{ $filters['budget_max'] ?? '' }}"></label>
    <label>Sort by<select name="sort">@foreach(['nearest' => 'Nearest first', 'newest' => 'Newest first', 'deadline' => 'Closing soon', 'budget_high' => 'Highest budget', 'budget_low' => 'Lowest budget'] as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'nearest') === $key)>{{ $label }}</option>@endforeach</select></label>
    <div class="provider-filter-actions"><button class="button button-primary" type="submit">Apply filters</button><a href="{{ route('provider.nearby.index') }}">Reset filters</a></div>
</form>
<div class="provider-section-heading"><h2>Eligible open requests</h2><span>{{ $tasks->total() }} results</span></div>
<div class="provider-task-grid">
@forelse($tasks as $task)
    <article class="provider-task-card">
        <span class="provider-tag">{{ $categories[$task['category']] ?? $task['category'] }}</span>
        <h3>Service request #{{ $task['id'] }}</h3>
        <p>{{ $task['area'] }}</p>
        <p>{{ $task['distance'] === null ? 'Area match' : 'Approximately '.number_format($task['distance']).' km straight-line distance' }}</p>
        <p>Preferred date: {{ $task['preferred_date'] }}</p>
        <p>Budget: BDT {{ number_format($task['budget_min'], 2) }} &ndash; {{ number_format($task['budget_max'], 2) }}</p>
        <a class="button button-outline" href="{{ route('provider.bids.create', $task['id']) }}">Review request / Submit proposal</a>
    </article>
@empty
    <section class="provider-empty"><h3>No eligible nearby requests.</h3><p>Check your profile categories and service area, broaden these filters, or return later. Requests you have already bid on are in My bids.</p><a href="{{ route('provider.profile.edit') }}">Review professional profile</a></section>
@endforelse
</div>
@include('features.provider.pagination', ['paginator' => $tasks])
<p>A proposal goes through the existing bidding flow. Only the customer's later acceptance selects a provider.</p>
@endsection
