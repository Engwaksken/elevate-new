{{-- A record opened by someone who may not see its list. Expects $title, $backUrl, $backLabel, $dialog and $dialogData. --}}
@extends('layouts.admin')
@section('title', $title.' | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ $backUrl }}">{{ $backLabel }}</a></span><h1>{{ $title }}</h1></div></div>
@include('partials.record-modal-host', ['view' => $dialog, 'data' => $dialogData, 'listUrl' => $backUrl, 'leave' => true])
@endsection
