@extends('layouts.customer')
@section('title', 'Accepted selection')
@section('body-class', 'proposal-workspace')
@section('content')
<div class="customer-content provider-content selection-content">
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    <section class="provider-welcome"><div><span class="eyebrow">PROVIDER SELECTED</span><h1>{{ $task->title }}</h1><p>Bidding is closed for this task.</p></div><span class="proposal-status">{{ $task->selection->state_label }}</span></section>
    <article class="provider-panel"><h2>Accepted bid</h2><dl class="proposal-facts"><div><dt>Selected provider</dt><dd>{{ $task->selection->provider->name }}</dd></div><div><dt>Accepted amount</dt><dd>BDT {{ number_format($task->selection->acceptedBid->amount, 2) }}</dd></div><div><dt>Selection timestamp</dt><dd>{{ $task->selection->selected_at->format('d M Y, g:i a') }} (Bangladesh)</dd></div></dl><h3>Original proposal</h3><p class="provider-description">{{ $task->selection->acceptedBid->message }}</p><p>{{ $task->selection->state_label }}</p>@if($task->selection->acknowledged_at)<p>Your selected provider has acknowledged the assignment.</p><p>{{ $task->selection->acknowledged_at->format('d M Y, g:i a') }} (Bangladesh)</p>@endif<p><a class="button button-primary" href="{{ route('customer.assignments.show', $task->selection->id) }}">View Assignment Details</a></p>@if($task->selection->status === 'completed' && $task->selection->completed_at)@if($task->selection->review)<p>You have already reviewed this task.</p>@else<a class="button button-primary" href="{{ route('reviews.create', $task->selection->id) }}">Rate this provider</a>@endif @endif</article>
    <div class="proposal-actions"><a class="button button-outline" href="{{ route('bidding-posts.index') }}">Back to My Bidding Posts</a><a class="button button-outline" href="{{ route('bidding-posts.show', $task->id) }}">View Task</a><a class="button button-primary" href="#selected-provider">View Selected Provider</a><a class="button button-outline" href="{{ route('messages.show', $task->selection->id) }}">Message provider</a></div>
    @include('features.bid-acceptance.provider', ['provider' => $task->selection->provider])
</div>
@if($task->selection) @include('features.payments.pay-now',['assignment'=>$task->selection]) @endif
@endsection
