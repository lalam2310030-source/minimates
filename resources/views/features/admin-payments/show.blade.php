@extends('layouts.admin')
@section('title','Simulated payment details')
@section('content')
<div class="finance-workspace">@include('features.payments.notice') @include('features.payments.detail')
@if($payment->payment_method==='cash')
@php($cashCase=\App\Features\PaymentMethods\CashReviewService::cases($payment)->latest('id')->first())
<p><a href="{{ route('admin.finance.cash-payments') }}">Cash Payment Monitoring</a>@if($cashCase) &middot; <a href="{{ route('admin.disputes.show',$cashCase->id) }}">Review reconciliation case {{ $cashCase->reference }}</a>@endif</p>
<section class="admin-panel"><h2>Cash acknowledgement monitoring</h2><p>Statements do not independently prove physical funds. Reconciliation requires an explicit documented investigation outcome.</p>@foreach($payment->cashConfirmations()->latest('id')->limit(20)->get() as $position)<p>{{ $position->scope }} &middot; {{ $position->party }} #{{ $position->actor_id }}: {{ $position->position }} &middot; {{ $position->created_at->format('d M Y, H:i') }}</p>@endforeach
@foreach(\App\Models\CashReconciliation::where('payment_id',$payment->id)->latest('id')->limit(20)->get() as $record)<p>Reconciled {{ $record->scope }} by administrator #{{ $record->admin_id }}: {{ $record->reason }}</p>@endforeach
@if($payment->status==='pending_cash_confirmation') @include('features.admin-management.action',['action'=>route('admin.cash.reconcile',$payment->id),'label'=>'Record reconciled cash acknowledgement','state'=>$payment->status,'explanation'=>'Record an investigated claimed cash handover. This does not verify physical funds or settle commission.']) @endif
@if(in_array($payment->status,['cash_acknowledged','partially_refunded'],true) && !$payment->commissionSettlement) @include('features.admin-management.action',['action'=>route('admin.commission.settle',$payment->id),'label'=>'Record simulated commission settlement','state'=>$payment->status,'explanation'=>'Only the outstanding commission is recorded as a simulated settlement. No real funds are collected. Refund and dispute holds are checked.']) @endif</section>
@endif</div>
@endsection
