@extends($workspaceLayout)
@section('title', 'My Disputes')
@section('content')
<div class="management-member-content dispute-workspace">
    <h1>My Disputes</h1>
    <p>Service-related complaints involving your bookings or accepted assignments. Open a case from the relevant booking or assignment details.</p>
    <p>For account/task concerns, use <a href="{{ route('reports.index') }}">My reports</a>.</p>
    @include('components.form-errors')
    <form class="management-form dispute-filter" method="get" action="{{ route('disputes.index') }}">
        <label>Reference or subject<input name="q" maxlength="100" value="{{ request('q') }}"></label>
        <label>Status<select name="status"><option value="">All cases</option>@foreach($statuses as $state)<option value="{{ $state }}" @selected(request('status') === $state)>{{ ucfirst(str_replace('_', ' ', $state)) }}</option>@endforeach</select></label>
        <button class="admin-button" type="submit">Apply filters</button><a href="{{ route('disputes.index') }}">Reset</a>
    </form>
    @forelse($disputes as $case)
    <article class="admin-panel"><span class="management-badge {{ $case->status }}">{{ ucfirst(str_replace('_', ' ', $case->status)) }}</span>
        <h2><a href="{{ route('disputes.show', $case->id) }}">{{ $case->subject }}</a></h2><p class="dispute-reference">{{ $case->reference }}</p>
        <p>{{ $case->booking?->service_name ?? $case->assignment?->post?->title }} · {{ \App\Models\Dispute::CATEGORIES[$case->category] }}</p>
        <p>Submitted {{ $case->submitted_at->format('d M Y, H:i') }} · Last activity {{ $case->updated_at->format('d M Y, H:i') }}</p>
    </article>
    @empty <p class="admin-panel">No service disputes match these filters.</p> @endforelse
    @include('features.admin-dashboard.pagination', ['paginator' => $disputes])
</div>
@endsection
