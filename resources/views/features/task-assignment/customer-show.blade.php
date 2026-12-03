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
@endsection
