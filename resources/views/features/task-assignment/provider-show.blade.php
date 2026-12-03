@extends('layouts.provider')
@section('title', 'Assignment details')
@section('content')
<div class="assignment-page">
    <a class="provider-back" href="{{ route('provider.assignments.index') }}">&larr; My Assignments</a>
    <a class="button button-primary" href="{{ route('provider.task-progress.show', $assignment->id) }}">View Task Progress</a>
    <section class="provider-welcome"><div><span class="eyebrow">ASSIGNMENT #{{ $assignment->id }}</span><h1>Assignment details</h1><p>{{ $assignment->state_label }}</p></div></section>
    <div class="assignment-columns"><div>@include('features.task-assignment.task')<article class="provider-panel"><h2>Your customer</h2><p>{{ $assignment->post->customer->name }}</p></article>@include('features.task-assignment.timeline')</div>
        <aside class="provider-panel assignment-summary"><span class="eyebrow">AGREED OFFER</span><p class="assignment-price">BDT {{ number_format($assignment->acceptedBid->amount, 2) }}</p><span class="assignment-status">{{ $assignment->state_label }}</span><h2>Your accepted proposal #{{ $assignment->accepted_bid_id }}</h2><p class="provider-description">{{ $assignment->acceptedBid->message }}</p>
            @include('features.task-assignment.acknowledge')
            @if($assignment->acknowledged_at)<p role="status">Acknowledged on {{ $assignment->acknowledged_at->format('d M Y, g:i a') }} (Bangladesh).</p>@endif
        </aside>
    </div>
</div>
<p><a href="{{ route('reports.create', ['target_type' => 'user', 'target_id' => $assignment->post->customer_id]) }}">Report customer</a></p>
@endsection
