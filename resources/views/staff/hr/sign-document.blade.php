@extends('layouts.admin')
@section('title','Sign '.$title.' | My HR')
@section('content')
<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow"><a href="{{ route('staff.hr.index', ['tab' => 'documents']) }}">My HR</a></span>
        <h1>Sign: {{ $title }}</h1>
        <p>{{ $description ?: 'Drag your signature, name and the date to where they belong, then send it to HR.' }}</p>
    </div>
</div>
@include('staff.hr.partials.signer', ['require' => 'signature'])
@endsection
