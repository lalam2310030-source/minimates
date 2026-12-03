@extends('layouts.customer')
@section('title', 'Assignment details')
@section('body-class', 'proposal-workspace')
@section('content')
<div class="customer-content provider-content assignment-page">
    <a class="provider-back" href="{{ route('bidding-posts.show', $assignment->post_id) }}">&larr; Back to your task</a>
    <a class="button button-primary" href="{{ route('customer.task-progress.show', $assignment->id) }}">View Task Progress</a>
    <section class="provider-welcome"><div><span class="eyebrow">ASSIGNMENT #{{ $assignment->id }}</span><h1>Your provider assignment</h1><p>{{ $assignment->state_label }}</p></div></section>
    @if($assignment->acknowledged_at)<div class="notice" role="status">Your selected provider has acknowledged the assignment.</div>@endif
    <div class="assignment-columns"><div>@include('features.task-assignment.task')@include('features.task-assignment.timeline')</div>
        <aside class="provider-panel assignment-summary"><span class="eyebrow">SELECTED PROVIDER</span><h2>{{ $assignment->provider->name }}</h2><p class="assignment-price">BDT {{ number_format($assignment->acceptedBid->amount, 2) }}</p><span class="assignment-status">{{ $assignment->state_label }}</span><h3>Accepted proposal</h3><p class="provider-description">{{ $assignment->acceptedBid->message }}</p></aside>
    </div>
</div>
<p><a href="{{ route('reports.create', ['target_type' => 'user', 'target_id' => $assignment->provider_id]) }}">Report provider</a></p>
@if(($assignment->completed_at ?? $assignment->selected_at)->gte(now()->subDays(180)))
<p><a class="button button-outline" href="{{ route('disputes.create', ['service_type' => 'assignment', 'service_id' => $assignment->id]) }}">Open a service dispute</a></p>
@else<p>New service cases must be opened within 180 days of assignment selection or recorded completion.</p>@endif
@if($assignment->status === 'completed' && $assignment->completed_at)
<section class="provider-panel"><h2>Simulation Only payment</h2><p>Payable amount is the accepted bid. No card, PIN or banking information is required.</p>
<form method="post" action="{{ route('payments.initiate') }}">@csrf<input type="hidden" name="assignment_id" value="{{ $assignment->id }}"><label><input type="checkbox" name="confirmed" value="1" required> I understand no real funds will move.</label><button class="button button-primary" type="submit">Open simulated checkout</button></form></section>
@endif
@endsection
