@extends('layouts.provider')
@section('title', 'Find tasks')
@section('content')
<section class="provider-welcome"><div><span class="eyebrow">WORK THAT FITS YOUR SKILLS</span><h1>Find your next task.</h1><p>Explore open customer requests. All budgets are in BDT.</p></div></section>
<form method="get" action="{{ route('provider.tasks.index') }}" class="provider-filter" aria-label="Filter tasks">
    <label class="provider-search">Search tasks<input type="search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}" placeholder="What work are you looking for?"></label>
    <label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
    <label>Location<input name="location" maxlength="255" value="{{ $filters['location'] ?? '' }}" placeholder="Area or city"></label>
    <label>Minimum budget<input type="number" name="budget_min" min="0" max="99999999.99" step="0.01" value="{{ $filters['budget_min'] ?? '' }}" placeholder="BDT"></label>
    <label>Maximum budget<input type="number" name="budget_max" min="0" max="99999999.99" step="0.01" value="{{ $filters['budget_max'] ?? '' }}" placeholder="BDT"></label>
    <label>Sort by<select name="sort">@foreach(['newest' => 'Newest first', 'deadline' => 'Closing soon', 'budget_high' => 'Highest budget', 'budget_low' => 'Lowest budget'] as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>@endforeach</select></label>
    <div class="provider-filter-actions"><button class="button button-primary" type="submit">Apply filters</button><a href="{{ route('provider.tasks.index') }}">Reset filters</a></div>
</form>
<div class="provider-section-heading"><h2>Available tasks</h2><span>{{ $tasks->total() }} {{ Str::plural('result', $tasks->total()) }}</span></div>
<div class="provider-task-grid">@forelse($tasks as $task) @include('features.provider.task-card') @empty <div class="provider-empty"><h3>No tasks found.</h3><p>Try another category, location or budget, or check back for new requests.</p><a href="{{ route('provider.tasks.index') }}">Clear all filters →</a></div>@endforelse</div>
@include('features.provider.pagination', ['paginator' => $tasks])
@endsection
