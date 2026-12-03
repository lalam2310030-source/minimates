@extends('layouts.admin')
@section('title', 'Provider verification')
@section('intro', 'Review professional information and record accountable decisions.')
@section('content')
@include('features.admin-dashboard.filters', ['placeholder' => 'Provider name or email'])
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Verification requests" tabindex="0">
    <table class="admin-table"><thead><tr><th>Request</th><th>Provider</th><th>Status</th><th>Submitted</th><th>Reviewer</th></tr></thead><tbody>
        @forelse($requests as $item)<tr><td><a href="{{ route('admin.verification.show', $item->id) }}">Review #{{ $item->id }}</a></td><td>{{ $item->provider?->name }}<small>{{ $item->provider?->email }}</small></td><td><span class="management-badge {{ $item->status }}">{{ ucfirst($item->status) }}</span></td><td>{{ $item->submitted_at->format('d M Y, H:i') }}</td><td>{{ $item->reviewer?->name ?? 'Not reviewed' }}</td></tr>
        @empty <tr><td colspan="5" class="admin-empty">No verification requests match these filters.</td></tr> @endforelse
    </tbody></table>
</div>@include('features.admin-dashboard.pagination', ['paginator' => $requests])</section>
@endsection
