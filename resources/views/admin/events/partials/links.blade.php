{{--
    The event's shared registration and check-in links with QR codes.
    $only = 'register' | 'checkin' limits it to one link (Check-in tab).
--}}
@php
    $links = collect([
        'register' => ['Registration link', 'Share it or print the QR code on flyers. Anyone with it can register, with or without an account.', $registrationUrl, 'fa-user-plus'],
        'checkin' => ['Check-in link', 'Display the QR code at the venue. Attendees scan it to record attendance (opens 3 hours before the start).', $checkinUrl, 'fa-user-check'],
    ])->only(isset($only) ? [$only] : ['register', 'checkin']);
@endphp
<div class="event-ops-grid">
@foreach($links as $type => [$title, $hint, $url, $icon])
<section class="admin-panel">
    <div class="admin-panel-head"><div><h2><i class="fas {{ $icon }}"></i> {{ $title }}</h2><p>{{ $hint }}</p></div></div>
    <div class="event-qr-wrap"><div class="event-qr">{!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(190)->margin(1)->errorCorrection('M')->generate($url) !!}</div></div>
    <div class="form-group full">
        <label for="event-link-{{ $type }}{{ isset($only) ? '-tab' : '' }}">Link</label>
        <div style="display:flex;gap:8px">
            <input id="event-link-{{ $type }}{{ isset($only) ? '-tab' : '' }}" value="{{ $url }}" readonly onclick="this.select()" style="flex:1">
            <button type="button" class="btn btn-outline btn-sm" data-copy-link="event-link-{{ $type }}{{ isset($only) ? '-tab' : '' }}"><i class="fas fa-copy"></i> Copy</button>
        </div>
    </div>
    <div class="event-operation-actions">
        <a class="btn btn-outline btn-sm" href="{{ route('admin.events.qr', [$event, $type]) }}"><i class="fas fa-download"></i> Download QR (SVG)</a>
        <a class="btn btn-outline btn-sm" href="{{ route('admin.events.qr-poster', [$event, $type]) }}" target="_blank" rel="noopener"><i class="fas fa-print"></i> Print poster</a>
        <a class="btn btn-outline btn-sm" href="{{ $url }}" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square"></i> Open</a>
        @if($canManageLinks)
            <form method="POST" action="{{ route('admin.events.links.regenerate', $event) }}" onsubmit="return confirm('Create a new {{ strtolower($title) }}? The current link and any printed QR codes will stop working.')">@csrf<input type="hidden" name="type" value="{{ $type }}"><button class="btn btn-outline btn-sm"><i class="fas fa-rotate"></i> New link</button></form>
        @endif
    </div>
</section>
@endforeach
</div>
@once
<script>
document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-copy-link]');
    if (!btn) return;
    const input = document.getElementById(btn.dataset.copyLink);
    const done = () => { const old = btn.innerHTML; btn.innerHTML = '<i class="fas fa-check"></i> Copied'; setTimeout(() => { btn.innerHTML = old; }, 1500); };
    if (navigator.clipboard) { navigator.clipboard.writeText(input.value).then(done, () => { input.select(); document.execCommand('copy'); done(); }); }
    else { input.select(); document.execCommand('copy'); done(); }
});
</script>
@endonce
