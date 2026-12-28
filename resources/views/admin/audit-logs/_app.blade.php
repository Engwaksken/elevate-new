@php($types = \App\Http\Controllers\Admin\AuditLogController::ACCOUNT_TYPES)
<div class="admin-stats-grid">
    <x-stat-card label="App users" :value="$stats['people']" icon="fa-mobile-screen" hint="Have signed in to the app" />
    <x-stat-card label="Used today" :value="$stats['today']" icon="fa-calendar-day" hint="People" tone="success" />
    <x-stat-card label="Used this week" :value="$stats['week']" icon="fa-calendar-week" hint="People, last 7 days" />
    <x-stat-card label="Used this month" :value="$stats['month']" icon="fa-calendar" hint="People, last 30 days" />
    <x-stat-card label="App sign-ins" :value="$stats['sign_ins']" icon="fa-right-to-bracket" :hint="number_format($stats['failed']).' failed, last 30 days'" />
</div>

<style>
.audit-fold summary{display:flex;align-items:center;justify-content:space-between;gap:12px;cursor:pointer;list-style:none}
.audit-fold summary::-webkit-details-marker{display:none}
.audit-fold summary strong{display:block;font-size:.85rem;color:var(--pa-ink)}
.audit-fold summary small{font-size:.72rem;color:var(--pa-ink-2)}
.audit-fold summary i{color:var(--pa-ink-2);transition:transform .2s}
.audit-fold[open] summary i{transform:rotate(180deg)}
</style>
<div class="pa-viz" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;align-items:start">
    @foreach($breakdowns as $title => [$caption, $counts])
    <details class="pa-card audit-fold">
        <summary>
            <span><strong>{{ $title }}</strong><small>{{ $caption }}</small></span>
            <i class="fas fa-chevron-down" aria-hidden="true"></i>
        </summary>
        @if($counts->isEmpty())
            <p class="admin-cell-hint" style="margin:14px 0 0">Nothing recorded yet.</p>
        @else
        <ul class="pa-bars">
            @foreach($counts as $label => $count)
            <li>
                <span class="pa-bar-label">{{ $label }}</span>
                <span class="pa-bar-track"><span class="pa-bar" style="width: {{ max(1, round($count / $counts->max() * 82, 1)) }}%"></span><span class="pa-bar-value">{{ number_format($count) }}</span></span>
            </li>
            @endforeach
        </ul>
        @endif
    </details>
    @endforeach
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <input type="hidden" name="tab" value="app">
    <div class="search-box"><i class="fas fa-magnifying-glass"></i><input name="search" value="{{ request('search') }}" placeholder="Search name or email..." aria-label="Search"></div>
    <select name="user_type" aria-label="Account type">
        <option value="">All account types</option>
        @foreach(\App\Http\Controllers\Admin\AuditLogController::ACCOUNT_TYPES as $value => $label)
        <option value="{{ $value }}" @selected(request('user_type') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <select name="version" aria-label="App version">
        <option value="">All versions</option>
        @foreach($versions as $version)
        <option value="{{ $version }}" @selected(request('version') === $version)>{{ $version }}</option>
        @endforeach
    </select>
    <select name="period" aria-label="Period">
        @foreach(\App\Support\PeriodFilter::OPTIONS as $value => $label)
            @continue($value === 'custom')
            <option value="{{ $value }}" @selected(request('period', '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <select name="per_page" aria-label="Rows per page">
        @foreach([10,25,50,100] as $n)
        <option value="{{ $n }}" @selected((int) request('per_page', 25) === $n)>{{ $n }}/page</option>
        @endforeach
    </select>
    <button class="btn btn-primary btn-sm">Apply</button>
    <a href="{{ route('admin.audit-logs.index', ['tab' => 'app']) }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap">
<table class="admin-table">
<thead><tr><th>User</th><th>Account type</th><th>Last used the app</th><th>App version</th><th>Phone</th></tr></thead>
<tbody>
@forelse($people as $person)
@php($phone = $person->appDevices->first())
<tr>
    <td><strong>{{ $person->name }}</strong><small class="admin-cell-hint">{{ $person->email }}</small></td>
    <td>{{ $types[$person->user_type] ?? '-' }}</td>
    <td>{{ $person->app_seen_at?->format('d M Y H:i') }}<small class="admin-cell-hint">{{ $person->app_seen_at?->diffForHumans() }}</small></td>
    <td>{{ $phone?->app_version ?: '-' }}</td>
    <td>{{ \App\Http\Controllers\Admin\AuditLogController::platform($phone?->platform) ?: '-' }}</td>
</tr>
@empty
<tr><td colspan="5"><div class="admin-empty"><i class="fas fa-mobile-screen"></i><strong>No app users</strong><span>Nothing matches these filters.</span></div></td></tr>
@endforelse
</tbody>
</table>
</div>
<div class="admin-pagination">{{ $people->links() }}</div>
<p class="admin-cell-hint" style="margin:12px 0 0">Version and phone show "-" when the person has signed out of the app or their phone has not registered for notifications.</p>
</div>
