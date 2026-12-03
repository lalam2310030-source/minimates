@extends('layouts.customer')
@section('title','Simulated checkout and receipt')
@section('content')
<div class="management-member-content finance-workspace"><a href="{{ route('payments.index') }}">&larr; Payment history</a><h1>Simulated checkout &amp; receipt</h1>
@include('features.payments.notice') @include('components.form-errors')
@if(session('status'))<p class="management-success" role="status">{{ session('status') }}</p>@endif
@if(in_array($payment->status,['pending','failed'],true))
<section class="admin-panel"><h2>Run a payment simulation</h2><p>Amount is fixed by the accepted bid: {{ \App\Features\Payments\Money::format($payment->amount) }}.</p>
@foreach(['success'=>'Simulate successful payment','failure'=>'Simulate failed payment'] as $result=>$label)
<form method="post" action="{{ route('payments.simulate-'.$result,$payment->id) }}" class="management-form">@csrf<input type="hidden" name="idempotency_key" value="{{ $key }}"><label class="management-confirm"><input type="checkbox" name="confirmed" value="1" required> I understand this is a simulation with no real transfer.</label><button class="admin-button" type="submit">{{ $label }}</button></form>
@endforeach</section>
@elseif(in_array($payment->status,['paid','partially_refunded'],true) && $payment->payout?->status !== 'processed')<p><a class="admin-button" href="{{ route('refunds.create',$payment->id) }}">Request simulated refund</a></p>
@elseif($payment->payout?->status === 'processed')<p>Simulated settlement has been recorded. Further refunds require a future settlement adjustment process.</p>@endif
@include('features.payments.detail')
</div>
@endsection
