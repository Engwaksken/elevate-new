{{-- Concept note content in the WITU layout; used by the PDF and the on-screen preview. Expects $note. --}}
@include('finance.documents.letterhead')
<div class="cn-title">CONCEPT NOTE</div>
<p class="cn-sub">{{ $note->title }}</p>
@if($note->subtitle())<p class="cn-sub2">{{ $note->subtitle() }}</p>@endif

@php $n = 0; @endphp
@foreach(\App\Models\ConceptNote::SECTIONS as $key => [$heading, $hint, $style])
    @php
        $text = $note->section($key);
        $show = match ($style) {
            'schedule' => $note->scheduleItems->isNotEmpty() || $text !== '',
            'budget' => $note->budgetItems->isNotEmpty() || $text !== '',
            default => $text !== '',
        };
    @endphp
    @continue(! $show)
    @php $n++; @endphp
    <h2>{{ $n }}. {{ $note->sections['heading_'.$key] ?? $heading }}</h2>
    @if($style === 'text')
        @foreach(preg_split('/\R{2,}/', $text) as $para)<p>{!! nl2br(e(trim($para))) !!}</p>@endforeach
    @elseif($style === 'list')
        <ol>@foreach($note->lines($key) as $line)<li>{{ $line }}</li>@endforeach</ol>
    @elseif($style === 'bullets')
        <ul>@foreach($note->lines($key) as $line)
            @php [$lead, $rest] = str_contains($line, ':') && strpos($line, ':') < 60 ? array_map('trim', explode(':', $line, 2)) : [null, $line]; @endphp
            <li>@if($lead)<strong>{{ $lead }}:</strong> @endif{{ $rest }}</li>
        @endforeach</ul>
    @elseif($style === 'schedule')
        @if($text !== '')<p>{{ $text }}</p>@endif
        @if($note->scheduleItems->isNotEmpty())
        <table class="grid"><thead><tr><th style="width:11%">Date</th><th style="width:20%">Activity</th><th style="width:19%">Location</th><th>Focus</th></tr></thead><tbody>
            @foreach($note->scheduleItems as $row)<tr><td>{{ $row->date?->format('d M Y') }}</td><td>{{ $row->activity }}</td><td>{{ $row->location }}</td><td>{{ $row->focus }}</td></tr>@endforeach
        </tbody></table>
        @endif
    @elseif($style === 'budget')
        @if($text !== '')<p>{{ $text }}</p>@endif
        @if($note->budgetItems->isNotEmpty())
        <table class="grid"><thead><tr><th style="width:30%">Item</th><th>Days</th><th>Rate ({{ $note->currency }})</th><th>Quantity</th><th>Amount ({{ $note->currency }})</th><th>Remarks</th></tr></thead><tbody>
            @foreach($note->budgetItems as $row)
                <tr><td>{{ $row->item }}</td><td>{{ rtrim(rtrim(number_format((float) $row->days, 2), '0'), '.') }} days</td><td class="num">{{ number_format((float) $row->rate, 0) }}</td><td>{{ rtrim(rtrim(number_format((float) $row->quantity, 2), '0'), '.') }}</td><td class="num">{{ number_format((float) $row->amount, 0) }}</td><td>{{ $row->remarks }}</td></tr>
            @endforeach
            <tr><th>TOTAL</th><td></td><td></td><td></td><th class="num">{{ number_format((float) $note->total_amount, 0) }}=</th><td></td></tr>
        </tbody></table>
        <p><strong>Total requested amount: {{ $note->currency }} {{ number_format((float) $note->total_amount, 0) }}=</strong></p>
        @endif
    @endif
@endforeach

<div class="approval">
    Prepared by {{ $note->author?->name }}@if($note->submitted_at) on {{ $note->submitted_at->format('d M Y') }}@endif.
    @if($note->status === 'approved' && $note->usesAuthorization()) Reviewed by {{ $note->reviewer?->name }} on {{ $note->reviewed_at?->format('d M Y') }}. Authorized by {{ $note->authorizer?->name }}, Executive Director, on {{ $note->authorized_at?->format('d M Y') }}.
    @elseif($note->status === 'approved') Approved by {{ $note->reviewer?->name }} on {{ $note->reviewed_at?->format('d M Y') }}.@endif
    @if($note->activity) Activity: {{ $note->activity->activity_code ? $note->activity->activity_code.' ' : '' }}{{ $note->activity->title }}.@endif
</div>
