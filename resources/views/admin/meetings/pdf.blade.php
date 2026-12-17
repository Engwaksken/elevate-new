<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Minutes: {{ $meeting->title }}</title>
<style>
@page{margin:40px 50px}
body{font-family:"DejaVu Sans",sans-serif;font-size:11px;color:#111;line-height:1.5}
h1{font-size:17px;margin:10px 0 4px}
h2{font-size:13px;margin:16px 0 4px;border-bottom:1px solid #999}
p{margin:3px 0}
table{width:100%;border-collapse:collapse}
th,td{border:1px solid #bbb;padding:5px 6px;text-align:left}
.draft{color:#b42318;font-weight:bold}
</style></head><body>
@php
    $logoFile = public_path(config('organisation.logo') ?? '');
    $by = $meeting->attendees->groupBy(fn ($p) => $p->pivot->attendance ?: 'none');
@endphp
@if(is_file($logoFile))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($logoFile)) }}" alt="" style="height:90px">@endif
<h1>Minutes: {{ $meeting->title }}</h1>
@unless($meeting->minutes_shared_at)<p class="draft">DRAFT</p>@endunless
<p><strong>Date:</strong> {{ $meeting->starts_at->format('l d F Y, H:i') }}</p>
<p><strong>Venue:</strong> {{ $meeting->venue ?: 'Online' }}</p>
<p><strong>Chair:</strong> {{ $meeting->chair?->name ?? '-' }} &nbsp; <strong>Minute taker:</strong> {{ $meeting->secretary?->name ?? '-' }}</p>
<h2>Attendance</h2>
@foreach(\App\Models\StaffMeeting::ATTENDANCE + ['none' => 'Not recorded'] as $key => $label)@if($by->has($key))<p><strong>{{ $label }}:</strong> {{ $by[$key]->pluck('name')->join(', ') }}</p>@endif @endforeach
@foreach(['agenda' => 'Agenda', 'minutes' => 'Minutes'] as $field => $label)@if(filled($meeting->{$field}))<h2>{{ $label }}</h2><div>{!! nl2br(e($meeting->{$field})) !!}</div>@endif @endforeach
@if($meeting->actions->isNotEmpty())
<h2>Actions</h2>
<table><thead><tr><th>Action</th><th>Owner</th><th>Due</th></tr></thead><tbody>@foreach($meeting->actions as $a)<tr><td>{{ $a->title }}</td><td>{{ $a->owner?->name ?? '-' }}</td><td>{{ $a->due_date->format('d M Y') }}</td></tr>@endforeach</tbody></table>
@endif
</body></html>
