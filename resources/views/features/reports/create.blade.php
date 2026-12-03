@extends($workspaceLayout)
@section('title', 'Report a concern')
@section('content')
<div class="management-member-content">
    <h1>Report a concern</h1>
    @include('components.form-errors')
    <section class="admin-panel"><h2>{{ $target->name ?? $target->title }}</h2>
        <p>A report is an allegation for review. Submission does not automatically suspend an account or hide a task. Avoid passwords, financial details and unrelated personal information.</p>
        <form method="post" action="{{ route('reports.store') }}" class="management-form">
            @csrf
            <input type="hidden" name="target_type" value="{{ $data['target_type'] }}"><input type="hidden" name="target_id" value="{{ $data['target_id'] }}">
            <label>Reason<select name="reason" required><option value="">Select a reason</option>@foreach(\App\Models\Report::REASONS as $key => $label)<option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Describe what happened<textarea name="description" required minlength="20" maxlength="3000" rows="6">{{ is_string(old('description')) ? old('description') : '' }}</textarea></label>
            <button class="admin-button" type="submit">Submit report</button>
        </form>
    </section>
</div>
@endsection
