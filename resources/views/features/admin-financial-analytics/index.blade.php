@extends('layouts.admin')
@section('title','Simulated financial analytics')
@section('content')
<div class="finance-workspace">@include('features.payments.notice') @include('features.payments.metrics')
<div class="admin-charts">@foreach($charts as $label=>$data)<section class="admin-panel admin-chart"><h2>{{ $label }}</h2>@if(!array_sum($data))<p class="admin-empty">No simulated records for this chart.</p>@else<dl>@foreach($data as $key=>$count)<div class="admin-chart-row"><dt>{{ ucfirst(str_replace('_',' ',$key)) }}</dt><dd><meter min="0" max="{{ max(1,max($data)) }}" value="{{ $count }}" aria-label="{{ $key }}">{{ $count }}</meter><strong>{{ $count }}</strong></dd></div>@endforeach</dl>@endif</section>@endforeach</div>
<section class="admin-panel admin-detail"><h2>Append-only simulation journal</h2>@include('features.payments.ledger')</section></div>
@endsection
