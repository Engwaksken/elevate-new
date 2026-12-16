<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Signed policy: {{ $policy->title }}</title>
<style>
    @page { margin: 48px 52px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1d2939; line-height: 1.5; }
    h1 { font-size: 18px; color: #800000; margin: 0 0 14px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    td { padding: 6px 8px; border-bottom: 1px solid #eaecf0; vertical-align: top; }
    td:first-child { width: 150px; color: #667085; }
    .signature { height: 70px; max-width: 260px; }
    .hash { font-family: DejaVu Sans Mono, monospace; font-size: 8px; word-break: break-all; }
</style>
</head>
<body>
    <h1>Policy declaration</h1>
    <table>
        <tr><td>Policy</td><td><strong>{{ $policy->title }}</strong></td></tr>
        @if($policy->version)<tr><td>Version</td><td>{{ $policy->version }}</td></tr>@endif
        @if($policy->effective_date)<tr><td>Effective date</td><td>{{ $policy->effective_date->format('d M Y') }}</td></tr>@endif
        @if($policy->file_name)<tr><td>Document</td><td>{{ $policy->file_name }}</td></tr>@endif
        @if($fingerprint)<tr><td>Document fingerprint</td><td class="hash">SHA-256 {{ $fingerprint }}</td></tr>@endif
        <tr><td>Staff member</td><td>{{ $user->name }} ({{ $user->email }})</td></tr>
    </table>

    <p>I confirm that I have read and understood this policy and agree to comply with it.</p>

    <img class="signature" src="{{ $signature }}" alt="Signature">
    <table>
        <tr><td>Signed by</td><td>{{ $user->name }}</td></tr>
        <tr><td>Signed on</td><td>{{ $signedAt->format('d M Y, H:i T') }}</td></tr>
        <tr><td>IP address</td><td>{{ $ip }}</td></tr>
    </table>
</body>
</html>
