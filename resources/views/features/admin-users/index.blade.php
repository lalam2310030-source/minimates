@extends('layouts.admin')
@section('title', $role === 'customer' ? 'Customers' : 'Providers')
@section('intro', 'Find accounts and inspect their marketplace activity.')
@section('content')
@include('features.admin-dashboard.filters', ['placeholder' => 'Name or email'])
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Accounts" tabindex="0"><table class="admin-table"><caption>{{ ucfirst($role) }} accounts</caption><thead><tr><th>ID</th><th>Name / email</th><th>Phone</th><th>Registered</th>@if($role === 'customer')<th>Bookings</th><th>Task posts</th>@else<th>Profile / service area</th><th>Submitted bids</th><th>Assignments / completed</th>@endif<th>Details</th></tr></thead><tbody>
@forelse($users as $user)<tr><td>#{{ $user->id }}</td><td><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></td><td>{{ $user->phone }}</td><td>{{ $user->created_at->format('d M Y') }}</td>@if($role === 'customer')<td>{{ $user->bookings_count }}</td><td>{{ $user->bidding_posts_count }}</td>@else<td>{{ $user->providerProfile?->headline ?? 'No professional profile' }}<small>{{ $user->providerProfile?->service_area }}</small></td><td>{{ $user->submitted_bids_count }}</td><td>{{ $user->selections_count }} / {{ $user->completed_count }}</td>@endif<td><a href="{{ route('admin.'.($role === 'customer' ? 'customers' : 'providers').'.show', $user->id) }}">View<span class="admin-sr-only"> {{ $user->name }}</span> &rarr;</a></td></tr>@empty<tr><td colspan="9" class="admin-empty">No {{ $role }} accounts match these filters.</td></tr>@endforelse
</tbody></table></div>@include('features.admin-dashboard.pagination', ['paginator' => $users])</section>
<p class="admin-note">Account access controls are not implemented. Account management is read-only.</p>
@endsection
