@extends('layouts.provider')
@section('title','Simulated payout history')
@section('content')
<div class="management-member-content finance-workspace"><h1>Payout history</h1>@include('features.payments.notice')
@forelse($payouts as $item)<section class="admin-panel"><h2><a href="{{ route('provider.payouts.show',$item->id) }}">{{ $item->reference }}</a></h2><p>{{ $item->assignment->post->title }}</p><p>{{ \App\Features\Payments\Money::format($item->payout_amount) }} · {{ ucfirst($item->status) }} · Simulated</p></section>@empty<p>No simulated payout records yet. A selected bid alone is not a collected payment.</p>@endforelse
@include('features.admin-dashboard.pagination',['paginator'=>$payouts])</div>
@endsection
