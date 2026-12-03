@extends('layouts.provider')
@section('title','Provider earnings')
@section('content')
<div class="finance-workspace"><h1>Provider earnings</h1>
@if(request('cash')==='awaiting')<p>Cash Payments Awaiting Confirmation - review each record independently.</p><a href="{{ route('provider.earnings.index') }}">Show all earnings</a>@endif@include('features.payments.notice')<p>Completed jobs are agreements, not collected earnings. Electronic simulations create net payout obligations; direct cash creates a separate commission receivable.</p>
@forelse($assignments as $assignment)<article class="provider-panel"><h2>{{ $assignment->post->title }}</h2><p>Accepted price {{ \App\Features\Payments\Money::format($assignment->acceptedBid->amount) }} &middot; Agreed commission {{ \App\Features\Payments\Money::decimal($assignment->commission_bps ?? 0) }}%</p>@if($assignment->payment)<p>{{ $assignment->payment->payment_method ?? 'Legacy method unknown' }} &middot; {{ str_replace('_',' ',$assignment->payment->status) }} &middot; Payout: {{ $assignment->payment->payout?->status ?? 'No platform-held payout' }}</p><a class="admin-button" href="{{ route('provider.earnings.show',$assignment->payment->id) }}">Earnings / Cash confirmation</a>@else<p>Customer has not created a payment request. No collected commission or payout is recorded.</p>@endif</article>@empty<p>No customer-confirmed completed assignments.</p>@endforelse
@include('features.admin-dashboard.pagination',['paginator'=>$assignments,'label'=>'Completed jobs pages'])</div>
@endsection
