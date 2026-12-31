@extends('layouts.admin')
@section('title', 'Report #'.$report->id)
@section('content')
<a class="admin-back" href="{{ route('admin.reports.index') }}">&larr; All reports</a>
<section class="admin-panel admin-detail"><h2>{{ $report->targetUser?->name ?? $report->targetPost?->title }}</h2>
    <span class="management-badge {{ $report->status }}">{{ str_replace('_', ' ', $report->status) }}</span>
    <p>Reported by {{ $report->reporter?->name }} · {{ $report->created_at->format('d M Y, H:i') }}</p>
    <h3>{{ \App\Models\Report::REASONS[$report->reason] ?? $report->reason }}</h3><p class="admin-prose">{{ $report->description }}</p>
    @if($report->targetPost)<p><a href="{{ route('admin.tasks.show', $report->target_post_id) }}">Inspect reported task</a></p>@elseif($report->targetUser)<p><a href="{{ route('admin.'.($report->targetUser->isProvider() ? 'providers' : 'customers').'.show', $report->target_user_id) }}">Inspect reported account</a></p>@endif
    @if($report->reviewer)<p>Latest reviewer: {{ $report->reviewer->name }} · {{ $report->reviewed_at?->format('d M Y, H:i') }}</p><p class="admin-prose">{{ $report->resolution_note }}</p>@endif
    @foreach(($report->status === 'submitted' ? ['review' => 'Mark under review', 'dismiss' => 'Dismiss report'] : ($report->status === 'under_review' ? ['resolve' => 'Resolve report', 'dismiss' => 'Dismiss report'] : [])) as $key => $label)
        @include('features.admin-management.action', ['action' => route('admin.reports.'.$key, $report->id), 'state' => $report->status, 'label' => $label, 'explanation' => 'Record an explanation for the reporter. Account suspension and task moderation require separate explicit actions.'])
    @endforeach
</section>
@include('features.admin-management.history', ['logs' => $history, 'historyTitle' => 'Report review history'])
@endsection
