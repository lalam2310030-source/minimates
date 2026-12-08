@extends('layouts.admin')
@section('title','Simulated refund review')
@section('content')
<div class="finance-workspace">@include('features.payments.notice') @include('features.refunds.detail')
<section class="admin-panel admin-detail"><h2>Separate review and execution</h2>
@if($refund->payment->payment_method==='cash' && $refund->status==='approved')
<p>This is a manual claimed cash return, not an electronic transfer. Separate processing requires both participant acknowledgements or an explicit reconciliation outcome.</p>
@foreach($refund->payment->cashConfirmations()->where('refund_request_id',$refund->id)->get() as $position)<p>{{ $position->party }}: {{ $position->position }}</p>@endforeach
@include('features.admin-management.action',['action'=>route('admin.cash.refund-reconcile',$refund->id),'label'=>'Record investigated cash-return reconciliation','state'=>$refund->status,'explanation'=>'Explain the investigated cash-return outcome. This preserves participant statements and does not itself process the refund.'])
@endif
@foreach(($refund->status==='submitted'?['review'=>'Mark under review']:($refund->status==='under_review'?['approve'=>'Approve simulated refund','reject'=>'Reject refund request']:($refund->status==='approved'?['process'=>'Process simulated refund']:[]))) as $action=>$label)
@include('features.admin-management.action',['action'=>route('admin.refunds.'.$action,$refund->id),'label'=>$label,'state'=>$refund->status,'explanation'=>'This is an audited simulation-only decision. Approval and execution are separate; no real funds move.'])
@endforeach</section>
@include('features.admin-management.history',['historyTitle'=>'Refund decision history'])
</div>
@endsection
