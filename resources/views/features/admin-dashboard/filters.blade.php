<form class="admin-filters" method="get" action="{{ url()->current() }}">
    <label class="admin-search">Search<input type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="{{ $placeholder ?? 'Search records' }}"></label>
    @if(!empty($statuses))<label>Status<select name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select></label>@endif
    @if(!empty($categories))<label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category }}" @selected(request('category') === $category)>{{ config('tasks.categories.'.$category, $category) }}</option>@endforeach</select></label>@endif
    <label>From<input type="date" name="from" value="{{ request('from') }}"></label><label>Through<input type="date" name="to" value="{{ request('to') }}"></label>
    @if($paymentMethods ?? false) @include('features.payments.method-filter') @endif
    @if($moderationFilter ?? false)<label>Visibility<select name="moderation"><option value="">All visibility</option>@foreach(['visible', 'hidden'] as $value)<option value="{{ $value }}" @selected(request('moderation') === $value)>{{ ucfirst($value) }}</option>@endforeach</select></label>@endif
    @if($targetTypes ?? false)<label>Target<select name="target_type"><option value="">All targets</option>@foreach(['user', 'task'] as $value)<option value="{{ $value }}" @selected(request('target_type') === $value)>{{ ucfirst($value) }}</option>@endforeach</select></label>@endif
    <label>Order<select name="sort"><option value="newest" @selected(request('sort') !== 'oldest')>Newest first</option><option value="oldest" @selected(request('sort') === 'oldest')>Oldest first</option></select></label>
    @if($priorityFilter ?? false)<label>Priority<select name="priority"><option value="">All priorities</option>@foreach(['normal', 'high', 'urgent'] as $value)<option value="{{ $value }}" @selected(request('priority') === $value)>{{ ucfirst($value) }}</option>@endforeach</select></label>@endif
    <button class="admin-button" type="submit">Apply filters</button><a class="admin-reset" href="{{ url()->current() }}">Reset</a>
</form>
