{{-- Confidential discussion between Finance and the Executive Director. Shows nothing to anyone else. Expects $record. --}}
@if($record->discussableBy(auth()->user()))
@php $messages = $record->discussion()->with('parent')->get(); $readers = \App\Support\FinanceRoles::team([auth()->id(), $record->requesterId()]); @endphp
<section class="admin-panel" id="discussion" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Confidential discussion</h2><p>Only Finance and the Executive Director can read this. The requester cannot.</p></div></div>
    @foreach($messages as $message)
        <article style="border-left:3px solid {{ $message->needs_clarification ? '#b54708' : '#d0d5dd' }};padding:4px 12px;margin:0 0 12px">
            <strong>{{ $message->author_name }}</strong> <small class="admin-cell-hint" style="display:inline">{{ $message->created_at?->format('d M Y H:i') }}@if($message->parent) · reply to {{ $message->parent->author_name }}@endif</small>
            @if($message->needs_clarification)<span class="status-chip pending">Clarification requested</span>@endif
            <p style="margin:4px 0;white-space:pre-line">{{ $message->body }}</p>
            @if($message->mentions)<small class="admin-cell-hint">To {{ collect($message->mentions)->pluck('name')->implode(', ') }}</small>@endif
            @foreach($message->files ?? [] as $n => $file)<a href="{{ route('admin.authorizations.discussion.file', [$message, $n, 'preview' => 1]) }}" data-file-preview data-file-preview-title="{{ $file['name'] }}" target="_blank" rel="noopener" style="display:block"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $file['name'] }}</a>@endforeach
        </article>
    @endforeach
    <form method="POST" action="{{ route('admin.authorizations.discuss', [$record->authorizationKind(), $record->getKey()]) }}" enctype="multipart/form-data">@csrf
        <div class="modal-grid">
            <div class="form-group full"><label for="disc-body">Message</label><textarea id="disc-body" name="body" rows="3" required maxlength="5000">{{ old('body') }}</textarea></div>
            @if($messages->isNotEmpty())<div class="form-group"><label for="disc-parent">Reply to</label><select id="disc-parent" name="parent_id"><option value="">New message</option>@foreach($messages->reverse()->take(20) as $m)<option value="{{ $m->id }}">{{ $m->author_name }}, {{ $m->created_at?->format('d M H:i') }}</option>@endforeach</select></div>@endif
            <div class="form-group"><label for="disc-files">Files</label><input id="disc-files" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png"></div>
            @if($readers->isNotEmpty())<fieldset class="form-group full" style="border:0;padding:0;margin:0"><legend>Notify</legend>@foreach($readers as $reader)<label class="modal-check" style="display:inline-flex;margin-right:14px"><input type="checkbox" name="mentions[]" value="{{ $reader->id }}"> <span>{{ $reader->name }}</span></label>@endforeach<small class="form-hint">Tick nobody to notify everyone listed.</small></fieldset>@endif
            <label class="modal-check full"><input type="checkbox" name="needs_clarification" value="1"> <span>I need clarification before I decide</span></label>
        </div>
        <div class="auth-actions"><button class="btn btn-primary">Send message</button></div>
    </form>
</section>
@endif
