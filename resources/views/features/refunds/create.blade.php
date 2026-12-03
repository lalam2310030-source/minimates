@extends('layouts.customer')
@section('title','Request simulated refund')
@section('content')
<div class="management-member-content finance-workspace"><h1>Request a simulated refund</h1>@include('features.payments.notice') @include('components.form-errors')
<section class="admin-panel"><h2>{{ $payment->reference }}</h2><p>Remaining before settlement: {{ \App\Features\Payments\Money::displayCents(\App\Features\Refunds\RefundService::available($payment)) }}. Processed payouts block new refunds. Only one unresolved request is allowed.</p>
<form method="post" action="{{ route('refunds.store',$payment->id) }}" class="management-form">@csrf
<label>Requested amount in BDT<input type="text" inputmode="decimal" name="requested_amount" pattern="[0-9]+(\.[0-9]{1,2})?" required value="{{ is_string(old('requested_amount'))?old('requested_amount'):'' }}"></label>
<label>Reason<textarea name="reason" minlength="20" maxlength="2000" rows="5" required>{{ is_string(old('reason'))?old('reason'):'' }}</textarea></label>
<label>Related resolved financial-review case (optional)<select name="dispute_id"><option value="">No case link</option>@foreach($disputes as $case)<option value="{{ $case->id }}">{{ $case->reference }} · {{ $case->subject }}</option>@endforeach</select></label>
<p>A dispute outcome does not execute a refund. Approval and simulation processing are separate decisions.</p>
<label class="management-confirm"><input type="checkbox" name="confirmed" value="1" required> I request a simulation-only review.</label><button class="admin-button" type="submit">Submit simulated refund request</button></form></section></div>
@endsection
