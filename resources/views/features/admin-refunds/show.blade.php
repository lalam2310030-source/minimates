@extends('layouts.admin')
@section('title','Simulated refund review')
@section('content')
<div class="finance-workspace">@include('features.payments.notice') @include('features.refunds.detail')
<section class="admin-panel admin-detail"><h2>Separate review and execution</h2>
@foreach(($refund->status==='submitted'?['review'=>'Mark under review']:($refund->status==='under_review'?['approve'=>'Approve simulated refund','reject'=>'Reject refund request']:($refund->status==='approved'?['process'=>'Process simulated refund']:[]))) as $action=>$label)
@include('features.admin-management.action',['action'=>route('admin.refunds.'.$action,$refund->id),'label'=>$label,'state'=>$refund->status,'explanation'=>'This is an audited simulation-only decision. Approval and execution are separate; no real funds move.'])
@endforeach</section>
@include('features.admin-management.history',['historyTitle'=>'Refund decision history'])
</div>
@endsection
