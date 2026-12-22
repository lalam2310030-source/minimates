@extends('layouts.admin')
@section('title','Simulated payout review')
@section('content')
<div class="finance-workspace">@include('features.payments.notice') @include('features.provider-payouts.detail')
@if($payout->status==='pending')<section class="admin-panel admin-detail"><h2>Settlement decision</h2>
@if(!$hold) @include('features.admin-management.action',['action'=>route('admin.payouts.process',$payout->id),'state'=>'pending','label'=>'Record simulated payout','explanation'=>'Zero-fee academic simulation. Refund and dispute holds are rechecked under locks. No real funds will be transferred.']) @else<p>{{ $hold }}</p>@endif</section>@endif
@include('features.admin-management.history',['historyTitle'=>'Simulated payout audit history'])</div>
@endsection
