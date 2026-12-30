{{--
    Certificates tab of the event page: template, assigned staff, sending to
    attendees and delivery / download statistics.
--}}
@php $s = $certificateStats; @endphp
@if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
<div class="admin-stats-grid compact">
    <div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-user-check"></i></span><div><small>Attended</small><strong>{{ $s['attended'] }}</strong></div></div>
    <div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-award"></i></span><div><small>Certificates issued</small><strong>{{ $s['issued'] }}</strong></div></div>
    <div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-envelope-circle-check"></i></span><div><small>Emailed</small><strong>{{ $s['emailed'] }}</strong>@if($s['failed'] || $s['no_email'])<small style="display:block;color:#b42318">{{ $s['failed'] }} failed · {{ $s['no_email'] }} no email</small>@endif</div></div>
    <div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-download"></i></span><div><small>Downloaded</small><strong>{{ $s['downloaded'] }} <small>({{ number_format($s['download_rate'], 1) }}%)</small></strong><small style="display:block">{{ $s['downloads'] }} {{ \Illuminate\Support\Str::plural('download', $s['downloads']) }} in total</small></div></div>
</div>

<div class="event-ops-grid">
<section class="admin-panel">
    <div class="admin-panel-head"><div><h2>Certificate template</h2><p>Upload the certificate design (PNG, JPG or WEBP). The attendee's name, event title, dates and certificate code are printed on it.</p></div></div>
    @if($eventTemplate)
        <p><i class="fas fa-image"></i> <strong>{{ $eventTemplate->name }}</strong> · {{ ucfirst($eventTemplate->orientation) }} · uploaded {{ $eventTemplate->created_at?->format('d M Y') }}</p>
    @elseif($certificateTemplate)
        <p class="form-hint">No template for this event alone: "{{ $certificateTemplate->name }}" is used, the design for {{ $certificateTemplate->scopeLabel() }}.</p>
    @else
        <p class="form-hint">No template uploaded: a plain bordered certificate is used.</p>
    @endif
    <div class="event-operation-actions" style="margin-bottom:14px">
        <a class="btn btn-outline btn-sm" href="{{ route('admin.events.certificates.preview', $event) }}" target="_blank" rel="noopener"><i class="fas fa-eye"></i> Preview certificate (PDF)</a>
        @if($eventTemplate && $isEventAdmin && Route::has('admin.elearning.certificates.templates.design'))
            <a class="btn btn-outline btn-sm" href="{{ route('admin.elearning.certificates.templates.design', $eventTemplate) }}"><i class="fas fa-up-down-left-right"></i> Adjust text positions</a>
        @endif
        @if($eventTemplate)
            <form method="POST" action="{{ route('admin.events.certificates.template.destroy', [$event, $eventTemplate]) }}" onsubmit="return confirm('Remove this certificate template?')">@csrf @method('DELETE')<button class="btn btn-outline btn-sm" style="color:#b42318"><i class="fas fa-trash"></i> Remove template</button></form>
        @endif
    </div>
    <form method="POST" action="{{ route('admin.events.certificates.template.store', $event) }}" enctype="multipart/form-data">@csrf
        <div class="modal-grid">
            <div class="form-group"><label for="cert-template-file">{{ $eventTemplate ? 'Replace template' : 'Template image' }} *</label><input id="cert-template-file" type="file" name="background" accept=".png,.jpg,.jpeg,.webp" required><small class="form-hint">Max 10 MB. Leave space for the name in the middle.</small></div>
            <div class="form-group"><label for="cert-template-orientation">Orientation</label><select id="cert-template-orientation" name="orientation"><option value="landscape">Landscape</option><option value="portrait">Portrait</option></select></div>
            <div class="form-group full"><label for="cert-template-name">Name (optional)</label><input id="cert-template-name" name="name" maxlength="190" placeholder="{{ $event->title }} certificate"></div>
        </div>
        <div class="eh-form-actions"><button class="btn btn-primary"><i class="fas fa-upload"></i> Upload template</button></div>
    </form>
</section>

<section class="admin-panel">
    <div class="admin-panel-head"><div><h2>Who manages certificates</h2><p>Administrators, the event's creator ({{ $event->creator?->name ?? 'unknown' }}) and the staff assigned here can upload the template and send certificates.</p></div></div>
    @if($isEventAdmin)
        <form method="POST" action="{{ route('admin.events.certificates.staff', $event) }}">@csrf @method('PUT')
            <div class="form-group full"><label for="cert-staff">Assigned staff</label>
                <select id="cert-staff" name="staff_ids[]" multiple size="8">
                    @foreach($staffOptions as $staff)<option value="{{ $staff->id }}" @selected($event->staff->contains('id', $staff->id))>{{ $staff->name }} ({{ $staff->email }})</option>@endforeach
                </select>
                <small class="form-hint">Hold Ctrl (Cmd on Mac) to choose several people.</small>
            </div>
            <div class="eh-form-actions"><button class="btn btn-primary">Save assigned staff</button></div>
        </form>
    @else
        <p>{{ $event->staff->pluck('name')->join(', ') ?: 'No staff assigned yet.' }}</p>
    @endif
