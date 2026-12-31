@extends('layouts.admin')
@section('title', 'Platform analytics')
@section('intro', 'Real activity, measured clearly. Explore how the community is growing.')
@section('content')
<div class="admin-charts">@foreach($charts as $title => $data)<section class="admin-panel admin-chart"><h2>{{ $title }}</h2>@if(!array_sum($data))<p class="admin-empty">No records available for this chart.</p>@else<dl>@foreach($data as $label => $count)<div class="admin-chart-row"><dt>{{ ucfirst(str_replace('_', ' ', $label)) }}</dt><dd><meter min="0" max="{{ max(1, max($data)) }}" value="{{ $count }}" aria-label="{{ $label }}">{{ $count }}</meter><strong>{{ number_format($count) }}</strong></dd></div>@endforeach</dl>@endif</section>@endforeach</div>
<p class="admin-note">Registration charts exclude administrators. Bid trends group currently submitted offers by their creation month; withdrawn offers are excluded. Payments, revenue, verification and ratings are not tracked here.</p>
@endsection
