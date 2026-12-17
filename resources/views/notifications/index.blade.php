@extends(auth()->user()?->isStaff() ? 'layouts.admin' : 'layouts.app')
@section('title','Notifications | ElevateHer360')
@section('content')
@php
    $isStaff = auth()->user()->isStaff();
    $show = match (true) { request('status') === 'unread' => 'unread', request('audience') === 'personal' => 'personal', request('audience') === 'role' => 'role', default => 'all' };
    $tabs = ['all' => ['All', []], 'unread' => ['Unread', ['status' => 'unread']]] + ($isStaff ? ['personal' => ['Personal', ['audience' => 'personal']], 'role' => ['For my role', ['audience' => 'role']]] : []);
    $canSelect = $notifications->contains(fn ($n) => $n->read_at === null);
    $keep = request()->only(['search', 'period', 'from', 'to', 'per_page']);
@endphp

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">Account</span>
    <h1>Notifications</h1>
    <p>{{ $isStaff ? 'Only notifications sent to you, personally or because of your role.' : 'Review updates and actions that need your attention.' }}</p>
</div>
<div class="admin-page-actions">
    <x-export-buttons />
    @if($unreadCount>0)
    <form method="POST" action="{{ route('notifications.read-all') }}">
        @csrf @method('PATCH')
        <button class="btn btn-outline"><i class="fas fa-check-double"></i> Mark All Read</button>
    </form>
    @endif
</div>
</div>

<div class="admin-stats-grid compact">
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-bell"></i></span><div><small>Unread</small><strong>{{ number_format($unreadCount) }}</strong></div></div>
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-calendar-week"></i></span><div><small>This Week</small><strong>{{ number_format($stats['week']) }}</strong></div></div>
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-calendar-days"></i></span><div><small>This Month</small><strong>{{ number_format($stats['month']) }}</strong></div></div>
<div class="admin-stat"><span class="admin-stat-icon"><i class="fas fa-layer-group"></i></span><div><small>Total</small><strong>{{ number_format($stats['total']) }}</strong></div></div>
</div>

<div class="admin-panel">
<nav class="notification-tabs" aria-label="Show notifications">
    @foreach($tabs as $key => [$label, $query])
        <a href="{{ route('notifications.index', $query + $keep) }}" @class(['active' => $show === $key]) @if($show === $key) aria-current="page" @endif>{{ $label }}@if($key === 'unread' && $unreadCount) ({{ $unreadCount }})@endif</a>
    @endforeach
