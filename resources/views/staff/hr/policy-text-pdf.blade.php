<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $policy->title }}</title>
<style>
    @page { margin: 52px 56px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1d2939; line-height: 1.6; }
    h1 { font-size: 19px; color: #800000; margin: 0 0 4px; }
    .meta { color: #667085; margin: 0 0 18px; }
    .sign { margin-top: 40px; page-break-inside: avoid; }
    .sign table { width: 100%; border-collapse: collapse; }
    .sign td { padding: 56px 18px 0 0; width: 33%; }
    .sign div { border-top: 1px solid #667085; padding-top: 4px; color: #667085; font-size: 9px; }
</style>
</head>
<body>
    <h1>{{ $policy->title }}</h1>
    <p class="meta">{{ collect([$policy->category, $policy->version ? 'Version '.$policy->version : null, $policy->effective_date ? 'Effective '.$policy->effective_date->format('d M Y') : null])->filter()->join(' · ') }}</p>
    {!! nl2br(e($policy->body)) !!}
    @if($policy->requires_acknowledgement)
    <div class="sign">
        <p>I have read and understood this policy and agree to comply with it.</p>
        <table><tr><td><div>Signature</div></td><td><div>Name</div></td><td><div>Date</div></td></tr></table>
    </div>
    @endif
</body>
</html>
