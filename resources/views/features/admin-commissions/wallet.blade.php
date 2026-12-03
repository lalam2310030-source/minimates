@extends('layouts.admin')
@section('title','Simulated Commission Wallet / Ledger')
@section('content')
<div class="finance-workspace">@include('features.payments.notice')@include('features.admin-commissions.metrics')<p>Withholding and separate simulated settlements are distinct mechanisms for one commission. Receivable assessment is not a collected balance. No live gateway or actually verified-money balance exists.</p><section class="admin-panel admin-detail"><h2>Append-only commission accounting</h2>@include('features.payments.ledger')</section></div>
@endsection
