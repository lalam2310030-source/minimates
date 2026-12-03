@extends($workspaceLayout)
@section('title', 'Service case '.$dispute->reference)
@section('content')
<div class="management-member-content dispute-workspace">
    <a href="{{ route('disputes.index') }}">&larr; My Disputes</a><h1>Service case</h1>
    @if(session('status'))<p class="management-success" role="status">{{ session('status') }}</p>@endif
    @include('components.form-errors')
    @include('features.disputes.case')
    @can('respond', $dispute)
    <section class="admin-panel"><h2>Add a response</h2><p>Your response is shared with the other case party and administrators.</p>
        <form class="management-form" method="post" action="{{ route('disputes.responses.store', $dispute->id) }}">@csrf
            <input type="hidden" name="expected_version" value="{{ $dispute->version }}">
            <label>Response<textarea name="message" rows="5" minlength="10" maxlength="4000" required>{{ is_string(old('message')) ? old('message') : '' }}</textarea></label>
            <button type="submit" class="admin-button">Save response</button>
        </form>
    </section>
    @endcan
    @can('uploadEvidence', $dispute)
    <section class="admin-panel"><h2>Submit evidence</h2>
        <form class="management-form" method="post" enctype="multipart/form-data" action="{{ route('disputes.evidence.store', $dispute->id) }}">@csrf
            <input type="hidden" name="expected_version" value="{{ $dispute->version }}">
            <label>PDF, JPEG or PNG, up to 4 MB<input type="file" name="evidence" required accept=".pdf,.jpg,.jpeg,.png"></label><button type="submit" class="admin-button">Upload private evidence</button>
        </form>
    </section>
    @endcan
    @unless($dispute->acceptsContributions())<p>Responses and evidence are closed while a decision is pending or after the case ends.</p>@endunless
</div>
@endsection
