{{-- Expects $id, $what, $action, $locked, $note. --}}
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-h"><div class="eh-modal-dialog eh-modal-sm">
<form method="POST" action="{{ $action }}">@csrf @method('DELETE')
<div class="eh-modal-header"><div><h2 id="{{ $id }}-h">Remove?</h2><p>{{ $what }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
<div class="eh-modal-body"><p>{{ $note }}</p>@if($locked)@include('admin.planning._reason', ['prefix' => $id])@endif</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $locked ? 'Ask to remove' : 'Remove' }}</button></div>
</form></div></div>
