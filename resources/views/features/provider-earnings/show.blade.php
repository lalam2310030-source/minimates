@extends('layouts.provider')
@section('title','Earnings detail')
@section('content')
<div class="finance-workspace"><a href="{{ route('provider.earnings.index') }}">&larr; Provider earnings</a><h1>{{ $payment->assignment->post->title }}</h1>@include('features.payments.notice')<p>{{ $payment->reference }} &middot; {{ str_replace('_',' ',$payment->status) }}</p><p>Customer: {{ $payment->customer->name }} &middot; Agreed amount: {{ \App\Features\Payments\Money::format($payment->amount) }}</p><a href="{{ route('provider.assignments.show',$payment->task_assignment_id) }}">View related assignment</a>@include('features.payments.breakdown') @include('features.provider-commission.assignment-status',['assignment'=>$payment->assignment])
@if($payment->status==='pending_cash_confirmation')<section class="provider-panel"><h2>Awaiting Cash Confirmation</h2>@include('features.payments.cash-position',['refundId'=>null])</section>@endif
@if($payment->payout)<p><a href="{{ route('provider.payouts.show',$payment->payout->id) }}">View simulated payout: {{ $payment->payout->status }}</a></p>@endif
@if($payment->payment_method==='cash')@foreach($payment->refunds()->where('status','approved')->limit(20)->get() as $cashRefund)<section class="provider-panel"><h2>Approved cash-return arrangement</h2><p>{{ $cashRefund->reference }} &middot; {{ \App\Features\Payments\Money::format($cashRefund->requested_amount) }}</p>@include('features.payments.cash-position',['refundId'=>$cashRefund->id])</section>@endforeach @endif</div>
@endsection
