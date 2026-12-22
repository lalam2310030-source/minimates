@extends('layouts.admin')
@section('title', 'Reports')
@section('intro', 'Review concerns fairly. Reports do not trigger automatic punishment.')
@section('content')
@include('features.admin-dashboard.filters', ['placeholder' => 'Reporter name, email or reason', 'targetTypes' => true])
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Reports" tabindex="0"><table class="admin-table">
    <thead><tr><th>Report</th><th>Reporter</th><th>Target</th><th>Reason</th><th>Status</th><th>Created</th></tr></thead><tbody>
    @forelse($reports as $report)<tr><td><a href="{{ route('admin.reports.show', $report->id) }}">Review #{{ $report->id }}</a></td><td>{{ $report->reporter?->name }}</td><td>{{ $report->targetUser?->name ?? $report->targetPost?->title }}</td><td>{{ \App\Models\Report::REASONS[$report->reason] ?? $report->reason }}</td><td><span class="management-badge {{ $report->status }}">{{ ucfirst(str_replace('_', ' ', $report->status)) }}</span></td><td>{{ $report->created_at->format('d M Y, H:i') }}</td></tr>@empty<tr><td colspan="6" class="admin-empty">No reports match these filters.</td></tr>@endforelse
    </tbody></table></div>@include('features.admin-dashboard.pagination', ['paginator' => $reports])
</section>
<p>Reports cover account and task concerns. Service cases are available under <a href="{{ route('admin.disputes.index') }}">Disputes</a>.</p>
@endsection
