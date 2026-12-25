<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Provider reviews | MiniMates</title>
    @include('components.assets', ['feature' => $feature])
</head>
<body>
<main>
    <a href="{{ route('home') }}">MiniMates home</a>
<div class="customer-content provider-content">
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    <section class="provider-welcome"><div><span class="eyebrow">VERIFIED CUSTOMER FEEDBACK</span><h1>Provider reviews</h1><p>{{ $reviews->total() }} {{ Str::plural('review', $reviews->total()) }} · {{ $reviews->total() ? number_format($average, 1).' out of 5 average' : 'No reviews yet' }}</p></div></section>
    @forelse($reviews as $review)<article class="provider-panel"><h2>{{ $review->rating }} / 5 stars</h2><p>{{ $review->comment }}</p><p>Verified completed task · {{ $review->created_at->format('d M Y') }}</p></article>@empty<div class="provider-panel"><h2>No reviews yet</h2><p>Reviews from completed tasks will appear here.</p></div>@endforelse
    {{ $reviews->links() }}
</div>
</main>
</body>
</html>
