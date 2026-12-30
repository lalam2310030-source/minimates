@extends('layouts.provider', ['feature' => 'provider-invitations'])
@section('title', 'Invitations')
@section('content')
<section class="provider-welcome"><div><span class="eyebrow">REQUEST INVITATIONS</span><h1>Invitations to bid</h1><p>Customers have invited you to review these requests. Accepting expresses interest; a proposal and customer selection are separate steps.</p></div></section>
<div class="provider-task-grid">
@forelse($invitations as $invitation)
    <article class="provider-task-card">
        <span class="provider-tag">{{ $categories[$invitation['category']] ?? $invitation['category'] }}</span>
        <h2>Service request #{{ $invitation['post_id'] }}</h2>
        <p>Status: {{ ucfirst($invitation['status']) }}</p>
        <p>Area: {{ $invitation['area'] }}</p>
        <p>Preferred date: {{ $invitation['preferred_date'] }}</p>
        <p>Budget: BDT {{ number_format($invitation['budget_min'], 2) }} &ndash; {{ number_format($invitation['budget_max'], 2) }}</p>
        @if($invitation['status'] === 'pending')
            <div class="invitation-actions">
                <form method="post" action="{{ route('provider.invitations.accept', $invitation['id']) }}">@csrf @method('PATCH')<button class="button button-primary" type="submit">Accept and review</button></form>
                <form method="post" action="{{ route('provider.invitations.decline', $invitation['id']) }}">@csrf @method('PATCH')<button class="button button-outline" type="submit">Decline</button></form>
            </div>
        @elseif($invitation['status'] === 'accepted')
            <a class="button button-outline" href="{{ route('provider.bids.create', $invitation['post_id']) }}">Review request / Submit proposal</a>
        @endif
    </article>
@empty
    <section class="provider-empty"><h2>No invitations yet.</h2><p>Customers can invite you to review eligible open requests. You can also find work through Nearby requests.</p><a href="{{ route('provider.nearby.index') }}">Find nearby requests</a></section>
@endforelse
</div>
{{ $invitations->links() }}
@endsection
