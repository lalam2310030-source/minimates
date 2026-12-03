@extends('layouts.admin')
@section('title', 'Admin audit log')
@section('intro', 'A protected foundation for administrative accountability.')
@section('content')
<p class="admin-note">F8 management is read-only. No account or business state changes are performed, so no mutation events are generated. Routine page views are not logged.</p>
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Audit records" tabindex="0"><table class="admin-table"><caption>Administrative state changes</caption><thead><tr><th>Administrator</th><th>Action</th><th>Target</th><th>Recorded</th></tr></thead><tbody>@forelse($logs as $log)<tr><td>{{ $log->admin?->name }}</td><td>{{ $log->action }}</td><td>{{ $log->target_type }} #{{ $log->target_id }}</td><td>{{ $log->created_at->format('d M Y, H:i') }}</td></tr>@empty<tr><td colspan="4" class="admin-empty">No administrative changes recorded.</td></tr>@endforelse</tbody></table></div>@include('features.admin-dashboard.pagination', ['paginator' => $logs])</section>
@endsection