</section>
</div>

<section class="admin-panel">
    <div class="admin-panel-head">
        <div><h2>Send certificates to attendees</h2><p>Each attendee (present or late) gets an email with their certificate attached as a PDF and a download link, plus an in-app notice. It also appears under My Certificates.</p></div>
        <div class="event-operation-actions">
            <x-export-buttons :formats="[]"><a href="{{ route('admin.events.certificates.export', [$event, 'export' => 'csv']) }}"><i class="fas fa-file-csv"></i> Export CSV</a></x-export-buttons>
            <form method="POST" action="{{ route('admin.events.certificates.send', $event) }}" onsubmit="return confirm('Send certificates to the {{ $s['pending'] }} attendee(s) who have not received one?')">@csrf<input type="hidden" name="mode" value="unsent"><button class="btn btn-primary btn-sm" @disabled($s['pending'] === 0)><i class="fas fa-paper-plane"></i> Send to all not yet sent ({{ $s['pending'] }})</button></form>
        </div>
    </div>
    @if($certificateAttendees->isEmpty())
        <p class="form-hint">No one has been marked present or late yet. Record attendance first.</p>
    @else
        <form method="POST" action="{{ route('admin.events.certificates.send', $event) }}" id="certificate-send-form">@csrf<input type="hidden" name="mode" value="selected"></form>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr>
            <th style="width:34px"><input type="checkbox" data-cert-all aria-label="Select every attendee"></th><th>Attendee</th><th>Attendance</th><th>Certificate</th><th>Email</th><th>Downloads</th>
        </tr></thead><tbody>
        @foreach($certificateAttendees as $row)
            @php $cert = $row['certificate']; @endphp
            <tr>
                <td><input type="checkbox" name="user_ids[]" value="{{ $row['user']->id }}" form="certificate-send-form" data-cert-row aria-label="Select {{ $row['user']->name }}"></td>
                <td>{{ $row['user']->name }}<br><small>{{ $row['user']->email ?: 'No email address' }}</small></td>
                <td>{{ ucfirst((string) $row['attendance']->attendance_status) }}</td>
                <td>@if($cert)<span class="status-chip published">Issued</span><br><small>{{ $cert->issued_at?->format('d M Y') }}</small>@else<span class="status-chip">Not issued</span>@endif</td>
                <td>
                    @if($cert?->sent_at)
                        @if($cert->email_status === 'sent')<span class="status-chip published">Sent</span>@elseif($cert->email_status === 'failed')<span class="status-chip" style="color:#b42318" title="{{ $cert->email_error }}">Failed</span>@else<span class="status-chip">In-app only</span>@endif
                        <br><small>{{ $cert->sent_at->format('d M Y H:i') }}@if($cert->send_count > 1) · sent {{ $cert->send_count }}×@endif</small>
                    @else - @endif
                </td>
                <td>@if($cert && $cert->download_count > 0){{ $cert->download_count }}<br><small>Last {{ $cert->last_downloaded_at?->format('d M Y H:i') }}</small>@else 0 @endif</td>
            </tr>
        @endforeach
        </tbody></table></div>
        <div class="eh-form-actions"><button class="btn btn-primary" form="certificate-send-form" data-cert-send disabled><i class="fas fa-paper-plane"></i> Send / resend to <span data-cert-count>0</span> selected</button></div>
    @endif
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const rows = [...document.querySelectorAll('[data-cert-row]')];
    const all = document.querySelector('[data-cert-all]');
    const send = document.querySelector('[data-cert-send]');
    const sync = () => {
        const n = rows.filter((r) => r.checked).length;
        document.querySelectorAll('[data-cert-count]').forEach((el) => { el.textContent = n; });
        if (send) send.disabled = n === 0;
        if (all) { all.checked = n > 0 && n === rows.length; all.indeterminate = n > 0 && n < rows.length; }
    };
    rows.forEach((r) => r.addEventListener('change', sync));
    all?.addEventListener('change', () => { rows.forEach((r) => { r.checked = all.checked; }); sync(); });
    sync();
});
</script>
