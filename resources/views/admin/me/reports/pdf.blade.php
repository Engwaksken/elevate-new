<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{{ $report->title }}</title>
<style>
@page{margin:28px 32px}
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1d2939}
h1{font-size:18px;margin:0 0 4px;color:#7a0000}
h2{font-size:13px;margin:16px 0 4px;color:#7a0000;border-bottom:1px solid #e4e7ec;padding-bottom:3px}
h3{font-size:11px;margin:8px 0 2px}
p{margin:3px 0 6px;line-height:1.4}
.muted{color:#667085}
table{width:100%;border-collapse:collapse;margin-top:4px}
th{background:#f2f4f7;text-align:left;font-size:9px;text-transform:uppercase;padding:4px}
td{border-bottom:1px solid #eaecf0;padding:4px;vertical-align:top}
.cards td{border:1px solid #e4e7ec;width:25%;padding:6px}
.cards small{display:block;color:#667085;font-size:8px;text-transform:uppercase}
.cards strong{font-size:14px}
.story{border-left:3px solid #b42318;padding-left:8px;margin:8px 0;page-break-inside:avoid}
.quote{font-style:italic;background:#fef3f2;padding:4px 6px}
.narrative p{white-space:pre-line}
</style>
</head>
<body>
<p class="muted">{{ config('app.name', 'ElevateHer360') }} · Monitoring, Evaluation, Accountability & Learning</p>
<h1>{{ $report->title }}</h1>
<p class="muted">Period: {{ $report->period_start?->format('d M Y') }} – {{ $report->period_end?->format('d M Y') }} ·
    Figures taken {{ $report->generated_at?->format('d M Y H:i') }} ·
    {{ $report->isApproved() ? 'Approved by '.($report->approver?->name ?? '—').' on '.$report->approved_at?->format('d M Y') : 'Draft – not yet approved' }}</p>

@if(collect($report->narrative ?? [])->filter()->count())
    <div class="narrative">
    @foreach(\App\Models\MealReport::NARRATIVE as $key => $label)
        @if(filled($report->narrative[$key] ?? null))<h2>{{ $label }}</h2><p>{{ $report->narrative[$key] }}</p>@endif
    @endforeach
    </div>
@endif

@foreach($report->data['sections'] ?? [] as $section)
    <h2>{{ $section['title'] }}</h2>
    @if(!empty($section['note']))<p class="muted">{{ $section['note'] }}</p>@endif
    @if($section['kind'] === 'cards')
        <table class="cards">
            @foreach(array_chunk($section['cards'], 4) as $chunk)
                <tr>@foreach($chunk as [$label, $value, $hint])<td><small>{{ $label }}</small><strong>{{ is_numeric($value) ? number_format($value) : $value }}</strong>@if($hint)<br><span class="muted">{{ $hint }}</span>@endif</td>@endforeach</tr>
            @endforeach
        </table>
    @elseif($section['kind'] === 'table')
        @if(empty($section['rows']))<p class="muted">No data for this period.</p>@else
        <table>
            <thead><tr>@foreach($section['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
            <tbody>@foreach($section['rows'] as $row)<tr>@foreach($row as $cell)<td>{{ is_int($cell) ? number_format($cell) : $cell }}</td>@endforeach</tr>@endforeach</tbody>
        </table>
        @endif
    @elseif($section['kind'] === 'stories')
        @forelse($section['stories'] as $s)
            <div class="story">
                <h3>{{ $s['title'] }}</h3>
                <p class="muted">{{ collect([$s['name'], $s['programme'], $s['location'], $s['date']])->filter()->join(' · ') }}</p>
                @if($s['summary'])<p><strong>{{ $s['summary'] }}</strong></p>@endif
                @if($s['before'])<p><b>Before:</b> {{ $s['before'] }}</p>@endif
                @if($s['support'])<p><b>Support received:</b> {{ $s['support'] }}</p>@endif
                <p><b>Change:</b> {{ $s['change'] }}</p>
                @if($s['quote'])<p class="quote">“{{ $s['quote'] }}”</p>@endif
            </div>
        @empty
            <p class="muted">No approved stories with consent in this period.</p>
        @endforelse
    @endif
@endforeach
</body>
</html>
