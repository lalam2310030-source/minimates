@extends($workspaceLayout)
@section('title', 'Open a service dispute')
@section('content')
<div class="management-member-content dispute-workspace">
    <a href="{{ route('disputes.index') }}">&larr; My Disputes</a>
    <h1>Open a service dispute</h1>
    @include('components.form-errors')
    <section class="admin-panel"><h2>{{ $context['label'] }}</h2>
        <p>{{ $context['respondent_id'] ? 'The other assigned party can read your complaint, shared responses and evidence.' : 'This booking has no authenticated assigned provider. Your complaint is directed to platform administration.' }}</p>
        <p>Explain the service issue clearly. Avoid identity documents, passwords and financial credentials. A case does not change the original service record or execute a refund.</p>
        <form class="management-form" method="post" action="{{ route('disputes.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="service_type" value="{{ $data['service_type'] }}"><input type="hidden" name="service_id" value="{{ $data['service_id'] }}">
            <label>Category<select name="category" required><option value="">Choose a service concern</option>@foreach(\App\Models\Dispute::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Subject<input name="subject" required minlength="10" maxlength="150" value="{{ is_string(old('subject')) ? old('subject') : '' }}"></label>
            <label>Describe the issue<textarea name="description" required minlength="30" maxlength="5000" rows="7">{{ is_string(old('description')) ? old('description') : '' }}</textarea></label>
            <label>Optional evidence (PDF, JPEG or PNG, up to 4 MB)<input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png"></label>
            <button type="submit" class="admin-button">Submit service case</button>
        </form>
    </section>
</div>
@endsection