</nav>
<form method="GET" class="admin-toolbar" data-notification-filters>
@foreach(['status', 'audience'] as $field)@if(request()->filled($field))<input type="hidden" name="{{ $field }}" value="{{ request($field) }}">@endif @endforeach
<input type="search" name="search" value="{{ request('search') }}" placeholder="Search title or message..." aria-label="Search notifications">
<select name="period" aria-label="Period" data-notification-period>
    @foreach(['' => 'All time', 'today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'year' => 'This year', 'custom' => 'Custom range'] as $value => $label)
        <option value="{{ $value }}" @selected((string) request('period') === $value)>{{ $label }}</option>
    @endforeach
</select>
<input type="date" name="from" value="{{ request('from') }}" title="From date" aria-label="From date" data-notification-custom @unless(request('period')==='custom') hidden @endunless>
<input type="date" name="to" value="{{ request('to') }}" title="To date" aria-label="To date" data-notification-custom @unless(request('period')==='custom') hidden @endunless>
<select name="per_page" aria-label="Rows per page">
    @foreach([10,15,25,50] as $n)
        <option value="{{ $n }}" @selected($perPage===$n)>{{ $n }}/page</option>
    @endforeach
</select>
<button class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Apply</button>
<a href="{{ route('notifications.index') }}" class="btn btn-outline btn-sm">Reset</a>
</form>
<script>
document.querySelector('[data-notification-period]')?.addEventListener('change', function () {
    document.querySelectorAll('[data-notification-custom]').forEach(el => { el.hidden = this.value !== 'custom'; });
});
</script>

@if($canSelect)
<form method="POST" action="{{ route('notifications.read-selected') }}" id="readSelectedForm" class="notification-bulk">
    @csrf @method('PATCH')
    <label><input type="checkbox" data-notification-all> Select all unread on this page</label>
    <button class="btn btn-outline btn-sm" data-notification-submit><i class="fas fa-envelope-open" aria-hidden="true"></i> <span data-notification-label>Mark selected as read</span></button>
    @error('ids')<small class="form-error" role="alert">{{ $message }}</small>@enderror
</form>
<style>
.notification-bulk{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;margin:12px 0}
.notification-bulk label{display:inline-flex;align-items:center;gap:8px;margin:0;font-size:.85rem;font-weight:500;cursor:pointer}
.notification-bulk input,.notification-pick input{width:18px;height:18px;margin:0;accent-color:#800000;cursor:pointer}
.admin-table .notification-pick{width:34px;padding-right:0}
</style>
@endif

<div class="admin-table-wrap" data-no-mobile-compact>
<table class="admin-table notification-table">
<thead><tr>@if($canSelect)<th class="notification-pick"><span class="sr-only">Select</span></th>@endif<th>Notification</th><th class="notification-col-type">Type</th><th>Received</th><th class="notification-col-status">Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($notifications as $notification)
    @php $link = \App\Support\NotificationLink::for(auth()->user(), $notification->action_url); $role = data_get($notification->data, 'for_role'); @endphp
    <tr class="notification-row {{ $notification->read_at ? 'read' : 'unread' }}" id="notification-item-{{ $notification->id }}">
        @if($canSelect)<td class="notification-pick">@unless($notification->read_at)<input type="checkbox" name="ids[]" value="{{ $notification->id }}" form="readSelectedForm" data-notification-pick aria-label="Select {{ $notification->title }}">@endunless</td>@endif
        <td>
            <span class="notification-title">{{ $notification->title }}</span>
            @if($notification->message)<p class="notification-detail-message">{{ $notification->message }}</p>@endif
            @if($role)<small class="notification-role"><i class="fas fa-users" aria-hidden="true"></i> For your role: {{ $role }}</small>@endif
        </td>
        <td class="notification-col-type">{{ $notification->typeLabel() }}</td>
        <td><time datetime="{{ $notification->created_at?->toIso8601String() }}" title="{{ $notification->created_at?->format('d M Y H:i') }}">{{ $notification->created_at?->isToday() ? $notification->created_at->diffForHumans() : $notification->created_at?->format('d M Y H:i') }}</time></td>
        <td class="notification-col-status"><span class="status-chip {{ $notification->read_at ? 'active' : 'pending' }}">{{ $notification->read_at ? 'Read' : 'Unread' }}</span></td>
        <td class="table-actions">
            @if($link || ! $notification->read_at)
            <form method="POST" action="{{ route('notifications.read', $notification) }}" class="notification-actions">@csrf @method('PATCH')
                @if($link)<button class="btn btn-primary btn-sm">Open</button>@endif
                @unless($notification->read_at)<button class="btn btn-outline btn-sm" name="stay" value="1">Mark read</button>@endunless
            </form>
            @endif
        </td>
    </tr>
@empty
    <tr><td colspan="5"><div class="admin-empty"><i class="fas fa-bell-slash"></i><strong>No notifications</strong><span>{{ $show === 'all' && ! array_filter($keep) ? 'You are all caught up.' : 'Nothing matches this view.' }}</span></div></td></tr>
@endforelse
</tbody>
</table>
</div>

@if($canSelect)
<script>
(function () {
    const form = document.getElementById('readSelectedForm');
    const all = form.querySelector('[data-notification-all]');
    const button = form.querySelector('[data-notification-submit]');
    const label = form.querySelector('[data-notification-label]');
    const picks = [...document.querySelectorAll('[data-notification-pick]')];
    function sync() {
        const count = picks.filter((pick) => pick.checked).length;
        all.checked = count === picks.length;
        all.indeterminate = count > 0 && count < picks.length;
        button.disabled = count === 0;
        label.textContent = count ? 'Mark ' + count + ' as read' : 'Mark selected as read';
    }
    all.addEventListener('change', () => { picks.forEach((pick) => { pick.checked = all.checked; }); sync(); });
    picks.forEach((pick) => pick.addEventListener('change', sync));
    window.addEventListener('pageshow', sync); // the browser may restore ticks after Back
    sync();
})();
</script>
@endif

<div class="admin-pagination">{{ $notifications->links() }}</div>
</div>
@endsection
