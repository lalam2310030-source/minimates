@extends('layouts.customer')
@section('title', 'Confirm Provider Selection')
@section('body-class', 'proposal-workspace')
@section('content')
<div class="customer-content provider-content selection-content">
    <a href="{{ route('customer.bids.index', $task->id) }}">Back to compare bids</a>
    <article class="provider-panel"><h1>Confirm Provider Selection</h1>
    @include('components.form-errors')
    <p>You are selecting this provider for your task. Once confirmed, the task will be closed to new bids.</p>
    <dl class="proposal-facts"><div><dt>Task</dt><dd>{{ $task->title }}</dd></div><div><dt>Selected provider</dt><dd>{{ $bid->provider->name }}</dd></div><div><dt>Offered amount</dt><dd>BDT {{ number_format($bid->amount, 2) }}</dd></div></dl>
    @include('features.bid-acceptance.provider', ['provider' => $bid->provider])
    <p class="provider-description">{{ $bid->message }}</p>
    <form method="post" action="{{ route('customer.bids.accept', [$task->id, $bid->id]) }}" data-selection-form>@csrf<input type="hidden" name="confirmed" value="1"><div class="proposal-actions"><a class="button button-outline" href="{{ route('customer.bids.index', $task->id) }}">Cancel</a><button type="submit" class="button button-primary">Confirm Selection</button></div></form></article>
</div>
@endsection
