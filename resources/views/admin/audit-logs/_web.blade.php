@php($types = \App\Http\Controllers\Admin\AuditLogController::ACCOUNT_TYPES)
<div class="admin-stats-grid">
    <x-stat-card label="Sign-ins today" :value="$stats['today']" icon="fa-right-to-bracket" hint="On the website" />
    <x-stat-card label="Sign-ins this week" :value="$stats['week']" icon="fa-calendar-week" hint="Last 7 days" />
    <x-stat-card label="Sign-ins this month" :value="$stats['month']" icon="fa-calendar" hint="Last 30 days" />
    <x-stat-card label="People" :value="$stats['people']" icon="fa-users" hint="Signed in, last 30 days" />
</div>

<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <input type="hidden" name="tab" value="web">
    <div class="search-box"><i class="fas fa-magnifying-glass"></i><input name="search" value="{{ request('search') }}" placeholder="Search name, email or IP address..." aria-label="Search"></div>
    <select name="user_type" aria-label="Account type">
        <option value="">All account types</option>
        @foreach(\App\Http\Controllers\Admin\AuditLogController::ACCOUNT_TYPES as $value => $label)
        <option value="{{ $value }}" @selected(request('user_type') === $value)>{{ $label }}</option>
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
    <a href="{{ route('admin.audit-logs.index', ['tab' => 'web']) }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<div class="admin-table-wrap">
<table class="admin-table">
<thead><tr><th>Signed in</th><th>User</th><th>Account type</th><th>Device</th><th>IP address</th></tr></thead>
<tbody>
@forelse($signIns as $signIn)
<tr>
    <td>{{ $signIn->attempted_at?->format('d M Y H:i') }}<small class="admin-cell-hint">{{ $signIn->attempted_at?->diffForHumans() }}</small></td>
    <td><strong>{{ $signIn->user?->name ?? 'Deleted account' }}</strong><small class="admin-cell-hint">{{ $signIn->user?->email ?? $signIn->email }}</small></td>
    <td>{{ $types[$signIn->user?->user_type] ?? '-' }}</td>
    <td>{{ $signIn->deviceLabel() }}@if($signIn->channel === 'app-web')<small class="admin-cell-hint">Opened from the mobile app</small>@endif</td>
    <td>{{ $signIn->ip_address ?: '-' }}</td>
</tr>
@empty
<tr><td colspan="5"><div class="admin-empty"><i class="fas fa-globe"></i><strong>No website sign-ins</strong><span>Nothing matches these filters.</span></div></td></tr>
@endforelse
</tbody>
</table>
</div>
<div class="admin-pagination">{{ $signIns->links() }}</div>
</div>
