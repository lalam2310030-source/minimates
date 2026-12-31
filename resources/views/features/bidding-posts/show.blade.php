@extends('layouts.customer')
@section('title', 'Received proposals')
@section('body-class', 'proposal-workspace')
@section('content')
<div class="customer-content provider-content">
    <a class="provider-back" href="{{ route('bidding-posts.index') }}">&larr; Back to my bidding posts</a>
    <section class="provider-welcome"><div><span class="eyebrow">YOUR TASK #{{ $task->id }}</span><h1>{{ $task->title }}</h1><p>{{ $task->selection?->status === 'completed' && $task->selection?->completed_at ? 'This task is complete.' : 'Review the proposals for your request.' }}</p></div><span class="proposal-status">{{ $task->selection ? $task->selection->state_label : ucfirst($task->status) }}</span></section>
    <article class="provider-panel"><h2>Task overview</h2><p class="provider-description">{{ $task->description }}</p>
        <div class="proposal-actions"><a class="button button-primary" href="{{ route('customer.bids.index', $task->id) }}">Compare Provider Bids</a>@if($task->selection)<a class="button button-outline" href="{{ route('customer.bids.selection', $task->id) }}">{{ $task->selection->status === 'completed' && $task->selection->completed_at ? 'View completed task' : 'View accepted selection' }}: {{ $task->selection->provider->name }}</a>@endif</div>
        <dl class="proposal-facts"><div><dt>Category</dt><dd>{{ $categories[$task->category] ?? $task->category }}</dd></div><div><dt>Location</dt><dd>{{ $task->location }}</dd></div><div><dt>Your budget</dt><dd>BDT {{ number_format($task->budget_min, 2) }} &ndash; {{ number_format($task->budget_max, 2) }}</dd></div><div><dt>Preferred service date</dt><dd>{{ $task->preferred_date->format('d M Y') }}</dd></div>@if($task->service_start_time && $task->service_end_time)<div><dt>Service time (Bangladesh)</dt><dd>{{ substr($task->service_start_time, 0, 5) }}–{{ substr($task->service_end_time, 0, 5) }}</dd></div>@endif<div><dt>Bidding deadline</dt><dd>{{ $task->bidding_deadline->format('d M Y, g:i a') }} (Bangladesh)</dd></div></dl>
    </article>
    @if($task->selection)
    <article class="provider-panel"><h2>Provider assignment</h2><p>{{ $task->selection->provider->name }} &middot; BDT {{ number_format($task->selection->acceptedBid->amount, 2) }}</p><p>{{ $task->selection->state_label }}</p>
        @if($task->selection->acknowledged_at)<p>Your selected provider has acknowledged the assignment.</p><p>{{ $task->selection->acknowledged_at->format('d M Y, g:i a') }} (Bangladesh)</p>@endif
        <a class="button button-primary" href="{{ route('customer.assignments.show', $task->selection->id) }}">View Assignment Details</a>
    </article>
    @else<div class="provider-panel"><p>No provider assignment yet. Select an eligible proposal to assign this task.</p></div>@endif
    <section aria-labelledby="received-proposals-title"><div class="provider-section-heading"><h2 id="received-proposals-title">Received proposals</h2><span>{{ $task->submitted_bids_count }} submitted &middot; {{ $bids->total() }} total</span></div>
        @forelse($bids as $bid)<article class="provider-panel provider-bid">
            <div class="provider-section-heading"><h3>{{ $bid->provider?->name ?? 'Provider' }}</h3><span class="proposal-status proposal-status-{{ $bid->status }}">{{ $bid->selection_label }}</span></div>
            <strong class="proposal-price">BDT {{ number_format($bid->amount, 2) }}</strong>
            @if($bid->amount < $task->budget_min || $bid->amount > $task->budget_max)<p class="proposal-budget-feedback is-outside">Outside your budget range</p>@endif
            <p class="provider-description">{{ $bid->message }}</p><p class="proposal-help">Submitted {{ $bid->created_at->format('d M Y, g:i a') }} (Bangladesh)</p>
        </article>@empty<div class="provider-empty"><h3>No proposals yet.</h3><p>Provider proposals will appear here once submitted.</p></div>@endforelse
        @include('features.provider.pagination', ['paginator' => $bids])
    </section>
</div>
@if($task->selection) @include('features.payments.pay-now',['assignment'=>$task->selection]) @endif
@endsection
