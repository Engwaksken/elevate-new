{{-- One page of the org chart: landscape A4 on paper. On screen ($screen) it has no heading, and cards also link to staff files and open or close teams. --}}
@php
    $s = $page['scale'];
    $screen = $screen ?? false;
@endphp
<div class="sheet" @if($screen) style="height:{{ $page['height'] }}px" @endif>
    @unless($screen)
    <div class="sh-heading">{{ $heading }}{{ $page['team'] ? ': '.$page['team'].' and team' : '' }}</div>
    <div class="sh-meta">{{ now()->format('j F Y') }}@if($count > 1) | Page {{ $number }} of {{ $count }}@endif</div>
    @endunless
    @foreach($page['lines'] as $line)<div class="sh-line" style="left:{{ $line['x'] }}px;top:{{ $line['y'] }}px;width:{{ $line['w'] }}px;height:{{ $line['h'] }}px"></div>
    @endforeach
    @foreach($page['cards'] as $card)
    @php($person = $card['person'])
    <div class="sh-card {{ $card['executive'] ? 'executive' : '' }}" @if($screen) data-oc-found="{{ mb_strtolower(implode(' ', array_filter([$person['name'], $person['title'], $person['department']]))) }}" @endif style="left:{{ $card['x'] }}px;top:{{ $card['y'] }}px;width:{{ $card['w'] }}px;height:{{ $card['h'] }}px"></div>
    @foreach($card['text'] as $row)<div class="sh-text sh-{{ $row['class'] }}" style="left:{{ $card['x'] }}px;top:{{ round($card['y'] + $row['top'] * $s, 2) }}px;width:{{ $card['w'] }}px;height:{{ round($row['step'] * $s, 2) }}px;line-height:{{ round($row['step'] * $s, 2) }}px;font-size:{{ round($row['size'] * $s, 2) }}px">@if($screen && $row['class'] === 'name' && $canOpenFiles && $person['employee_id'])<a href="{{ route('admin.hr.employees.show', $person['employee_id']) }}">{{ $row['text'] }}</a>@else{{ $row['text'] }}@endif</div>
    @endforeach
    @if($screen && $person['children'])
    {{-- A team moved to a page of its own is opened there; other teams open and close in place. --}}
    @php($elsewhere = $card['closed'] && ! in_array($person['id'], $closed, true))
    <button type="button" class="sh-toggle" style="left:{{ round($card['x'] + $card['w'] / 2, 2) }}px;top:{{ round($card['y'] + $card['h'], 2) }}px" @if($elsewhere) data-oc-goto="{{ $person['id'] }}" aria-label="Go to the page of {{ $person['name'] }}'s team" @else data-oc-switch="{{ $person['id'] }}" aria-expanded="{{ $card['closed'] ? 'false' : 'true' }}" aria-label="Show or hide the team of {{ $person['name'] }}" @endif>{{ $elsewhere ? '→' : ($card['closed'] ? '+' : '−') }} {{ $person['reports'] }}</button>
    @endif
    @endforeach
</div>
