<article class="provider-panel assignment-details"><span class="eyebrow">TASK #{{ $assignment->post_id }}</span><h2>{{ $assignment->post->title }}</h2>
    <p class="provider-description">{{ $assignment->post->description }}</p>
    <dl class="assignment-facts"><div><dt>Category</dt><dd>{{ config('tasks.categories.'.$assignment->post->category, $assignment->post->category) }}</dd></div><div><dt>Service area</dt><dd>{{ $assignment->post->location }}</dd></div><div><dt>Preferred service date</dt><dd>{{ $assignment->post->preferred_date->format('d M Y') }}</dd></div><div><dt>Customer budget</dt><dd>BDT {{ number_format($assignment->post->budget_min, 2) }} &ndash; {{ number_format($assignment->post->budget_max, 2) }}</dd></div></dl>
</article>
