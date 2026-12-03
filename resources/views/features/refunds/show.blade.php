@extends('layouts.customer')
@section('title','Simulated refund request')
@section('content')
<div class="management-member-content finance-workspace"><h1>Refund request</h1>@include('features.payments.notice')
@if(session('status'))<p class="management-success" role="status">{{ session('status') }}</p>@endif
@include('features.refunds.detail')<a href="{{ route('payments.show',$refund->payment_id) }}">View simulated payment and all requests</a></div>
@endsection
