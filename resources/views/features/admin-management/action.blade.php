<details class="management-action">
    <summary>{{ $label }}</summary>
    <form method="post" action="{{ $action }}" class="management-form" data-management-form>
        @csrf
        @if(($method ?? 'post') !== 'post') @method($method) @endif
        <input type="hidden" name="expected_status" value="{{ $state }}">
        <p>{{ $explanation }}</p>
        <label>Reason <textarea name="reason" minlength="10" maxlength="1000" required rows="3">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea></label>
        <label class="management-confirm"><input type="checkbox" name="confirmed" value="1" required> I confirm this decision and its effect.</label>
        <button type="submit" class="admin-button">{{ $label }}</button>
    </form>
</details>
