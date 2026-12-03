@extends('layouts.admin')
@section('title','Simulated payments')
@section('content')
@include('features.payments.notice')
@include('features.admin-dashboard.filters',['placeholder'=>'Reference or customer','paymentMethods'=>true])
<section class="admin-panel">@include('features.payments.table',['admin'=>true])</section>
@endsection
