@extends('layouts.admin')
@section('title', 'Task #'.$post->id)
@section('content')
<a class="admin-back" href="{{ route('admin.tasks.index') }}">&larr; All task posts</a>
<section class="admin-panel admin-detail"><h2>{{ $post->title }}</h2><p class="admin-prose">{{ $post->description }}</p><dl class="admin-facts"><div><dt>Customer</dt><dd>{{ $post->customer?->name }}</dd></div><div><dt>Category</dt><dd>{{ $post->category }}</dd></div><div><dt>Location</dt><dd>{{ $post->location }}</dd></div><div><dt>Budget range</dt><dd>BDT {{ number_format($post->budget_min, 2) }}–{{ number_format($post->budget_max, 2) }}</dd></div><div><dt>Preferred date</dt><dd>{{ $post->preferred_date->format('d M Y') }}</dd></div><div><dt>Bidding deadline</dt><dd>{{ $post->bidding_deadline->format('d M Y, H:i') }}</dd></div><div><dt>Status</dt><dd>{{ ucfirst($post->status) }}</dd></div><div><dt>Created</dt><dd>{{ $post->created_at->format('d M Y, H:i') }}</dd></div><div><dt>Assignment</dt><dd>@if($post->selection)<a href="{{ route('admin.assignments.show', $post->selection->id) }}">{{ $post->selection->provider?->name }} · {{ $post->selection->state_label }}</a>@else Unassigned @endif</dd></div></dl></section>
<section class="admin-panel"><div class="admin-panel-heading"><h2>Provider offers</h2></div>@include('features.admin-tasks.bid-table')</section>

<section class="admin-panel admin-detail"><h2>Task visibility</h2><span class="management-badge {{ $post->moderation_status }}">{{ ucfirst($post->moderation_status) }}</span>
@include('features.admin-management.action', ['action' => route('admin.tasks.'.($post->moderation_status === 'visible' ? 'hide' : 'restore'), $post->id), 'state' => $post->moderation_status, 'label' => $post->moderation_status === 'visible' ? 'Hide task' : 'Restore task', 'explanation' => 'Hiding removes discovery and blocks new bids. Existing owner and assigned-provider work records remain accessible. Restoring does not reopen tasks or reset deadlines.'])
</section>
@include('features.admin-management.history', ['historyTitle' => 'Task moderation history'])
@endsection
