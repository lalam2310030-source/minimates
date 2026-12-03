@extends('layouts.admin')
@section('title','Simulated payment details')
@section('content')
<div class="finance-workspace">@include('features.payments.notice') @include('features.payments.detail')</div>
@endsection
