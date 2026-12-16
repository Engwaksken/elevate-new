@extends(auth()->user()?->isStaff() ? 'layouts.admin' : 'layouts.app')
@section('title','Notifications | ElevateHer360')
@section('content')
@php
    $isStaff = auth()->user()->isStaff();
    $days = $notifications->getCollection()->groupBy(fn ($n) => match (true) {
        (bool) $n->created_at?->isToday() => 'Today',
        (bool) $n->created_at?->isYesterday() => 'Yesterday',
        (bool) $n->created_at?->gte(now()->startOfWeek()) => 'Earlier this week',
        default => $n->created_at?->format('F Y') ?? 'Older',
    });
    $show = match (true) { request('status') === 'unread' => 'unread', request('audience') === 'personal' => 'personal', request('audience') === 'role' => 'role', default => 'all' };
    $tabs = ['all' => ['All', []], 'unread' => ['Unread', ['status' => 'unread']]] + ($isStaff ? ['personal' => ['Personal', ['audience' => 'personal']], 'role' => ['For my role', ['audience' => 'role']]] : []);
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

@forelse($days as $day => $items)
<h2 class="notification-day">{{ $day }}</h2>
<div class="notification-list">
@foreach($items as $notification)
    @php $link = \App\Support\NotificationLink::for(auth()->user(), $notification->action_url); $role = data_get($notification->data, 'for_role'); @endphp
    <article class="notification-item {{ $notification->read_at ? 'read' : 'unread' }}" id="notification-item-{{ $notification->id }}">
        <span class="notification-icon" aria-hidden="true"><i class="fas {{ $notification->icon() }}"></i></span>
        <div class="notification-content">
            <strong class="notification-title">{{ $notification->title }}@unless($notification->read_at)<span class="notification-new">New</span>@endunless</strong>
            @if($notification->message)<p class="notification-detail-message">{{ $notification->message }}</p>@endif
            <div class="notification-meta">
                <span>{{ $notification->typeLabel() }}</span>
                <time datetime="{{ $notification->created_at?->toIso8601String() }}" title="{{ $notification->created_at?->format('d M Y H:i') }}">{{ $notification->created_at?->isToday() ? $notification->created_at->diffForHumans() : $notification->created_at?->format('d M Y H:i') }}</time>
                @if($role)<span class="notification-role"><i class="fas fa-users" aria-hidden="true"></i> For your role: {{ $role }}</span>@endif
            </div>
        </div>
        @if($link || ! $notification->read_at)
        <form method="POST" action="{{ route('notifications.read', $notification) }}" class="notification-actions">@csrf @method('PATCH')
            @if($link)<button class="btn btn-primary btn-sm">Open</button>@endif
            @unless($notification->read_at)<button class="btn btn-outline btn-sm" name="stay" value="1">Mark read</button>@endunless
        </form>
        @endif
    </article>
@endforeach
</div>
@empty
<div class="admin-empty"><i class="fas fa-bell-slash"></i><strong>No notifications</strong><span>{{ $show === 'all' && ! array_filter($keep) ? 'You are all caught up.' : 'Nothing matches this view.' }}</span></div>
@endforelse

<div class="admin-pagination">{{ $notifications->links() }}</div>
</div>
@endsection
