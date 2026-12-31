@extends('layouts.provider')
@section('title', 'Provider dashboard')
@section('content')
<section class="provider-welcome">
    <div><span class="eyebrow">YOUR NEXT OPPORTUNITY</span><h1>Welcome, {{ explode(' ', auth()->user()->name)[0] }}.</h1><p>A little skill. A big difference. Find the work that fits you.</p></div>
    <a class="button button-primary" href="{{ route('provider.tasks.index') }}">Find tasks <span aria-hidden="true">↗</span></a>
</section>
<section aria-labelledby="cash-confirmations"><div class="provider-section-heading"><h2 id="cash-confirmations">Cash Payments Awaiting Confirmation</h2><a href="{{ route('provider.earnings.index',['cash'=>'awaiting']) }}">View all ({{ $cashAwaitingCount }})</a></div>
<p>Review the customer's statement and independently confirm receipt or dispute the claimed handover. MiniMates cannot verify physical cash.</p>
@forelse($cashPayments as $cashPayment)
@php($customerPosition=$cashPayment->cashConfirmations->firstWhere('party','customer'))
<article class="provider-panel"><h3>{{ $cashPayment->assignment->post->title }}</h3><p>Customer: {{ $cashPayment->customer->name }}</p><p>Agreed amount: {{ \App\Features\Payments\Money::format($cashPayment->amount) }}</p><p>Customer acknowledgement: {{ $customerPosition?->position ?? 'Not yet recorded' }} @if($customerPosition) &middot; {{ $customerPosition->created_at->format('d M Y, H:i') }} @endif</p><a class="button button-primary" href="{{ route('provider.earnings.show',$cashPayment->id) }}">Review / Confirm Cash Receipt</a> <a class="button button-outline" href="{{ route('provider.assignments.show',$cashPayment->task_assignment_id) }}">View Assignment</a></article>
@empty<div class="provider-empty"><p>No cash payments need your confirmation.</p></div>@endforelse</section>
<section class="provider-panel"><h2>Provider Commission / Final Settlement</h2><p><a href="{{ route('provider.commissions.index') }}">Commission payment history / View all</a></p>
@forelse($commissionRecords as $commissionRecord)<article><h3>{{ $commissionRecord->assignment->post->title }}</h3><p>Assignment #{{ $commissionRecord->task_assignment_id }} &middot; Accepted {{ \App\Features\Payments\Money::format($commissionRecord->gross_amount) }} &middot; Commission {{ \App\Features\Payments\Money::decimal($commissionRecord->commission_bps) }}% / {{ \App\Features\Payments\Money::format($commissionRecord->commission_amount) }} &middot; Agreed provider net {{ \App\Features\Payments\Money::format($commissionRecord->provider_net_entitlement) }}</p>@include('features.provider-commission.assignment-status',['assignment'=>$commissionRecord->assignment])</article>@empty<p>No completed assignments are awaiting final financial settlement.</p>@endforelse</section>
<section class="provider-stats" aria-label="Dashboard statistics">
    @foreach($stats as $label => $value)<article class="provider-stat"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></article>@endforeach
</section>

<section class="provider-profile-callout">
    <div><span class="eyebrow">YOUR PROFESSIONAL PROFILE</span><h2>{{ $profile ? $profile->headline : 'Let your experience speak.' }}</h2><p>{{ $profile ? $profile->service_area.' · '.$profile->years_experience.' years of experience' : 'Add your skills, experience and service area to build your professional profile.' }}</p></div>
    <a class="button button-outline" href="{{ route('provider.profile.edit') }}">{{ $profile ? 'Update profile' : 'Create profile' }}</a>
</section>
<section aria-labelledby="latest-tasks"><div class="provider-section-heading"><h2 id="latest-tasks">Fresh opportunities</h2><a href="{{ route('provider.tasks.index') }}">View all tasks →</a></div>
    <div class="provider-task-grid">@forelse($tasks as $task) @include('features.provider.task-card') @empty <div class="provider-empty"><h3>Good work starts here.</h3><p>No tasks are available right now. Check back for new customer requests.</p></div> @endforelse</div>
</section>
<section aria-labelledby="recent-bids"><div class="provider-section-heading"><h2 id="recent-bids">Recent bid activity</h2><a href="{{ route('provider.bids.index') }}">View my bids →</a></div>
    @forelse($recentBids as $bid)<article class="provider-bid-row"><a href="{{ route('provider.tasks.show', $bid->post_id) }}">{{ $bid->post?->title ?? 'Task unavailable' }}</a><span>{{ $bid->selection_label }}</span><strong>BDT {{ number_format($bid->amount, 2) }}</strong></article>
    @empty <div class="provider-empty"><p>You have no recorded bids yet. Your bid history will appear here.</p></div>@endforelse
</section>
<section class="assignment-page" aria-labelledby="recent-assignments"><div class="provider-section-heading"><h2 id="recent-assignments">Recent Assignments</h2><a href="{{ route('provider.assignments.index') }}">My Assignments</a></div>
    @forelse($recentAssignments as $assignment)<article class="provider-panel assignment-card"><h3>{{ $assignment->post->title }}</h3><p>{{ $assignment->state_label }}</p><p>BDT {{ number_format($assignment->acceptedBid->amount, 2) }}</p><a class="button button-outline" href="{{ route('provider.assignments.show', $assignment->id) }}">View Assignment</a><a class="button button-outline" href="{{ route('provider.task-progress.show', $assignment->id) }}">Task Progress</a>@include('features.task-assignment.acknowledge') @include('features.provider-commission.assignment-status')</article>
    @empty<div class="provider-empty"><p>No assignments yet. Customer selections will appear here.</p></div>@endforelse
</section>
@include('features.provider-verification.status')
@include('features.disputes.recent', ['disputePanelClass' => 'provider-panel'])
<section class="provider-panel"><h2>Simulated payout history</h2><p>Selected bids are not paid earnings. <a href="{{ route('provider.payouts.index') }}">View your simulated payout records</a>.</p></section>
<section aria-labelledby="recent-messages"><div class="provider-section-heading"><h2 id="recent-messages">Unread task messages</h2><a href="{{ route('notifications.index') }}">View all notifications &rarr;</a></div>
    @forelse($recentMessages as $notification)<article class="provider-bid-row"><div><strong>{{ $notification->data['message'] ?? 'New task message' }}</strong><p>{{ $notification->data['task_title'] ?? 'Task conversation' }} &middot; {{ $notification->created_at->diffForHumans() }}</p></div><a href="{{ $notification->data['url'] ?? route('notifications.index') }}">Open conversation</a></article>
    @empty <div class="provider-empty"><p>You have no unread task messages.</p></div>@endforelse
</section>
@endsection
