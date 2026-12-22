@if($assignment->canAcknowledge())
<form class="assignment-action" method="post" action="{{ route('provider.assignments.acknowledge', $assignment->id) }}" data-acknowledgement-form>
    @csrf
    <p>Acknowledgement confirms you have received and reviewed this assignment. Work progress and completion are managed separately.</p>
    <label class="assignment-confirm"><input type="checkbox" name="confirmed" value="1" required> I have received and reviewed this assignment.</label>
    <button class="button button-primary" type="submit">Acknowledge Assignment</button>
</form>
@endif
