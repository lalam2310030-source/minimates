@extends('layouts.customer')
@section('title','Simulated payment history')
@section('content')
<div class="management-member-content finance-workspace"><h1>Payment history</h1>@include('features.payments.notice')
@include('components.form-errors')
<p>Open an eligible, customer-confirmed completed assignment to generate its payment request. Direct catalog bookings are not payable.</p>
<form method="get" class="management-form finance-filter"><label>Reference<input name="q" maxlength="100" value="{{ request('q') }}"></label><label>Status<select name="status"><option value="">All statuses</option>@foreach($statuses as $state)<option value="{{ $state }}" @selected(request('status')===$state)>{{ ucfirst(str_replace('_',' ',$state)) }}</option>@endforeach</select></label>@include('features.payments.method-filter')<button class="admin-button" type="submit">Apply filters</button><a href="{{ route('payments.index') }}">Reset</a></form>
<section class="admin-panel">@include('features.payments.table',['admin'=>false])</section></div>
@endsection
