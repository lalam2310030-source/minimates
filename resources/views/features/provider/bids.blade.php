@extends('layouts.provider', ['feature' => 'provider-bidding'])
@section('title', 'My bids')
@section('content')
<section class="provider-welcome"><div><span class="eyebrow">YOUR RECORDED ACTIVITY</span><h1>My bids.</h1><p>Review your submitted and withdrawn bids.</p></div></section>
<form method="get" action="{{ route('provider.bids.index') }}" class="provider-bid-filter"><label>Bid status<select name="status"><option value="">All statuses</option>@foreach(['submitted', 'withdrawn'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label><button class="button button-primary" type="submit">Filter bids</button></form>
<p>{{ $bids->total() }} {{ Str::plural('bid', $bids->total()) }}</p>
@forelse($bids as $bid)
<article class="provider-panel provider-bid">
    <div class="provider-section-heading"><h2><a href="{{ route('provider.bids.show', $bid->id) }}">{{ $bid->post?->title ?? 'Task unavailable' }}</a></h2><span class="proposal-status proposal-status-{{ $bid->status }}">{{ $bid->selection_label }}</span></div>
    <dl class="proposal-bid-prices"><div><dt>Your bid</dt><dd>BDT {{ number_format($bid->amount, 2) }}</dd></div>@if($bid->post)<div><dt>Customer budget</dt><dd>BDT {{ number_format($bid->post->budget_min, 2) }} &ndash; {{ number_format($bid->post->budget_max, 2) }}</dd></div>@endif</dl>
    <p class="provider-description">{{ $bid->message }}</p>
    <p class="proposal-help">Submitted {{ $bid->created_at->format('d M Y, g:i a') }} &middot; Updated {{ ($bid->updated_at ?? $bid->created_at)->format('d M Y, g:i a') }} (Bangladesh)</p>
    <div class="proposal-actions"><a class="button button-outline" href="{{ route('provider.bids.show', $bid->id) }}">View Details</a><a class="proposal-text-link" href="{{ route('provider.tasks.show', $bid->post_id) }}">View Task &rarr;</a>@include('features.provider-bidding.withdraw')</div>
</article>
@empty <div class="provider-empty"><h3>No bids to show.</h3><p>Find a task that fits your skills and submit your first proposal.</p><a href="{{ route('provider.tasks.index') }}">Discover available tasks →</a></div>@endforelse
@include('features.provider.pagination', ['paginator' => $bids])
@endsection
