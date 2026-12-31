@extends('layouts.provider')
@section('title', 'Task details')
@section('content')
<a class="provider-back" href="{{ route('provider.tasks.index') }}">← Back to available tasks</a>
<section class="provider-welcome"><div><span class="eyebrow">TASK #{{ $task->id }} · {{ $categories[$task->category] ?? $task->category }}</span><h1>{{ $task->title }}</h1><p>Posted by {{ $task->customer?->name ?? 'Customer' }} · {{ $task->created_at->format('d M Y') }}</p></div><span class="provider-tag">{{ $available ? 'Open for discovery' : 'No longer available' }}</span></section>
<div class="provider-detail-grid">
    <article class="provider-panel"><h2>About this task</h2><p class="provider-description">{{ $task->description }}</p><dl class="provider-task-meta"><div><dt>Service location</dt><dd>{{ $task->public_service_area ?? $task->location }}</dd></div><div><dt>Preferred service date</dt><dd>{{ $task->preferred_date->format('d M Y') }}</dd></div>@if($task->service_start_time && $task->service_end_time)<div><dt>Service time (Bangladesh)</dt><dd>{{ substr($task->service_start_time, 0, 5) }}–{{ substr($task->service_end_time, 0, 5) }}</dd></div>@endif<div><dt>Post status</dt><dd>{{ ucfirst($task->status) }}</dd></div></dl></article>
    <aside class="provider-panel provider-budget"><span class="eyebrow">CUSTOMER BUDGET</span><h2>BDT {{ number_format($task->budget_min, 2) }}–{{ number_format($task->budget_max, 2) }}</h2><p>Bidding deadline<br><strong>{{ $task->bidding_deadline->format('d M Y, g:i a') }}</strong><br>Bangladesh time (UTC+6)</p>
        @if($available && !$bid)<a class="button button-primary" href="{{ route('provider.bids.create', $task->id) }}">Submit Proposal</a><p>You can propose a price outside this budget. One proposal per task.</p>@endif
        @if($bid)<a class="button button-outline" href="{{ route('provider.bids.show', $bid->id) }}">View Your Proposal</a>@endif
        @if($bid)<div class="provider-own-bid"><h3>Your recorded bid</h3><strong>BDT {{ number_format($bid->amount, 2) }}</strong><p>{{ $bid->selection_label }} · {{ $bid->created_at->format('d M Y') }}</p><p class="provider-description">{{ $bid->message }}</p><a href="{{ route('provider.bids.index') }}">View bid history →</a></div>@endif
    </aside>
</div>
<p><a href="{{ route('reports.create', ['target_type' => 'task', 'target_id' => $task->id]) }}">Report this task</a> &middot; <a href="{{ route('reports.create', ['target_type' => 'user', 'target_id' => $task->customer_id]) }}">Report customer</a></p>
@endsection
