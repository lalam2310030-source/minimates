@extends('layouts.admin')
@section('title', 'Dispute investigation')
@push('styles')<link rel="stylesheet" href="{!! mmAsset('assets/css/features/disputes/disputes.css') !!}">@endpush
@section('content')
<div class="dispute-workspace"><a class="admin-back" href="{{ route('admin.disputes.index') }}">&larr; Dispute queue</a>
    @include('features.disputes.case')
    <section class="admin-panel admin-detail"><h2>Original service investigation</h2>
        @if($dispute->assignment)<p><a href="{{ route('admin.assignments.show', $dispute->task_assignment_id) }}">Inspect accepted assignment, F6 progress and completion history</a></p>@else<p><a href="{{ route('admin.bookings.show', $dispute->booking_id) }}">Inspect original booking</a></p>@endif
        <p>Case decisions leave service records unchanged. Use separate F8.1 account or moderation actions when justified.</p>
    </section>
    @unless($dispute->isTerminal())
    <section class="admin-panel admin-detail"><h2>Investigation and resolution</h2><div class="management-actions">
        @foreach(['review' => 'Mark under review', 'request-response' => 'Request a response', 'decision-pending' => 'Move to decision pending', 'resolve' => 'Resolve case', 'dismiss' => 'Dismiss case', 'escalate' => 'Escalate for further review', 'note' => 'Add internal note'] as $action => $label)
            @if($action === 'note' || in_array($dispute->status, \App\Models\Dispute::TRANSITIONS[$action] ?? [], true)) @include('features.admin-disputes.action') @endif
        @endforeach
    </div></section>
    @endunless
</div>
@endsection
