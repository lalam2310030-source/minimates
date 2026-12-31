@extends('layouts.provider')
@section('title','Commission checkout and receipt')
@section('content')
<div class="finance-workspace commission-page"><a href="{{ route('provider.commissions.index') }}">&larr; Commission history</a><h1>Commission checkout &amp; receipt</h1>@include('features.payments.notice')
@include('features.provider-commission.breakdown')
@if($obligation->outstandingCents()>0)
@if(\App\Features\ProviderCommission\CommissionPaymentService::payable($obligation) && $obligation->status!=='payment_pending')
<section class="provider-panel"><h2>Pay Commission</h2><p>Initiation does not pay the obligation. A separate explicit server simulation result is required.</p><form method="post" action="{{ route('provider.commissions.initiate',$obligation->id) }}" class="management-form">@csrf<input type="hidden" name="idempotency_key" value="{{ $key }}"><fieldset class="commission-methods"><legend>Provider commission payment method</legend><label><input type="radio" name="method" value="digital" checked required> Digital Payment &middot; simulator</label><label><input type="radio" name="method" value="card" required> Card &middot; simulator</label></fieldset><label><input type="checkbox" name="confirmed" value="1" required> Initiate this simulated commission amount. No real transfer or financial credentials.</label><button class="admin-button" type="submit">Initiate Commission Payment</button></form></section>
@else<p class="finance-hold">{{ $obligation->status==='payment_pending'?'Payment Pending: open the initiated attempt below to record its separate simulation result.':($obligation->hold_reason ?? 'A separate provider charge is not currently eligible.') }}</p>@endif
@endif
<section class="provider-panel"><h2>Commission payment attempts</h2>@forelse($attempts as $attempt)<article class="finance-event"><a href="{{ route('provider.commissions.attempt',[$obligation->id,$attempt->id]) }}">{{ $attempt->reference }}</a><p>{{ ucfirst($attempt->method) }} &middot; {{ \App\Features\Payments\Money::format($attempt->amount) }} &middot; {{ $attempt->status }} &middot; Simulation Only</p><p>{{ $attempt->result_note }}</p>@if($attempt->status==='failed')<p>Payment Failed / Retry: the amount remains due. Start a new Digital Payment or Card attempt above after any holds clear.</p>@endif</article>@empty<p>No separate provider attempts. Electronic withholding and preserved administrative simulations are listed by their stored settlement reference.</p>@endforelse @include('features.admin-dashboard.pagination',['paginator'=>$attempts,'label'=>'Commission attempt pages'])</section>
@include('features.provider-commission.history')
</div>
@endsection
