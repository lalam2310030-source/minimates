@extends('layouts.admin')
@section('title','Simulated refund requests')
@section('content')
@include('features.payments.notice') @include('features.admin-dashboard.filters',['placeholder'=>'Reference or customer'])
<section class="admin-panel"><div class="admin-table-scroll" role="region" aria-label="Refund requests" tabindex="0"><table class="admin-table"><thead><tr><th>Reference</th><th>Customer</th><th>Payment</th><th>Requested</th><th>Status</th><th>Created</th></tr></thead><tbody>
@forelse($refunds as $item)<tr><td><a href="{{ route('admin.refunds.show',$item->id) }}">{{ $item->reference }}</a></td><td>{{ $item->customer->name }}</td><td>{{ $item->payment->reference }}</td><td>{{ \App\Features\Payments\Money::format($item->requested_amount) }}</td><td>{{ ucfirst(str_replace('_',' ',$item->status)) }}</td><td>{{ $item->created_at->format('d M Y, H:i') }}</td></tr>@empty<tr><td colspan="6" class="admin-empty">No simulated refund requests match these filters.</td></tr>@endforelse
</tbody></table></div>@include('features.admin-dashboard.pagination',['paginator'=>$refunds])</section>
@endsection
