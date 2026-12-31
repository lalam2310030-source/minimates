@extends('layouts.provider', ['feature' => 'provider-bidding'])
@section('title', 'Submit proposal')
@section('content')
@php
    $oldAmount = old('amount', '');
    $oldMessage = old('message', '');
@endphp
<a class="provider-back" href="{{ route('provider.tasks.show', $task->id) }}">&larr; Back to task</a>
<section class="provider-welcome"><div><span class="eyebrow">MAKE YOUR NEXT MOVE</span><h1>Submit a proposal.</h1><p>A clear plan. A fair price. Let the customer know how you can help.</p></div><span class="proposal-status proposal-status-submitted">Open for proposals</span></section>
<div class="proposal-layout">
    <article class="provider-panel proposal-task-summary">
        <span class="provider-tag">{{ $categories[$task->category] ?? $task->category }}</span><h2>{{ $task->title }}</h2>
        <p class="provider-description">{{ $task->description }}</p>
        <dl class="proposal-facts">
            <div><dt>Location</dt><dd>{{ $task->public_service_area ?? $task->location }}</dd></div>
            <div><dt>Customer budget</dt><dd>BDT {{ number_format($task->budget_min, 2) }} &ndash; {{ number_format($task->budget_max, 2) }}</dd></div>
            <div><dt>Preferred service date</dt><dd>{{ $task->preferred_date->format('d M Y') }}</dd></div>
            @if($task->service_start_time && $task->service_end_time)<div><dt>Service time (Bangladesh)</dt><dd>{{ substr($task->service_start_time, 0, 5) }}–{{ substr($task->service_end_time, 0, 5) }}</dd></div>@endif
            <div><dt>Bidding closes</dt><dd>{{ $task->bidding_deadline->format('d M Y, g:i a') }}<small>Bangladesh time (UTC+6)</small></dd></div>
        </dl>
    </article>
    <section class="provider-panel proposal-form-panel" aria-labelledby="proposal-form-title">
        <span class="eyebrow">YOUR OFFER</span><h2 id="proposal-form-title">Put your expertise forward.</h2>
        <form method="post" action="{{ route('provider.bids.store', $task->id) }}" id="proposal-form" data-budget-min="{{ $task->budget_min }}" data-budget-max="{{ $task->budget_max }}">
            @csrf
            @php($commissionPolicy=\App\Models\PlatformCommissionSetting::latest('id')->firstOrFail())
            <input type="hidden" name="commission_policy_id" value="{{ $commissionPolicy->id }}">
            <p class="proposal-help">Provider-side commission: {{ \App\Features\Payments\Money::decimal($commissionPolicy->rate_bps) }}% (policy #{{ $commissionPolicy->id }}). Your net is the bid less this commission, rounded half up to paisa. Cash creates outstanding commission; electronic simulations create net payout obligations. Submitting preserves these terms for this proposal.</p>
            <label for="proposal-amount">Your bid amount (BDT)</label>
            <input id="proposal-amount" type="number" name="amount" required min="0.01" max="99999999.99" step="0.01" inputmode="decimal" value="{{ is_scalar($oldAmount) ? $oldAmount : '' }}" aria-describedby="budget-policy budget-feedback">
            <p id="budget-policy" class="proposal-help">You may bid outside the customer's budget. Explain the value and scope of your offer in your proposal.</p>
            <p id="budget-feedback" class="proposal-budget-feedback" role="status" aria-live="polite"></p>
            <label for="proposal-message">Proposal message</label>
            <textarea id="proposal-message" name="message" required minlength="20" maxlength="2000" rows="7" aria-describedby="proposal-message-help" placeholder="Describe your approach, relevant experience, and what your price includes.">{{ is_scalar($oldMessage) ? $oldMessage : '' }}</textarea>
            <p id="proposal-message-help" class="proposal-help">20&ndash;2,000 characters. <span data-message-count aria-hidden="true"></span></p>
            <div class="proposal-review"><span>Your proposed price</span><strong data-proposal-summary>Enter an amount above</strong><p>One proposal per task. Withdrawing keeps your record and does not allow a new submission.</p></div>
            <button class="button button-primary proposal-submit" type="submit">Submit Proposal <span aria-hidden="true">&rarr;</span></button>
        </form>
    </section>
</div>
@endsection
