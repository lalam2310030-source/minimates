@extends('layouts.customer')
@section('title', 'Review provider')
@section('content')
<div class="customer-content provider-content">
    <section class="provider-welcome"><div><span class="eyebrow">VERIFIED COMPLETED TASK</span><h1>Review {{ $task->provider->name }}</h1><p>{{ $task->post->title }}</p></div></section>
    @if($errors->any())<div class="notice" role="alert">{{ $errors->first() }}</div>@endif
    <form class="provider-panel" method="post" action="{{ route('reviews.store', $task->id) }}">@csrf
        <label>Rating
            <select name="rating" required aria-describedby="rating-help"><option value="">Choose 1 to 5 stars</option>@foreach(range(5,1) as $rating)<option value="{{ $rating }}" @selected((string)old('rating') === (string)$rating)>{{ $rating }} {{ $rating === 1 ? 'star' : 'stars' }}</option>@endforeach</select>
        </label><p id="rating-help">1 is lowest and 5 is highest.</p>
        <label>Your comment<textarea name="comment" required minlength="3" maxlength="2000" rows="5">{{ old('comment') }}</textarea></label>
        <button class="button button-primary" type="submit">Submit review</button>
    </form>
</div>
@endsection
