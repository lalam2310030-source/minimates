@extends($isProvider ? 'layouts.provider' : 'layouts.customer')
@section('title', 'Task progress')
@section('body-class', 'proposal-workspace')
@section('content')
<div class="task-progress-page {{ $isProvider ? '' : 'customer-content provider-content' }}">
    <a class="provider-back" href="{{ route($isProvider ? 'provider.assignments.show' : 'customer.assignments.show', $assignment->id) }}">&larr; Assignment details</a>
    <header class="provider-welcome"><div><span class="eyebrow">ASSIGNMENT #{{ $assignment->id }}</span><h1>Task progress</h1><p>{{ $assignment->post->title }}</p></div><span class="task-progress-status" data-state="{{ $assignment->status }}">{{ $assignment->state_label }}</span></header>
    @unless($isProvider)
        @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
        @include('components.form-errors')
    @endunless
    <div class="task-progress-layout">
        <div class="task-progress-main">
            <section class="provider-panel task-progress-summary"><h2>{{ $assignment->post->title }}</h2><p class="provider-description">{{ $assignment->post->description }}</p>
                <dl class="assignment-facts"><div><dt>Selected provider</dt><dd>{{ $assignment->provider->name }}</dd></div><div><dt>Agreed bid</dt><dd>BDT {{ number_format($assignment->acceptedBid->amount, 2) }}</dd></div><div><dt>Location</dt><dd>{{ $assignment->post->location }}</dd></div><div><dt>First started</dt><dd>{{ $assignment->started_at?->format('d M Y, g:i a') ?? 'Not started' }}</dd></div></dl>
                @if($assignment->completion_submitted_at)<p>Completion submitted: <time datetime="{{ $assignment->completion_submitted_at->toIso8601String() }}">{{ $assignment->completion_submitted_at->format('d M Y, g:i a') }}</time></p>@endif
                @if($assignment->completed_at)<p>Confirmed completed: <time datetime="{{ $assignment->completed_at->toIso8601String() }}">{{ $assignment->completed_at->format('d M Y, g:i a') }}</time></p>@endif
                <p class="task-progress-muted">All times shown in Bangladesh time.</p>
            </section>
            <section class="provider-panel"><h2>Activity timeline</h2><p>Progress updates, completion submissions and correction requests appear here in order.</p>
                <ol class="task-progress-timeline">
                    <li class="task-progress-event"><h3>Provider selected</h3><p>{{ $assignment->selected_at->format('d M Y, g:i a') }}</p></li>
                    @if($assignment->acknowledged_at && !$assignment->statusHistory->contains('action', 'assignment_acknowledged'))<li class="task-progress-event"><h3>Assignment acknowledged</h3><p>{{ $assignment->acknowledged_at->format('d M Y, g:i a') }}</p></li>@endif
                    @foreach($assignment->statusHistory as $event)
                        <li class="task-progress-event" data-event="{{ $event->action }}"><h3>{{ ucfirst(str_replace('_', ' ', $event->action)) }}</h3><p>{{ $event->actor->name }} &middot; <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->format('d M Y, g:i a') }}</time></p>
                            @if($event->note || $event->progressUpdate)<p class="task-progress-note">{{ $event->progressUpdate?->message ?? $event->note }}</p>@endif
                        </li>
                    @endforeach
                </ol>
                @unless($assignment->statusHistory->contains('action', 'progress_submitted'))<p class="task-progress-muted">No progress updates yet.</p>@endunless
            </section>
        </div>
        <aside class="task-progress-controls">
            @if($assignment->status === 'in_progress' && ($correction = $assignment->statusHistory->last(fn ($event) => $event->action === 'correction_requested')))
                <section class="provider-panel task-progress-correction"><h2>Correction requested</h2><p class="task-progress-note">{{ $correction->note }}</p><p>Continue work and submit completion again when the correction is ready.</p></section>
            @endif
            @if($assignment->status === 'completed')
                <section class="provider-panel task-progress-confirmation"><h2>Task completed successfully.</h2><p>The customer confirmed the work. Your activity history remains available.</p></section>
            @elseif($isProvider && $assignment->status === 'selected')
                <section class="provider-panel"><h2>Acknowledge your assignment</h2><p>Confirm receipt before starting work.</p><a class="button button-primary" href="{{ route('provider.assignments.show', $assignment->id) }}">Review assignment</a></section>
            @elseif($isProvider && $assignment->status === 'acknowledged')
                <section class="provider-panel"><h2>Ready to begin</h2><p>Start work to share updates with your customer.</p><form method="post" action="{{ route('provider.task-progress.start', $assignment->id) }}">@csrf<input type="hidden" name="version" value="{{ $assignment->progress_version }}"><button class="button button-primary" type="submit">Start Work</button></form></section>
            @elseif($isProvider && $assignment->status === 'in_progress')
                <section class="provider-panel"><h2>Share progress</h2><form class="task-progress-update-form" method="post" action="{{ route('provider.task-progress.update', $assignment->id) }}">@csrf<input type="hidden" name="version" value="{{ $assignment->progress_version }}"><label for="progress-note">Progress description</label><textarea id="progress-note" name="note" rows="5" minlength="10" maxlength="5000" required aria-describedby="progress-help">{{ request()->old('form_action') === 'update' && is_string(old('note')) ? old('note') : '' }}</textarea><input type="hidden" name="form_action" value="update"><p id="progress-help">Describe the work so far (10–5,000 characters).</p><button class="button button-primary" type="submit">Save Progress Update</button></form></section>
                <section class="provider-panel task-progress-completion"><h2>Submit completion</h2><p>Review the activity above for assignment #{{ $assignment->id }}. Your customer will confirm the finished work.</p><form method="post" action="{{ route('provider.task-progress.completion', $assignment->id) }}" data-progress-confirm="Submit this work for customer review?">@csrf<input type="hidden" name="version" value="{{ $assignment->progress_version }}"><input type="hidden" name="form_action" value="completion"><label for="completion-note">Completion notes</label><textarea id="completion-note" name="note" rows="5" minlength="10" maxlength="5000" required>{{ request()->old('form_action') === 'completion' && is_string(old('note')) ? old('note') : '' }}</textarea><button class="button button-primary" type="submit">Submit Completion</button></form></section>
            @elseif($assignment->status === 'completion_submitted')
                @php($submission = $assignment->statusHistory->last(fn ($event) => $event->action === 'completion_submitted'))
                <section class="provider-panel task-progress-completion"><h2>{{ $isProvider ? 'Awaiting customer confirmation' : 'Review completion' }}</h2><p class="task-progress-note">{{ $submission?->note }}</p>
                    @if($isProvider)<p>Completion submitted. Awaiting customer confirmation.</p>
                    @else
                        <form method="post" action="{{ route('customer.task-progress.confirm', $assignment->id) }}" data-progress-confirm="Confirm that the submitted work is complete?">@csrf<input type="hidden" name="version" value="{{ $assignment->progress_version }}"><button class="button button-primary" type="submit">Confirm Completion</button></form>
                    @endif
                </section>
                @unless($isProvider)<section class="provider-panel task-progress-confirmation"><h2>Request correction</h2><form method="post" action="{{ route('customer.task-progress.revision', $assignment->id) }}">@csrf<input type="hidden" name="version" value="{{ $assignment->progress_version }}"><label for="revision-note">What needs correcting?</label><textarea id="revision-note" name="note" rows="5" minlength="10" maxlength="5000" required>{{ is_string(old('note')) ? old('note') : '' }}</textarea><p>Explain the correction needed (10–5,000 characters).</p><button class="button button-outline" type="submit">Request Correction</button></form></section>@endunless
            @else
                <section class="provider-panel"><h2>{{ $assignment->state_label }}</h2><p>Follow updates in the activity timeline. Completion review becomes available after your provider submits their work.</p></section>
            @endif
        </aside>
    </div>
</div>
@if(auth()->user()->account_type==='provider') @include('features.provider-commission.assignment-status') @endif
@if(auth()->user()->account_type==='customer') @include('features.payments.pay-now') @endif
@endsection
