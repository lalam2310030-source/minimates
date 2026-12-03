@extends('layouts.admin')
@section('title','Provider commission details')
@section('content')
<div class="finance-workspace">@include('features.payments.notice')<p>Provider: {{ $obligation->provider->name }} &middot; Customer: {{ $obligation->customer->name }}</p>@include('features.provider-commission.breakdown')
<section class="admin-panel admin-detail"><h2>Commission payment history</h2>@forelse($attempts as $attempt)<article class="finance-event"><strong>{{ $attempt->reference }}</strong><p>{{ $attempt->method }} &middot; {{ $attempt->status }} &middot; {{ \App\Features\Payments\Money::format($attempt->amount) }} &middot; {{ $attempt->processing_mode }}</p><p>{{ $attempt->verified_at?->format('d M Y, H:i') ?? 'No finalized result' }} &middot; {{ $attempt->result_note }}</p></article>@empty<p>No separate provider attempts; inspect the stored settlement mechanism/reference.</p>@endforelse @include('features.admin-dashboard.pagination',['paginator'=>$attempts,'label'=>'Admin commission attempts'])</section>@include('features.provider-commission.history')</div>
@endsection
