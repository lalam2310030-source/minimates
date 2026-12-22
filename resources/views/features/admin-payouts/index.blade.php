@extends('layouts.admin')
@section('title','Simulated provider payouts')
@section('content')
@include('features.payments.notice') @include('features.admin-dashboard.filters',['placeholder'=>'Reference or provider'])
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Simulated payouts" tabindex="0"><table class="admin-table"><thead><tr><th>Reference / service</th><th>Provider</th><th>Net obligation</th><th>Status</th><th>Created</th></tr></thead><tbody>
@forelse($payouts as $item)<tr><td><a href="{{ route('admin.payouts.show',$item->id) }}">{{ $item->reference }}</a><small>{{ $item->assignment->post->title }}</small></td><td>{{ $item->provider->name }}</td><td>{{ \App\Features\Payments\Money::format($item->payout_amount) }}</td><td>{{ ucfirst($item->status) }}</td><td>{{ $item->created_at->format('d M Y, H:i') }}</td></tr>@empty<tr><td colspan="5" class="admin-empty">No simulated payouts match these filters.</td></tr>@endforelse
</tbody></table></div>@include('features.admin-dashboard.pagination',['paginator'=>$payouts])</section>
@endsection
