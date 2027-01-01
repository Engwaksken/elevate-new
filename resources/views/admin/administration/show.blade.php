@extends('layouts.admin')
@section('title', $entry->title.' | Administration')
@section('content')
@include('admin.administration._nav')
@php
    $e = $entry;
    $show = fn ($value, string $type) => match ($type) {
        'number' => \App\Models\StockItem::quantity($value),
        'date' => \Illuminate\Support\Carbon::parse($value)->format('d M Y'),
        'datetime' => \Illuminate\Support\Carbon::parse($value)->format('d M Y, H:i'),
        default => $value,
    };
    $details = array_filter([
        $register['categories'][0] ?? 'Type' => $e->category,
        $register['date'] ?? 'Date' => $e->entry_date?->format('d M Y'),
        $register['due'] ?? 'Due' => $e->due_date?->format('d M Y'),
        'Repeats' => $e->repeat_months ? (config('administration.repeats')[$e->repeat_months] ?? null) : null,
        $register['amount'] ?? 'Amount' => $e->amount === null ? null : number_format((float) $e->amount),
        $register['provider'] ?? 'Provider' => $e->provider,
        $register['person'] ?? 'Responsible' => $e->responsible?->name,
        'Building' => $e->building?->title,
        'Branch' => $e->branch?->name ?? 'Whole organisation',
        'Recorded by' => ($e->creator?->name ?? 'Former staff member').', '.$e->created_at->format('d M Y'),
    ]);
    $long = collect($register['fields'])->filter(fn ($f, $k) => $f[1] === 'textarea' && filled($e->data[$k] ?? null));
@endphp
<div class="admin-page-header"><div><span class="admin-eyebrow">{{ $register['label'] }}</span><h1>{{ $e->title }}</h1><p>@include('admin.administration._status')</p></div>
<div class="admin-page-actions">
    <a href="{{ route('admin.administration.registers.index', $key) }}" class="btn btn-outline">All entries</a>
    @if($manages)
    <form method="POST" action="{{ route('admin.administration.registers.destroy', $e) }}" onsubmit="return confirm('Delete this entry? Only do this if it was made by mistake.')">@csrf @method('DELETE')<button class="btn btn-outline">Delete</button></form>
    <button type="button" class="btn {{ $e->step() ? 'btn-outline' : 'btn-primary' }}" data-modal-open="entry-edit">Edit</button>
    @if($e->step())<form method="POST" action="{{ route('admin.administration.registers.step', $e) }}">@csrf<input type="hidden" name="from" value="{{ $e->status }}"><button class="btn btn-primary">{{ $e->step()[0] }}</button></form>@endif
    @endif
</div></div>
<div class="od-split">
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Details</h2></div></div>
        <ul>@foreach($details as $label => $value)<li><span>{{ $label }}</span><strong>{{ $value }}</strong></li>@endforeach
        @foreach($register['fields'] as $k => $f)@if($f[1] !== 'textarea' && filled($e->data[$k] ?? null))<li><span>{{ $f[0] }}</span><strong>{{ $show($e->data[$k], $f[1]) }}</strong></li>@endif @endforeach</ul></section>
    <section class="admin-panel"><div class="admin-panel-head"><div><h2>Notes and file</h2></div></div>
        @foreach($long as $k => $f)<h3 style="font-size:.95rem;margin:0 0 4px">{{ $f[0] }}</h3><p style="white-space:pre-line">{{ $e->data[$k] }}</p>@endforeach
        @if($e->notes)@if($long->isNotEmpty())<h3 style="font-size:.95rem;margin:0 0 4px">Notes</h3>@endif<p style="white-space:pre-line">{{ $e->notes }}</p>@endif
        @if($e->file_path)<p><a href="{{ route('admin.administration.registers.file', $e) }}"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ $e->file_name }}</a>@include('partials.more-files', ['record' => $e, 'url' => route('admin.administration.registers.file', $e)])</p>@endif
        @if($long->isEmpty() && ! $e->notes && ! $e->file_path)<p>Nothing added.</p>@endif</section>
</div>
@if($manages)@include('admin.administration._form')@endif
@include('admin.operations._style')
@endsection
