<section class="{{ $disputePanelClass ?? 'dashboard-section' }}">
    <h2>Recent service disputes</h2><p><a href="{{ route('disputes.index') }}">My Disputes &rarr;</a></p>
    @forelse($recentDisputes as $case)<article><h3><a href="{{ route('disputes.show', $case->id) }}">{{ $case->subject }}</a></h3><p>{{ ucfirst(str_replace('_', ' ', $case->status)) }} · {{ $case->updated_at->format('d M Y, H:i') }}</p></article>@empty<p>No service cases yet. Open a dispute from your booking or assignment details when an eligible service issue arises.</p>@endforelse
</section>
