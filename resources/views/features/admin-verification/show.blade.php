@extends('layouts.admin')
@section('title', 'Verification #'.$verification->id)
@section('content')
<a class="admin-back" href="{{ route('admin.verification.index') }}">&larr; Verification requests</a>
<section class="admin-panel admin-detail">
    <h2>{{ $verification->provider?->name }}</h2><span class="management-badge {{ $verification->status }}">{{ ucfirst($verification->status) }}</span>
    <p>Submitted {{ $verification->submitted_at->format('d M Y, H:i') }}</p>
    <h3>Professional information</h3><p class="admin-prose">{{ $verification->professional_details }}</p>
    @if($verification->evidence_path)<p><a href="{{ route('verification.evidence', $verification->id) }}">Download private professional evidence</a></p>@endif
    @if($verification->reviewed_at)<p>Reviewed by {{ $verification->reviewer?->name }} on {{ $verification->reviewed_at->format('d M Y, H:i') }}</p><p class="admin-prose">{{ $verification->decision_reason }}</p>@endif
    <a href="{{ route('admin.providers.show', $verification->provider_id) }}">Provider account and request history</a>
    @if($verification->status === 'pending' && $verification->provider?->isActive())
    <div class="management-actions">
        @foreach(['approve' => 'Approve verification', 'reject' => 'Reject verification'] as $key => $label)
        @include('features.admin-management.action', ['action' => route('admin.verification.'.$key, $verification->id), 'state' => 'pending', 'label' => $label, 'explanation' => 'Review the professional information before confirming. A reason is required and will be visible to the provider.'])
        @endforeach
    </div>
    @elseif($verification->status === 'pending')<p class="admin-note">Review is unavailable while this provider is suspended.</p>@endif
</section>
@endsection
