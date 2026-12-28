{{-- Expects $change, $decide, $mine. --}}
@if($decide)
<form method="POST" action="{{ route('admin.planning.changes.decide', $change) }}" class="pl-decide">@csrf<input name="decision_comment" maxlength="2000" placeholder="Comment (required when declining)" aria-label="Comment"><button name="decision" value="decline" class="btn btn-outline btn-sm">Decline</button><button name="decision" value="approve" class="btn btn-primary btn-sm"><i class="fas fa-check" aria-hidden="true"></i> Approve change</button></form>
@elseif($mine)
<form method="POST" action="{{ route('admin.planning.changes.withdraw', $change) }}">@csrf<button class="btn btn-outline btn-sm">Withdraw</button></form>
@endif
