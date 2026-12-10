<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Signature certificate {{ $signatureRequest->reference }}</title>
<style>
    @page { margin: 32px 36px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1d2939; }
    h1 { font-size: 18px; color: #800000; margin: 0 0 2px; }
    h2 { font-size: 12px; margin: 18px 0 6px; color: #172033; border-bottom: 1px solid #d0d5dd; padding-bottom: 3px; }
    .muted { color: #667085; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; vertical-align: top; padding: 5px 6px; border-bottom: 1px solid #eaecf0; }
    th { font-size: 9px; text-transform: uppercase; color: #475467; background: #f9fafb; }
    .sig { height: 36px; max-width: 140px; }
    .hash { font-family: DejaVu Sans Mono, monospace; font-size: 8px; word-break: break-all; }
    .status { font-weight: bold; }
    .summary td { border: 0; padding: 2px 6px 2px 0; }
</style>
</head>
<body>
    <h1>Signature certificate</h1>
    <div class="muted">ElevateHer360 e-signatures · generated {{ now()->format('d M Y, H:i T') }}</div>

    <h2>Document</h2>
    <table class="summary">
        <tr><td class="muted" width="130">Title</td><td>{{ $signatureRequest->title }}</td></tr>
        <tr><td class="muted">Reference</td><td>{{ $signatureRequest->reference }}</td></tr>
        <tr><td class="muted">File</td><td>{{ $signatureRequest->original_name }}</td></tr>
        <tr><td class="muted">Sent by</td><td>{{ $signatureRequest->sender?->name }} ({{ $signatureRequest->sender?->email }})</td></tr>
        <tr><td class="muted">Created</td><td>{{ $signatureRequest->created_at?->format('d M Y, H:i T') }}</td></tr>
        <tr><td class="muted">Status</td><td class="status">{{ $signatureRequest->statusLabel() }}@if($signatureRequest->completed_at) on {{ $signatureRequest->completed_at->format('d M Y, H:i T') }}@endif</td></tr>
        <tr><td class="muted">Original fingerprint</td><td class="hash">SHA-256 {{ $signatureRequest->original_hash }}</td></tr>
        <tr><td class="muted">Current fingerprint</td><td class="hash">SHA-256 {{ $signatureRequest->current_hash }} (version {{ $signatureRequest->current_version }})</td></tr>
    </table>

    <h2>Signers</h2>
    <table>
        <thead><tr><th>#</th><th>Name</th><th>Role</th><th>Status</th><th>Signature</th><th>When and where</th></tr></thead>
        <tbody>
        @foreach($signatureRequest->recipients as $recipient)
            <tr>
                <td>{{ $recipient->position }}</td>
                <td>{{ $recipient->user?->name }}<br><span class="muted">{{ $recipient->user?->email }}</span></td>
                <td>{{ $recipient->roleLabel() }}</td>
                <td class="status">{{ $recipient->statusLabel() }}@if($recipient->comment)<br><span class="muted">“{{ $recipient->comment }}”</span>@endif</td>
                <td>@if(isset($signatures[$recipient->id]))<img class="sig" src="{{ $signatures[$recipient->id] }}" alt="">@endif</td>
                <td>
                    @if($recipient->acted_at){{ $recipient->acted_at->format('d M Y, H:i T') }}<br>@endif
                    @if($recipient->ip_address)<span class="muted">IP {{ $recipient->ip_address }}</span><br>@endif
                    @if($recipient->signed_version)<span class="muted">Produced version {{ $recipient->signed_version }}</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>Versions</h2>
    <table>
        <thead><tr><th>Version</th><th>Created</th><th>Size</th><th>SHA-256 fingerprint</th></tr></thead>
        <tbody>
        @foreach($signatureRequest->versions as $version)
            <tr>
                <td>{{ $version->version }}{{ $version->version === 1 ? ' (original)' : '' }}</td>
                <td>{{ $version->created_at?->format('d M Y, H:i T') }}</td>
                <td>{{ number_format($version->size / 1024, 1) }} KB</td>
                <td class="hash">{{ $version->hash }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>Activity</h2>
    <table>
        <thead><tr><th>When</th><th>Who</th><th>What</th><th>IP address</th></tr></thead>
        <tbody>
        @foreach($signatureRequest->events as $event)
            <tr>
                <td>{{ $event->created_at?->format('d M Y, H:i:s T') }}</td>
                <td>{{ $event->user?->name ?? 'System' }}</td>
                <td>{{ $event->description }}</td>
                <td>{{ $event->ip_address }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <p class="muted" style="margin-top:16px">To check a copy of the signed document, compare its SHA-256 fingerprint with the current fingerprint above. Any change to the file gives a different fingerprint.</p>
</body>
</html>
