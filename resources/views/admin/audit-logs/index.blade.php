@extends('layouts.admin')
@section('title','Audit Logs | ElevateHer360 Administration')
@section('content')

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">System Administration</span>
    <h1>Audit Logs & Activity History</h1>
    <p>What people changed, who signed in on the website, and who uses the mobile app.</p>
</div>
<div class="admin-page-actions"><x-export-buttons /></div>
</div>

<nav class="admin-tab-nav" aria-label="Audit logs">
    @foreach(['activity' => ['Activity', 'fa-clock-rotate-left'], 'web' => ['Web users', 'fa-globe'], 'app' => ['Mobile app', 'fa-mobile-screen']] as $key => [$label, $icon])
        <a href="{{ route('admin.audit-logs.index', $key === 'activity' ? [] : ['tab' => $key]) }}" class="admin-tab-button {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
    @endforeach
</nav>

@include('admin.audit-logs._'.$tab)
@endsection
