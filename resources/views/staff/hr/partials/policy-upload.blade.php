{{-- For policies signed on paper. Expects $policy, $statement and $heading. --}}
<form method="POST" action="{{ route('staff.hr.policies.sign', $policy) }}" enctype="multipart/form-data" class="admin-panel" style="margin:0" data-no-collapse>@csrf
    <input type="hidden" name="method" value="upload">
    <h2 style="margin-top:0;font-size:1.05rem">{{ $heading }}</h2>
    <p class="form-hint">Download the policy, sign it, then upload a scan or a clear photo.</p>
    <div class="form-group"><label for="signed-file">Signed copy *</label><input id="signed-file" type="file" name="signed_file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><small class="form-hint">PDF, Word, JPG or PNG, up to 20 MB.</small></div>
    <label class="modal-check" style="margin:12px 0"><input type="checkbox" name="confirm" value="1" required> <span>{{ $statement }}</span></label>
    <button class="btn btn-outline">Upload and send to HR</button>
</form>
