@extends($workspaceLayout)
@section('title', 'My reports')
@section('content')
<div class="management-member-content"><h1>My reports</h1>
    @if(session('status'))<p class="management-success" role="status">{{ session('status') }}</p>@endif
    <p>Use the Report links on task, proposal or assignment details to report an eligible concern. Reports are visible only to their author and administrators.</p>
    @forelse($reports as $report)<article class="admin-panel"><h2>Report #{{ $report->id }} · {{ $report->targetUser?->name ?? $report->targetPost?->title }}</h2>
        <span class="management-badge {{ $report->status }}">{{ ucfirst(str_replace('_', ' ', $report->status)) }}</span>
        <p>{{ \App\Models\Report::REASONS[$report->reason] ?? $report->reason }} · {{ $report->created_at->format('d M Y, H:i') }}</p>
        <p class="admin-prose">{{ $report->description }}</p>
        @if($report->resolution_note)<p>Latest review: {{ $report->resolution_note }} · {{ $report->reviewed_at?->format('d M Y, H:i') }}</p>@endif
    </article>@empty<p>No reports submitted.</p>@endforelse
    @include('features.admin-dashboard.pagination', ['paginator' => $reports])
</div>
<p>Reports cover account and task concerns. Service cases are available under <a href="{{ route('disputes.index') }}">Disputes</a>.</p>
@endsection
