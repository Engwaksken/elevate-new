{{-- Messages inside a record dialog, which covers the ones at the top of the page.
     Their own class: the layout removes a second .alert with the same words. --}}
<style>.record-modal-message{margin:0 0 14px;padding:10px 14px;border-radius:9px;border:1px solid #abefc6;background:#ecfdf3;color:#067647;font-size:.85rem}.record-modal-message.is-error{border-color:#fecdca;background:#fef3f2;color:#b42318}</style>
@if(session('success'))<div class="record-modal-message" role="status">{{ session('success') }}</div>@endif
@if(session('error'))<div class="record-modal-message is-error" role="alert">{{ session('error') }}</div>@endif
@if($errors->any())<div class="record-modal-message is-error" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
