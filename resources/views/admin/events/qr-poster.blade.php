<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $type === 'register' ? 'Register' : 'Check in' }}: {{ $event->title }}</title>
<style>
    @page { size: A4 portrait; margin: 16mm; }
    body { font-family: Arial, Helvetica, sans-serif; color: #1f2937; text-align: center; margin: 0; }
    .poster { max-width: 720px; margin: 0 auto; padding: 24px; }
    .brand { color: #800000; font-weight: bold; letter-spacing: .08em; text-transform: uppercase; font-size: 14px; }
    h1 { font-size: 34px; margin: 18px 0 6px; }
    .when { font-size: 18px; color: #4b5563; margin: 0 0 24px; }
    .call { display: inline-block; background: #800000; color: #fff; font-size: 26px; font-weight: bold; padding: 10px 28px; border-radius: 12px; }
    .qr svg { width: 360px; height: 360px; margin: 26px auto 14px; display: block; }
    .steps { font-size: 17px; line-height: 1.5; color: #374151; }
    .url { font-size: 12px; color: #6b7280; word-break: break-all; margin-top: 18px; }
    .actions { margin: 16px; }
    @media print { .actions { display: none; } }
</style>
</head>
<body>
<div class="actions"><button onclick="window.print()">Print</button></div>
<div class="poster">
    <div class="brand">{{ config('app.name', 'ElevateHer360') }}</div>
    <h1>{{ $event->title }}</h1>
    <p class="when">{{ $event->starts_at->format('l, d F Y · H:i') }}@if($event->venue) · {{ $event->venue }}@endif</p>
    <div class="call">{{ $type === 'register' ? 'Scan to register' : 'Scan to check in' }}</div>
    <div class="qr">{!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(360)->margin(1)->errorCorrection('M')->generate($url) !!}</div>
    <p class="steps">
        @if($type === 'register')
            Open your phone camera, point it at the code and fill in your details.<br>No account needed.
        @else
            Open your phone camera, point it at the code and enter the email or phone number you registered with.
        @endif
    </p>
    <p class="url">{{ $url }}</p>
</div>
</body>
</html>
