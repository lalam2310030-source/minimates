@extends('layouts.customer')
@section('title', 'Compare Provider Bids')
@section('body-class', 'proposal-workspace')
@section('content')
<div class="customer-content provider-content selection-content">
    <nav aria-label="Breadcrumb"><a href="{{ route('bidding-posts.index') }}">My Tasks</a> / <a href="{{ route('bidding-posts.show', $task->id) }}">View Task</a> / Compare bids</nav>
    <section class="provider-welcome"><div><span class="eyebrow">YOUR TASK #{{ $task->id }}</span><h1>Compare Provider Bids</h1><p>{{ $task->title }}</p></div><span class="proposal-status">{{ $task->selection ? 'Selected' : ucfirst($task->status) }}</span></section>
    @include('components.form-errors')
    @if($task->selection)<div class="notice" role="status">Selected provider: {{ $task->selection->provider->name }}. <a href="{{ route('customer.bids.selection', $task->id) }}">View accepted selection</a></div>@endif
    <article class="provider-panel"><h2>Task overview</h2><dl class="proposal-facts">
        <div><dt>Category</dt><dd>{{ config('tasks.categories.'.$task->category, $task->category) }}</dd></div>
        <div><dt>Location</dt><dd>{{ $task->location }}</dd></div>
        <div><dt>Customer budget</dt><dd>BDT {{ number_format($task->budget_min, 2) }} – {{ number_format($task->budget_max, 2) }}</dd></div>
        <div><dt>Preferred service date</dt><dd>{{ $task->preferred_date->format('d M Y') }}</dd></div>
        <div><dt>Bidding deadline</dt><dd>{{ $task->bidding_deadline->format('d M Y, g:i a') }} (Bangladesh)</dd></div>
        <div><dt>Eligible received bids</dt><dd>{{ $eligibleCount }}</dd></div>
    </dl><p>Selection is available on open tasks through the service date, including after the bidding deadline.</p></article>
    <form method="get" class="provider-bid-filter"><label for="bid-sort">Sort proposals</label><select id="bid-sort" name="sort">@foreach(['newest' => 'Newest proposal', 'lowest' => 'Lowest price', 'highest' => 'Highest price'] as $value => $label)<option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>@endforeach</select><button type="submit" class="button button-outline">Apply sort</button></form>
    <section class="selection-grid" aria-label="Provider proposals">
    @forelse($bids as $bid)
        <article class="provider-panel selection-card" id="proposal-{{ $bid->id }}">
            <div class="selection-provider">@if($bid->provider?->photo_url)<img src="{{ $bid->provider->photo_url }}" alt="" width="48" height="48">@endif<div><h2>{{ $bid->provider?->name ?? 'Provider unavailable' }}</h2><span class="proposal-status">{{ $bid->selection_label }}</span></div></div>
            <a href="{{ route('reports.create', ['target_type' => 'user', 'target_id' => $bid->provider_id]) }}">Report provider</a>
            <strong class="proposal-price">BDT {{ number_format($bid->amount, 2) }}</strong>
            @if($bid->provider?->providerProfile)<p>{{ $bid->provider->providerProfile->headline }}</p><p>{{ $bid->provider->providerProfile->years_experience }} years of experience · {{ $bid->provider->providerProfile->service_area }}</p>@endif
            <p class="provider-description">{{ $bid->message }}</p><p>Submitted {{ $bid->created_at->format('d M Y, g:i a') }} (Bangladesh)</p>
            @if($task->canSelectBid() && $bid->status === 'submitted' && $bid->provider?->account_type === 'provider' && $bid->provider->isActive())
                <a class="button button-primary" href="{{ route('customer.bids.confirm', [$task->id, $bid->id]) }}" data-selection-open data-provider="{{ $bid->provider->name }}" data-price="BDT {{ number_format($bid->amount, 2) }}" data-action="{{ route('customer.bids.accept', [$task->id, $bid->id]) }}">Accept Bid</a>
            @endif
        </article>
    @empty<div class="provider-empty"><h2>No proposals yet</h2><p>Received provider proposals will appear here.</p></div>@endforelse
    </section>
    @include('features.provider.pagination', ['paginator' => $bids])
    <dialog class="selection-dialog" data-selection-dialog aria-labelledby="selection-dialog-title" aria-describedby="selection-dialog-description">
        <h2 id="selection-dialog-title">Confirm Provider Selection</h2><p id="selection-dialog-description">You are selecting this provider for your task. Once confirmed, the task will be closed to new bids.</p>
        <dl><dt>Task</dt><dd>{{ $task->title }}</dd><dt>Provider</dt><dd data-selection-provider></dd><dt>Offered amount</dt><dd data-selection-price></dd></dl>
        <form method="post" data-selection-form>@csrf<input type="hidden" name="confirmed" value="1"><div class="proposal-actions"><button type="button" class="button button-outline" data-selection-cancel autofocus>Cancel</button><button type="submit" class="button button-primary">Confirm Selection</button></div></form>
    </dialog>
</div>
@endsection
