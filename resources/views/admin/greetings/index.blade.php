@extends('layouts.admin')
@section('title','Birthday & Holiday Messages | ElevateHer360 Administration')
@section('content')
@php
    $tabs = ['birthday' => ['Birthdays', 'fa-cake-candles'], 'holiday' => ['Public holidays', 'fa-calendar-day'], 'special' => ['Special days', 'fa-star'], 'sent' => ['Sent', 'fa-paper-plane']];
    $about = [
        'birthday' => 'Sent on the morning of each person\'s birthday, using the date of birth on their profile. Age is never mentioned.',
        'holiday' => 'Sent on each public holiday listed in Leave Settings. A message for one holiday or group is used before a general one.',
        'special' => 'Sent once, on the day you choose. For example, International Women\'s Day.',
    ];
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">Communications</span><h1>Birthday &amp; Holiday Messages</h1><p>Messages sent automatically in the app and, if you choose, by email. They go out from 08:00.</p></div>
@if($tab !== 'sent')<div class="admin-page-actions"><button type="button" class="btn btn-primary" data-modal-open="greetingNew"><i class="fas fa-plus" aria-hidden="true"></i> Write a message</button></div>@endif</div>
@if($canEditHolidays)@include('admin.hr.partials.nav')@endif

<nav class="admin-tab-nav" aria-label="Message types">
@foreach($tabs as $key => [$label, $icon])
    <a href="{{ route('admin.greetings.index', ['tab' => $key]) }}" class="admin-tab-button {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
@endforeach
</nav>

@if($tab === 'sent')
<section class="admin-panel">
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Message</th><th>People</th></tr></thead><tbody>
    @forelse($sent as $row)
        <tr><td style="white-space:nowrap">{{ \Illuminate\Support\Carbon::parse($row->sent_for)->format('D d M Y') }}</td><td>{{ $row->label }}</td><td>{{ number_format($row->total) }}</td></tr>
    @empty<tr><td colspan="3"><div class="admin-empty">Nothing has been sent yet.</div></td></tr>@endforelse
    </tbody></table></div>
    <div class="admin-pagination">{{ $sent->links() }}</div>
</section>
@else
<section class="admin-panel">
    <div class="admin-panel-head"><div><h2>{{ $tabs[$tab][0] }}</h2><p>{{ $about[$tab] }}</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Who gets it</th>@if($tab === 'holiday')<th>Holiday</th>@elseif($tab === 'special')<th>Date</th>@endif<th>Message</th><th>By email</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>
    @forelse($messages as $m)
        <tr>
            <td><strong>{{ $m->audienceLabel() }}</strong></td>
            @if($tab === 'holiday')<td>{{ $m->holiday ?: 'Any holiday' }}</td>@elseif($tab === 'special')<td style="white-space:nowrap">{{ $m->send_on?->format('d M Y') }}</td>@endif
            <td style="min-width:240px"><strong>{{ $m->title }}</strong><small class="admin-cell-hint" style="white-space:pre-line">{{ $m->body }}</small>@if($m->editor)<small class="admin-cell-hint">Edited by {{ $m->editor->name }}, {{ $m->updated_at->format('d M Y') }}</small>@endif</td>
            <td>{{ $m->send_email ? 'Yes' : 'No' }}</td>
            <td><span class="status-chip {{ $m->is_active ? 'active' : 'draft' }}">{{ $m->is_active ? 'On' : 'Off' }}</span></td>
            <td class="table-actions"><div class="action-group">
                <button type="button" class="btn btn-outline btn-sm" data-modal-open="greeting{{ $m->id }}">Edit</button>
                <form method="POST" action="{{ route('admin.greetings.test', $m) }}">@csrf<button class="btn btn-outline btn-sm">Send me a test</button></form>
                <button type="button" class="btn-icon danger" data-modal-open="greetingDelete{{ $m->id }}" aria-label="Delete the message for {{ $m->audienceLabel() }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button>
            </div></td>
        </tr>
    @empty<tr><td colspan="6"><div class="admin-empty">No messages yet, so nothing is sent.</div></td></tr>@endforelse
    </tbody></table></div>
</section>

@if($tab === 'birthday')
<section class="admin-panel" style="margin-top:16px">
    <div class="admin-panel-head"><div><h2>Staff birthdays in the next 30 days</h2>@if($noBirthDate)<p>{{ $noBirthDate }} staff {{ $noBirthDate === 1 ? 'member has' : 'members have' }} no date of birth recorded, so {{ $noBirthDate === 1 ? 'that person gets' : 'they get' }} no message. HR can add it in the Employee Directory, or they can add it in My Profile.</p>@endif</div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Name</th><th>Birthday</th></tr></thead><tbody>
    @forelse($birthdays as $b)<tr><td>{{ $b['name'] }}</td><td>{{ $b['date']->isToday() ? 'Today' : $b['date']->format('l d F') }}</td></tr>@empty<tr><td colspan="2"><div class="admin-empty">No staff birthdays in the next 30 days.</div></td></tr>@endforelse
    </tbody></table></div>
</section>
@elseif($tab === 'holiday')
<section class="admin-panel" style="margin-top:16px">
    <div class="admin-panel-head"><div><h2>Next public holidays</h2></div>@if($canEditHolidays)<a class="btn btn-outline btn-sm" href="{{ route('admin.hr.leave-settings.index', ['tab' => 'holidays']) }}">Edit holiday dates</a>@endif</div>
    @if($upcomingHolidays->isEmpty())<div class="alert alert-warning" role="status">No upcoming public holidays are listed, so no holiday messages will be sent. {{ $canEditHolidays ? 'Add the dates in Leave Settings.' : 'Ask HR to add the dates in Leave Settings.' }}</div>
    @else<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Holiday</th><th>Date</th></tr></thead><tbody>@foreach($upcomingHolidays as $h)<tr><td>{{ $h['name'] }}</td><td>{{ $h['date']->format('l d F Y') }}</td></tr>@endforeach</tbody></table></div>@endif
</section>
@endif

@include('admin.greetings._form', ['message' => null, 'modalId' => 'greetingNew'])
@foreach($messages as $m)
@include('admin.greetings._form', ['message' => $m, 'modalId' => 'greeting'.$m->id])
<div class="eh-modal" id="greetingDelete{{ $m->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="greetingDelete{{ $m->id }}-title"><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2 id="greetingDelete{{ $m->id }}-title">Delete this message?</h2></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
    <form method="POST" action="{{ route('admin.greetings.destroy', $m) }}">@csrf @method('DELETE')
        <div class="eh-modal-body"><p>"{{ $m->title }}" for {{ $m->audienceLabel() }} will be deleted.@if($tab !== 'special') They may then get a more general message instead. To send them nothing, edit the message and switch it off.@endif</p></div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Delete</button></div>
    </form></div></div>
@endforeach
@endif
@endsection
