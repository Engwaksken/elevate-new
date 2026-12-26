{{-- Write or edit a message. Expects $message (or null), $modalId, $tab (the kind) and $holidayNames. --}}
@php
    $failed = $errors->any() && old('_greeting') === $modalId;
    $val = fn (string $key, $saved = null) => $failed ? old($key) : $saved;
@endphp
<div class="eh-modal" id="{{ $modalId }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="{{ $modalId }}-title" @if($failed) data-modal-autoopen @endif><div class="eh-modal-dialog eh-modal-lg">
    <div class="eh-modal-header"><div><h2 id="{{ $modalId }}-title">{{ $message ? 'Edit message' : 'Write a message' }}</h2><p>{{ \App\Models\GreetingMessage::KINDS[$tab] }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ $message ? route('admin.greetings.update', $message) : route('admin.greetings.store') }}">@csrf @if($message) @method('PUT') @endif
        <input type="hidden" name="_greeting" value="{{ $modalId }}"><input type="hidden" name="kind" value="{{ $tab }}">
        <div class="eh-modal-body">
        @if($failed)<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <div class="modal-grid">
            <div class="form-group"><label for="{{ $modalId }}-audience">Who gets it *</label><select id="{{ $modalId }}-audience" name="audience" required>@foreach(\App\Models\GreetingMessage::AUDIENCES as $key => $label)<option value="{{ $key }}" @selected($val('audience', $message?->audience) === $key)>{{ $label }}</option>@endforeach</select></div>
            @if($tab === 'holiday')
            <div class="form-group"><label for="{{ $modalId }}-holiday">Holiday</label><select id="{{ $modalId }}-holiday" name="holiday"><option value="">Any public holiday</option>@foreach($holidayNames as $name)<option value="{{ $name }}" @selected($val('holiday', $message?->holiday) === $name)>{{ $name }}</option>@endforeach</select></div>
            @elseif($tab === 'special')
            <div class="form-group"><label for="{{ $modalId }}-date">Date to send *</label><input id="{{ $modalId }}-date" type="date" name="send_on" required value="{{ $val('send_on', $message?->send_on?->format('Y-m-d')) }}"></div>
            @endif
            <div class="form-group full"><label for="{{ $modalId }}-subject">Title *</label><input id="{{ $modalId }}-subject" name="title" maxlength="150" required value="{{ $val('title', $message?->title) }}"></div>
            <div class="form-group full"><label for="{{ $modalId }}-body">Message *</label><textarea id="{{ $modalId }}-body" name="body" rows="5" maxlength="2000" required>{{ $val('body', $message?->body) }}</textarea>
                <small class="form-hint">These are filled in for each person: @foreach(\App\Models\GreetingMessage::PLACEHOLDERS as $code => $meaning)<code>{{ $code }}</code> {{ $meaning }}{{ $loop->last ? '.' : ', ' }}@endforeach</small></div>
            <div class="form-group full">
                <label class="permission-check"><input type="checkbox" name="send_email" value="1" @checked($val('send_email', $message?->send_email))> <span>Send by email too</span></label>
                <small class="form-hint" style="display:block;margin:4px 0 12px">Emailing everyone on the same day can reach your mail host's daily limit.</small>
                <label class="permission-check"><input type="checkbox" name="is_active" value="1" @checked($val('is_active', $message ? $message->is_active : true))> <span>On: send this message automatically</span></label>
            </div>
        </div></div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save</button></div>
    </form>
</div></div>
