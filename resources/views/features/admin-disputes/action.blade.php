<details class="management-action"><summary>{{ $label }}</summary>
    <form class="management-form" method="post" action="{{ route('admin.disputes.'.$action, $dispute->id) }}" data-management-form>@csrf
        <input type="hidden" name="expected_version" value="{{ $dispute->version }}">
        <label>{{ $action === 'note' ? 'Private investigation note' : 'Reason shared with the case parties' }}<textarea name="reason" required rows="4" minlength="20" maxlength="3000">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea></label>
        @if(in_array($action, ['resolve', 'dismiss'], true))<label>Recorded outcome<select name="outcome" required><option value="">Choose an outcome</option>@foreach(\App\Models\Dispute::OUTCOMES as $value => $text)<option value="{{ $value }}" @selected(old('outcome') === $value)>{{ $text }}</option>@endforeach</select></label><p>No financial or original task action is executed by recording this decision.</p>@endif
        @if($action === 'request-response')<label>Request a response from<select name="response_party" required><option value="complainant">Complainant · {{ $dispute->complainant->name }}</option>@if($dispute->respondent)<option value="respondent">Respondent · {{ $dispute->respondent->name }}</option>@endif</select></label>@endif
        @if($action !== 'note')<label>Case priority<select name="priority">@foreach(['normal', 'high', 'urgent'] as $value)<option value="{{ $value }}" @selected($dispute->priority === $value)>{{ ucfirst($value) }}</option>@endforeach</select></label>@endif
        <label class="management-confirm"><input type="checkbox" name="confirmed" value="1" required> I confirm this case action and its recorded reason.</label><button type="submit" class="admin-button">{{ $label }}</button>
    </form>
</details>
