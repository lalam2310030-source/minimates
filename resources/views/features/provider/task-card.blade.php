<article class="provider-task-card">
    <div class="provider-card-top"><span class="provider-tag">{{ $categories[$task->category] ?? $task->category }}</span><span class="provider-open">Open</span></div>
    <h3><a href="{{ route('provider.tasks.show', $task->id) }}">{{ $task->title }}</a></h3>
    <p class="provider-excerpt">{{ Illuminate\Support\Str::limit($task->description, 145) }}</p>
    <dl class="provider-task-meta"><div><dt>Location</dt><dd>{{ $task->public_service_area ?? $task->location }}</dd></div><div><dt>Preferred date</dt><dd>{{ $task->preferred_date->format('d M Y') }}</dd></div></dl>
    <div class="provider-card-bottom"><div><small>Customer budget</small><strong>BDT {{ number_format($task->budget_min, 2) }}–{{ number_format($task->budget_max, 2) }}</strong></div><a class="provider-detail-link" href="{{ route('provider.tasks.show', $task->id) }}" aria-label="View task: {{ $task->title }}">View task ↗</a></div>
    <small class="provider-deadline">Bidding closes {{ $task->bidding_deadline->format('d M Y, g:i a') }} (Bangladesh)</small>
</article>
