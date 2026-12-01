@if($bid->canWithdraw())
<form method="post" action="{{ route('provider.bids.withdraw', $bid->id) }}" class="proposal-withdraw" data-confirm="Withdraw this proposal? Its history will remain, and you cannot submit another proposal for this task.">
    @csrf @method('PATCH')
    <button type="submit" class="button button-outline proposal-withdraw-button">Withdraw Bid</button>
</form>
@endif
