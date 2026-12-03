@extends('layouts.admin')
@section('title', 'Admin audit log')
@section('intro', 'Accountable decisions with administrators, reasons and state transitions.')
@section('content')
<form class="admin-filters" method="get" action="{{ route('admin.audit.index') }}">
<label>Admin ID<input type="number" name="admin_id" min="1" value="{{ request('admin_id') }}"></label>
<label>Action<input name="action" maxlength="80" value="{{ request('action') }}"></label>
<label>Target type<select name="target_type"><option value="">All targets</option>@foreach(['user', 'bidding_post', 'verification_request', 'report', 'dispute', 'refund_request', 'provider_payout', 'payment', 'commission_policy', 'payment_offer'] as $type)<option value="{{ $type }}" @selected(request('target_type') === $type)>{{ $type }}</option>@endforeach</select></label>
<label>Target ID<input type="number" min="1" name="target_id" value="{{ request('target_id') }}"></label>
<label>From<input type="date" name="from" value="{{ request('from') }}"></label><label>Through<input type="date" name="to" value="{{ request('to') }}"></label>
<button class="admin-button" type="submit">Apply filters</button><a href="{{ route('admin.audit.index') }}">Reset</a>
</form>
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Audit records" tabindex="0"><table class="admin-table"><caption>Administrative state changes</caption><thead><tr><th>Administrator</th><th>Action</th><th>Target</th><th>State / reason</th><th>Recorded</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ $log->admin?->name }}</td><td>{{ $log->action }}</td><td>{{ $log->target_type }} #{{ $log->target_id }}</td><td>{{ $log->metadata['previous_state'] ?? 'Unavailable' }} &rarr; {{ $log->metadata['new_state'] ?? 'Unavailable' }}<small>{{ $log->metadata['reason'] ?? 'No reason recorded' }}</small></td><td>{{ $log->created_at->format('d M Y, H:i') }}</td></tr>@empty<tr><td colspan="5" class="admin-empty">No administrative changes recorded.</td></tr>@endforelse</tbody></table></div>@include('features.admin-dashboard.pagination', ['paginator' => $logs])</section>
@endsection
