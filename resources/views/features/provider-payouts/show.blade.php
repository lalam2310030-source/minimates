@extends('layouts.provider')
@section('title','Simulated payout details')
@section('content')
<div class="management-member-content finance-workspace"><h1>Simulated payout</h1>@include('features.payments.notice') @include('features.provider-payouts.detail')</div>
@endsection
