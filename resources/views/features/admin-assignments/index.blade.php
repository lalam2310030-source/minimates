@extends('layouts.admin')
@section('title', 'Assignments')
@section('intro', 'Selected offers and the path to customer-confirmed completion.')
@section('content')
@include('features.admin-dashboard.filters', ['placeholder' => 'Customer or provider'])
<p class="admin-note">Date filters and sorting use the selection timestamp. Agreed bid amounts are not earnings.</p>
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Assignments" tabindex="0"><table class="admin-table"><caption>Accepted task assignments</caption><thead><tr><th>Assignment / task</th><th>Customer</th><th>Provider</th><th>Agreed amount</th><th>Selected</th><th>Acknowledged</th><th>State</th></tr></thead><tbody>@forelse($assignments as $assignment)<tr><td><a href="{{ route('admin.assignments.show', $assignment->id) }}">#{{ $assignment->id }}</a><small>{{ $assignment->post?->title }}</small></td><td>{{ $assignment->post?->customer?->name }}</td><td>{{ $assignment->provider?->name }}</td><td>BDT {{ number_format($assignment->acceptedBid?->amount, 2) }}</td><td>{{ $assignment->selected_at->format('d M Y, H:i') }}</td><td>{{ $assignment->acknowledged_at?->format('d M Y, H:i') ?? 'Not yet' }}</td><td><span class="admin-pill">{{ $assignment->state_label }}</span></td></tr>@empty<tr><td colspan="7" class="admin-empty">No assignments match these filters.</td></tr>@endforelse</tbody></table></div>@include('features.admin-dashboard.pagination', ['paginator' => $assignments])</section>
@endsection
