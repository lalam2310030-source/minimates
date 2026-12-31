<section class="admin-panel admin-detail">
    <span class="management-badge {{ $dispute->status }}">{{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</span>
    <p class="dispute-reference">{{ $dispute->reference }}</p>
    <h2>{{ $dispute->subject }}</h2>
    <p>{{ \App\Models\Dispute::CATEGORIES[$dispute->category] }} · Priority: {{ ucfirst($dispute->priority) }}</p>
    <dl class="dispute-facts">
        <div><dt>Complainant</dt><dd>{{ $dispute->complainant->name }} · {{ ucfirst($dispute->complainant->account_type) }}</dd></div>
        <div><dt>Respondent</dt><dd>{{ $dispute->respondent ? $dispute->respondent->name.' · '.ucfirst($dispute->respondent->account_type) : 'Platform complaint · no authenticated assigned provider' }}</dd></div>
        <div><dt>Submitted</dt><dd>{{ $dispute->submitted_at->format('d M Y, H:i') }}</dd></div>
        <div><dt>Reviewing administrator</dt><dd>{{ $dispute->assignedAdmin?->name ?? 'Not yet assigned' }}</dd></div>
        <div><dt>Related service</dt><dd>{{ $dispute->booking?->service_name ?? $dispute->assignment?->post?->title }} · {{ $dispute->booking_id ? 'Booking #'.$dispute->booking_id : 'Assignment #'.$dispute->task_assignment_id }}</dd></div>
        @if($dispute->assignment)<div><dt>Selected provider / agreed amount</dt><dd>{{ $dispute->assignment->provider?->name }} · BDT {{ number_format($dispute->assignment->acceptedBid?->amount, 2) }}</dd></div><div><dt>Original work state</dt><dd>{{ $dispute->assignment->state_label }}@if($dispute->assignment->completed_at) · Customer confirmed {{ $dispute->assignment->completed_at->format('d M Y, H:i') }}@endif</dd></div>@endif
    </dl>
    <h3>Original complaint</h3><p class="admin-prose">{{ $dispute->description }}</p>
    @if($dispute->requestedParticipant)<p class="dispute-notice">Response requested from {{ $dispute->requestedParticipant->name }}.</p>@endif
    @if($dispute->isTerminal())
        <div class="dispute-outcome"><h3>{{ $dispute->status === 'resolved' ? 'Recorded resolution' : 'Case dismissed' }}</h3>
            <strong>{{ \App\Models\Dispute::OUTCOMES[$dispute->resolution_type] ?? 'Documented decision' }}</strong><p class="admin-prose">{{ $dispute->resolution_note }}</p><p>Recorded {{ $dispute->resolved_at?->format('d M Y, H:i') }}</p>
            <p>This records a case outcome. No refund, transfer, reassignment or change to completed work was executed.</p>
        </div>
    @endif
</section>
<section class="admin-panel admin-detail"><h2>{{ $admin ? 'Responses and investigation notes' : 'Shared responses' }}</h2>
    @forelse($messages as $message)
    <article class="dispute-message {{ $message->visibility === 'internal' ? 'dispute-internal' : '' }}">
        <strong>{{ $message->author->name }} @if($message->visibility === 'internal') · Internal admin note @endif</strong><small>{{ $message->created_at->format('d M Y, H:i') }}</small><p class="admin-prose">{{ $message->message }}</p>
    </article>
    @empty <p>No responses recorded.</p> @endforelse
    @include('features.admin-dashboard.pagination', ['paginator' => $messages, 'label' => 'Response pages'])
</section>
<section class="admin-panel admin-detail"><h2>Private case evidence</h2>
    <p>Evidence is shared with the two case parties and authorized administrators. Maximum ten files per case.</p>
    <ul class="dispute-evidence-list">@forelse($evidence as $file)<li><a href="{{ route('disputes.evidence.show', [$dispute->id, $file->id]) }}">{{ $file->original_name }}</a><small>{{ $file->uploader->name }} · {{ number_format($file->file_size / 1024, 1) }} KB · {{ $file->created_at->format('d M Y, H:i') }}</small></li>@empty<li>No evidence submitted.</li>@endforelse</ul>
</section>
<section class="admin-panel admin-detail"><h2>Case history</h2><ol class="dispute-history">
    @foreach($history as $event)<li><strong>{{ ucfirst(str_replace('_', ' ', $event->action)) }}</strong><p>{{ $event->old_status ?? 'New case' }} &rarr; {{ $event->new_status }}</p><p class="admin-prose">{{ $event->note }}</p><small>{{ $event->actor->name }} · {{ $event->created_at->format('d M Y, H:i') }}</small></li>@endforeach
    </ol>@include('features.admin-dashboard.pagination', ['paginator' => $history, 'label' => 'Case history pages'])
</section>
