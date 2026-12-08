@extends('layouts.provider')
@section('title', 'My Assignments')
@section('content')
<div class="assignment-page">
    <section class="provider-welcome"><div><span class="eyebrow">YOUR SELECTED WORK</span><h1>My Assignments</h1><p>Review your assignments and confirm receipt.</p></div></section>
    <section class="provider-stats" aria-label="Assignment statistics">@foreach($stats as $label => $value)<article class="provider-stat"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></article>@endforeach</section>
    <form class="assignment-filters provider-panel" method="get" action="{{ route('provider.assignments.index') }}">
        <div><label for="assignment-search">Search task title</label><input id="assignment-search" name="search" maxlength="150" value="{{ $filters['search'] ?? '' }}" placeholder="Find an assignment"></div>
        <div><label for="assignment-category">Category</label><select id="assignment-category" name="category"><option value="">All categories</option>@foreach($categories as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div><label for="assignment-status">Status</label><select id="assignment-status" name="status"><option value="">All states</option>@foreach(['selected' => 'Awaiting acknowledgement', 'acknowledged' => 'Acknowledged', 'in_progress' => 'In Progress', 'completion_submitted' => 'Awaiting Customer Confirmation', 'completed' => 'Completed'] as $state => $label)<option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ $label }}</option>@endforeach</select></div>
        <button class="button button-primary" type="submit">Apply filters</button><a href="{{ route('provider.assignments.index') }}">Reset</a>
    </form>
    <p>{{ $assignments->total() }} matching assignments</p>
    <div class="assignment-list">@forelse($assignments as $assignment)
        <article class="assignment-card provider-panel"><div class="provider-section-heading"><span class="eyebrow">ASSIGNMENT #{{ $assignment->id }}</span><span class="assignment-status">{{ $assignment->state_label }}</span></div>
            <h2><a href="{{ route('provider.assignments.show', $assignment->id) }}">{{ $assignment->post->title }}</a></h2>
            <p>{{ $categories[$assignment->post->category] ?? $assignment->post->category }} &middot; {{ $assignment->post->location }}</p>
            <dl class="assignment-facts"><div><dt>Agreed offer</dt><dd>BDT {{ number_format($assignment->acceptedBid->amount, 2) }}</dd></div><div><dt>Preferred service date</dt><dd>{{ $assignment->post->preferred_date->format('d M Y') }}</dd></div><div><dt>Selected</dt><dd>{{ $assignment->selected_at->format('d M Y, g:i a') }} (Bangladesh)</dd></div></dl>
            <a class="button button-outline" href="{{ route('provider.assignments.show', $assignment->id) }}">View Details</a>
            <a class="button button-outline" href="{{ route('provider.task-progress.show', $assignment->id) }}">Task Progress</a>
            @include('features.provider-commission.assignment-status')
        </article>
    @empty<div class="provider-empty"><h2>No assignments found.</h2><p>Assignments appear here after a customer selects your bid. Try adjusting your filters.</p><a href="{{ route('provider.tasks.index') }}">Find available tasks</a></div>@endforelse</div>
    @include('features.provider.pagination', ['paginator' => $assignments])
</div>
@endsection
