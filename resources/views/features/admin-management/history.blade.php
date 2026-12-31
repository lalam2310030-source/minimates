<section class="admin-panel">
    <div class="admin-panel-heading"><h2>{{ $historyTitle ?? 'Administrative history' }}</h2></div>
    <ol class="admin-timeline">
        @forelse($logs as $log)
        <li><strong>{{ str_replace('_', ' ', $log->action) }}</strong>
            <span>{{ $log->metadata['previous_state'] ?? 'Unavailable' }} &rarr; {{ $log->metadata['new_state'] ?? 'Unavailable' }}</span>
            <small>{{ $log->admin?->name }} · {{ $log->created_at->format('d M Y, H:i') }}</small>
            <p class="admin-prose">{{ $log->metadata['reason'] ?? 'No reason recorded.' }}</p>
        </li>
        @empty <li class="admin-empty">No administrative changes recorded.</li> @endforelse
    </ol>
    @include('features.admin-dashboard.pagination', ['paginator' => $logs, 'label' => $historyTitle ?? 'Administrative history pages'])
</section>
