@extends('layouts.provider')
@section('title', 'Professional verification')
@section('content')
<div class="management-member-content">
    <h1>Professional verification</h1>
    <p>Describe your skills, service experience and relevant professional training. Do not submit national ID, financial details or other sensitive personal information.</p>
    @if($canSubmit)
    <section class="admin-panel"><h2>Request review</h2>
        <form action="{{ route('provider.verification.store') }}" method="post" enctype="multipart/form-data" class="management-form">
            @csrf
            <label>Professional details<textarea name="professional_details" minlength="40" maxlength="4000" rows="6" required>{{ is_string(old('professional_details')) ? old('professional_details') : '' }}</textarea></label>
            <label>Optional professional evidence (PDF, JPEG or PNG, up to 4 MB)<input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png"></label>
            <p>Evidence is private and accessible only to you and authorized administrators.</p>
            <button type="submit" class="admin-button">Submit verification request</button>
        </form>
    </section>
    @else <p class="notice">You already have a pending or approved verification request.</p> @endif
    <section class="admin-panel"><h2>Request history</h2>
        @forelse($requests as $item)
        <article><h3>Request #{{ $item->id }} <span class="management-badge {{ $item->status }}">{{ ucfirst($item->status) }}</span></h3>
            <p>Submitted {{ $item->submitted_at->format('d M Y, H:i') }}</p>
            <p class="admin-prose">{{ $item->professional_details }}</p>
            @if($item->evidence_path)<a href="{{ route('verification.evidence', $item->id) }}">Download your evidence</a>@endif
            @if($item->reviewed_at)<p>Reviewed {{ $item->reviewed_at->format('d M Y, H:i') }} · {{ $item->decision_reason }}</p>@endif
        </article>
        @empty <p>No verification requests yet.</p> @endforelse
        @include('features.admin-dashboard.pagination', ['paginator' => $requests])
    </section>
</div>
@endsection
