@extends('layouts.admin')
@section('title','Leave Settings | ElevateHer360 Administration')
@section('content')
@php
    $fmt = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    $tabs = [
        'types' => ['Leave types', 'fa-list'],
        'rules' => ['Working days & rules', 'fa-sliders'],
        'holidays' => ['Public holidays', 'fa-calendar-day'],
        'balances' => ['Balances', 'fa-scale-balanced'],
    ];
    $errorTab = old('_tab');
@endphp
<style>
.ls-check{display:flex;align-items:flex-start;gap:10px;font-weight:500;cursor:pointer;margin:0}
.ls-check input{width:auto!important;margin-top:3px}
.ls-check small{display:block;color:var(--ad-muted,#667085);font-weight:400}
.ls-days{display:flex;flex-wrap:wrap;gap:8px}
.ls-days label{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border:1px solid var(--ad-border,#d0d5dd);border-radius:999px;cursor:pointer;font-weight:500;margin:0}
.ls-days input{width:auto!important;margin:0}
.ls-rule{padding:16px 0;border-bottom:1px solid var(--ad-border,#eaecf0)}
.ls-rule:last-of-type{border-bottom:0}
.ls-rule h3{margin:0 0 4px;font-size:1rem}
.ls-rule p{margin:0 0 10px;color:var(--ad-muted,#667085);font-size:.88rem}
.ls-inline{display:flex;flex-wrap:wrap;align-items:flex-end;gap:10px}
.ls-inline .form-group{margin:0}
.ls-num{max-width:140px}
.ls-muted{color:var(--ad-muted,#667085)}
</style>

<div class="admin-page-header"><div><span class="admin-eyebrow">Human Resources</span><h1>Leave Settings</h1><p>Set the leave types staff can request, which days count as working days, public holidays, request rules and each employee's yearly balances.</p></div>
<div class="admin-page-actions"><a href="{{ route('admin.hr.leave.index') }}" class="btn btn-outline"><i class="fas fa-calendar-minus"></i> Leave approvals</a></div></div>

@include('admin.hr.partials.nav')

@if($errors->any())<div class="alert alert-danger" role="alert"><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</div>@endif

<nav class="admin-tab-nav" aria-label="Leave settings sections">
@foreach($tabs as $key => [$label, $icon])
    <a href="{{ route('admin.hr.leave-settings.index', ['tab' => $key] + ($key === 'types' || $key === 'rules' ? [] : ['year' => $year])) }}" class="admin-tab-button {{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif style="text-decoration:none;display:inline-flex;align-items:center;gap:6px"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
@endforeach
</nav>

{{-- ============================================================ Leave types --}}
@if($tab === 'types')
<div class="admin-panel">
    <div class="admin-panel-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div><h2 style="margin:0">Leave types</h2><p class="ls-muted" style="margin:4px 0 0">Staff choose from the active types when they request leave. "Days per year" is the default allowance; leave it blank for types with no limit, such as unpaid leave.</p></div>
        <button type="button" class="btn btn-primary" data-modal-open="typeNew"><i class="fas fa-plus"></i> Add leave type</button>
    </div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Leave type</th><th>Code</th><th>Days per year</th><th>Who can take it</th><th>Paid</th><th>Needs attachment</th><th>Status</th><th>Requests</th><th class="table-actions">Actions</th></tr></thead>
        <tbody>
        @forelse($types as $type)
            <tr>
                <td><strong>{{ $type->name }}</strong></td>
                <td><code>{{ $type->code }}</code></td>
                <td>{{ $type->default_days === null ? 'No limit' : $fmt($type->default_days) }}</td>
                <td>{{ \App\Models\LeaveType::GENDERS[$type->gender] ?? 'Everyone' }}</td>
                <td>{{ $type->is_paid ? 'Paid' : 'Unpaid' }}</td>
                <td>{{ $type->requires_attachment ? 'Yes' : 'No' }}</td>
                <td><span class="status-chip {{ $type->is_active ? 'active' : 'inactive' }}">{{ $type->is_active ? 'Active' : 'Off' }}</span></td>
                <td>{{ number_format($requestCounts[$type->id] ?? 0) }}</td>
                <td class="table-actions"><div class="action-group">
                    <button type="button" class="btn-icon" data-modal-open="type{{ $type->id }}" title="Edit" aria-label="Edit {{ $type->name }}"><i class="fas fa-pen"></i></button>
                    <form method="POST" action="{{ route('admin.hr.leave-settings.types.destroy', $type) }}" onsubmit="return confirm('{{ ($requestCounts[$type->id] ?? 0) ? 'This type has leave requests, so it will be switched off instead of deleted. Continue?' : 'Delete this leave type?' }}')">@csrf @method('DELETE')
                        <button class="btn-icon danger" title="{{ ($requestCounts[$type->id] ?? 0) ? 'Switch off' : 'Delete' }}" aria-label="Delete {{ $type->name }}"><i class="fas fa-trash"></i></button>
                    </form>
                </div></td>
            </tr>
        @empty
            <tr><td colspan="9" class="ls-muted">No leave types yet. Add one so staff can request leave.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>

@foreach(array_merge([null], $types->all()) as $type)
@php($id = $type ? 'type'.$type->id : 'typeNew')
@php($mine = $errorTab === $id)
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" @if($mine) data-modal-autoopen @endif><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>{{ $type ? 'Edit leave type' : 'Add leave type' }}</h2>@if($type)<p>{{ $type->name }}</p>@endif</div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
    <form method="POST" action="{{ $type ? route('admin.hr.leave-settings.types.update', $type) : route('admin.hr.leave-settings.types.store') }}">@csrf @if($type) @method('PUT') @endif
        <input type="hidden" name="_tab" value="{{ $id }}">
        <div class="eh-modal-body">
            @if($mine && $errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <div class="modal-grid">
                <div class="form-group"><label for="{{ $id }}-name">Name *</label><input id="{{ $id }}-name" name="name" required maxlength="120" value="{{ $mine ? old('name') : $type?->name }}" placeholder="e.g. Annual Leave"></div>
                <div class="form-group"><label for="{{ $id }}-code">Code</label><input id="{{ $id }}-code" name="code" maxlength="40" value="{{ $mine ? old('code') : $type?->code }}" placeholder="Made from the name if blank"><small class="form-hint">Short unique code, e.g. ANNUAL. Unused Annual Leave (code ANNUAL) can carry over.</small></div>
                <div class="form-group"><label for="{{ $id }}-days">Days per year</label><input id="{{ $id }}-days" name="default_days" type="number" min="0" max="366" step="0.5" value="{{ $mine ? old('default_days') : $fmt($type?->default_days) }}" placeholder="Blank = no limit"></div>
                <div class="form-group"><label for="{{ $id }}-gender">Who can take it</label><select id="{{ $id }}-gender" name="gender"><option value="">Everyone</option>@foreach(\App\Models\LeaveType::GENDERS as $value => $label)<option value="{{ $value }}" @selected(($mine ? old('gender') : $type?->gender) === $value)>{{ $label }}</option>@endforeach</select><small class="form-hint">Uses the gender recorded for each staff member.</small></div>
                <div class="form-group full" style="display:flex;flex-direction:column;gap:10px">
                    <label class="ls-check"><input type="checkbox" name="is_paid" value="1" @checked($mine ? old('is_paid') : ($type?->is_paid ?? true))> <span>Paid leave</span></label>
                    <label class="ls-check"><input type="checkbox" name="requires_attachment" value="1" @checked($mine ? old('requires_attachment') : $type?->requires_attachment)> <span>Needs a supporting document<small>For example a medical certificate for sick leave.</small></span></label>
                    <label class="ls-check"><input type="checkbox" name="is_active" value="1" @checked($mine ? old('is_active') : ($type?->is_active ?? true))> <span>Active<small>Staff can choose it when requesting leave.</small></span></label>
                </div>
            </div>
        </div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">{{ $type ? 'Save changes' : 'Add leave type' }}</button></div>
    </form>
</div></div>
@endforeach
@endif

{{-- ===================================================== Working days & rules --}}
@if($tab === 'rules')
<div class="admin-panel">
<form method="POST" action="{{ route('admin.hr.leave-settings.rules.update') }}">@csrf @method('PUT')
    <div class="ls-rule">
        <h3>Working days</h3>
        <p>Only these days are counted when working out how many days a leave request takes. Public holidays are never counted.</p>
        <div class="ls-days">
            @foreach(\App\Services\LeaveSettings::DAY_NAMES as $num => $day)
                <label><input type="checkbox" name="working_weekdays[]" value="{{ $num }}" @checked(in_array($num, old('working_weekdays', $workingWeekdays)))> {{ $day }}</label>
            @endforeach
        </div>
    </div>
    <div class="ls-rule">
        <h3>Notice period</h3>
        <p>How many days in advance staff must request leave. Use 0 for no notice period. Types you tick below can be requested at short notice.</p>
        <div class="ls-inline">
            <div class="form-group"><label for="ls-notice">Days of notice</label><input id="ls-notice" class="ls-num" type="number" name="min_notice_days" min="0" max="365" value="{{ old('min_notice_days', $minNoticeDays) }}"></div>
        </div>
        <div class="ls-days" style="margin-top:10px">
            <span class="ls-muted" style="align-self:center">No notice needed for:</span>
            @foreach($types->where('is_active', true) as $type)
                <label><input type="checkbox" name="notice_exempt_types[]" value="{{ $type->id }}" @checked(in_array($type->id, old('notice_exempt_types', $noticeExempt)))> {{ $type->name }}</label>
            @endforeach
        </div>
    </div>
    <div class="ls-rule">
        <h3>Balances</h3>
        <p>Rules for each employee's leave balance.</p>
        <label class="ls-check" style="margin-bottom:14px"><input type="checkbox" name="block_over_balance" value="1" @checked(old('block_over_balance', $blockOverBalance))> <span>Stop staff requesting more days than they have left<small>Applies to types with a yearly allowance. HR can still approve more by adjusting the balance.</small></span></label>
        <div class="ls-inline">
            <div class="form-group"><label for="ls-carry">Annual Leave carry-over (days)</label><input id="ls-carry" class="ls-num" type="number" name="carry_over_max" min="0" max="366" step="0.5" value="{{ old('carry_over_max', $fmt($carryOverMax)) }}"></div>
            <small class="form-hint" style="max-width:520px">When you set up a new year's balances, up to this many unused Annual Leave days from the year before are added. Use 0 for no carry-over.</small>
        </div>
    </div>
    <div style="padding-top:12px"><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save rules</button></div>
</form>
</div>
@endif

{{-- ========================================================= Public holidays --}}
@if($tab === 'holidays')
<div class="admin-panel">
    <div class="admin-panel-header" style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap">
        <div><h2 style="margin:0">Public holidays {{ $year }}</h2><p class="ls-muted" style="margin:4px 0 0">These days are not counted as leave days.</p></div>
        <form method="GET" class="ls-inline"><input type="hidden" name="tab" value="holidays">
            <div class="form-group"><label for="ls-hyear">Year</label><select id="ls-hyear" name="year" onchange="this.form.submit()">@foreach(range(now()->year - 2, now()->year + 2) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select></div>
        </form>
    </div>

    <form method="POST" action="{{ route('admin.hr.leave-settings.holidays.store') }}" class="ls-inline" style="margin:14px 0">@csrf
        <div class="form-group"><label for="ls-hdate">Date *</label><input id="ls-hdate" type="date" name="date" required value="{{ old('date') }}" min="{{ $year }}-01-01" max="{{ $year }}-12-31"></div>
        <div class="form-group" style="flex:1;min-width:220px"><label for="ls-hname">Holiday *</label><input id="ls-hname" name="name" required maxlength="120" value="{{ old('name') }}" placeholder="e.g. Independence Day"></div>
        <button class="btn btn-primary"><i class="fas fa-plus"></i> Add holiday</button>
    </form>

    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>Date</th><th>Day</th><th>Holiday</th><th class="table-actions">Actions</th></tr></thead>
        <tbody>
        @forelse($holidays as $holiday)
            @php($d = \Carbon\Carbon::parse($holiday['date']))
            <tr>
                <td>{{ $d->format('d M Y') }}</td>
                <td>{{ $d->format('l') }}</td>
                <td><strong>{{ $holiday['name'] }}</strong></td>
                <td class="table-actions"><form method="POST" action="{{ route('admin.hr.leave-settings.holidays.destroy', $holiday['date']) }}" onsubmit="return confirm('Remove {{ e($holiday['name']) }}?')">@csrf @method('DELETE')<button class="btn-icon danger" title="Remove" aria-label="Remove {{ $holiday['name'] }}"><i class="fas fa-trash"></i></button></form></td>
            </tr>
        @empty
            <tr><td colspan="4" class="ls-muted">No public holidays for {{ $year }} yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>

    @php($otherYears = $holidayYears->reject(fn ($y) => $y === $year))
    @if($otherYears->isNotEmpty())
    <form method="POST" action="{{ route('admin.hr.leave-settings.holidays.copy') }}" class="ls-inline" style="margin-top:16px">@csrf
        <input type="hidden" name="to_year" value="{{ $year }}">
        <div class="form-group"><label for="ls-from">Copy holidays from</label><select id="ls-from" name="from_year">@foreach($otherYears as $y)<option value="{{ $y }}" @selected($y === $year - 1)>{{ $y }}</option>@endforeach</select></div>
        <button class="btn btn-outline"><i class="fas fa-copy"></i> Copy to {{ $year }}</button>
        <small class="form-hint">Same day and month. Check holidays that move each year, such as Easter and Eid.</small>
    </form>
    @endif
</div>
@endif

{{-- ================================================================ Balances --}}
@if($tab === 'balances')
<div class="admin-panel">
    <div class="admin-panel-header" style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap">
        <div><h2 style="margin:0">Leave balances {{ $year }}</h2><p class="ls-muted" style="margin:4px 0 0">Without a balance, staff get the leave type's default allowance. A balance lets you change an individual's allowance, add carry-over or correct days used.</p></div>
        <form method="POST" action="{{ route('admin.hr.leave-settings.balances.set-up') }}">@csrf<input type="hidden" name="year" value="{{ $year }}">
            <button class="btn btn-primary" @disabled(! $employeesWithoutBalances) title="{{ $employeesWithoutBalances ? '' : 'Every current employee already has balances for this year' }}"><i class="fas fa-wand-magic-sparkles"></i> Set up {{ $year }} balances @if($employeesWithoutBalances)({{ $employeesWithoutBalances }} employee{{ $employeesWithoutBalances === 1 ? '' : 's' }})@endif</button>
        </form>
    </div>

    <form method="GET" class="admin-toolbar" style="margin:14px 0"><input type="hidden" name="tab" value="balances">
        <div class="search-box"><i class="fas fa-magnifying-glass"></i><input name="search" value="{{ $search }}" placeholder="Search employee name, email or number..." aria-label="Search employee"></div>
        <select name="type" aria-label="Leave type"><option value="">All leave types</option>@foreach($types as $type)<option value="{{ $type->id }}" @selected((int) request('type') === $type->id)>{{ $type->name }}</option>@endforeach</select>
        <select name="year" aria-label="Year">@foreach(range(now()->year - 2, now()->year + 1) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select>
        <button class="btn btn-outline">Filter</button>
    </form>

    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>No.</th><th>Employee</th><th>Leave type</th><th>Allowance</th><th>Accrued</th><th>Adjustments</th><th>Used</th><th>Remaining</th><th class="table-actions">Actions</th></tr></thead>
        <tbody>
        @forelse($balances as $balance)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td><strong>{{ $balance->employee?->user?->name ?? 'Employee #'.$balance->employee_id }}</strong><small class="admin-cell-hint">{{ $balance->employee?->employee_number }}</small></td>
                <td>{{ $balance->leaveType?->name ?? '-' }}</td>
                <td>{{ $fmt($balance->opening_balance) }}</td>
                <td>{{ $fmt($balance->accrued) }}</td>
                <td>{{ (float) $balance->adjustments > 0 ? '+' : '' }}{{ $fmt($balance->adjustments) }}</td>
                <td>{{ $fmt($balance->used) }}</td>
                <td><strong style="{{ (float) $balance->remaining < 0 ? 'color:#b42318' : '' }}">{{ $fmt($balance->remaining) }}</strong></td>
                <td class="table-actions"><div class="action-group">
                    <button type="button" class="btn-icon" data-modal-open="balance{{ $balance->id }}" title="Edit" aria-label="Edit balance"><i class="fas fa-pen"></i></button>
                    <form method="POST" action="{{ route('admin.hr.leave-settings.balances.destroy', $balance) }}" onsubmit="return confirm('Remove this balance? The leave type\'s default allowance will apply again.')">@csrf @method('DELETE')<button class="btn-icon danger" title="Remove" aria-label="Remove balance"><i class="fas fa-trash"></i></button></form>
                </div></td>
            </tr>
        @empty
            <tr><td colspan="9" class="ls-muted">No balances for {{ $year }}{{ $search !== '' || request('type') ? ' match these filters' : '' }}. @if($search === '' && ! request('type'))Use "Set up {{ $year }} balances" to create them from each leave type's allowance.@endif</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>

@foreach($balances as $balance)
@php($id = 'balance'.$balance->id)
@php($mine = $errorTab === $id)
<div class="eh-modal" id="{{ $id }}" aria-hidden="true" @if($mine) data-modal-autoopen @endif><div class="eh-modal-dialog">
    <div class="eh-modal-header"><div><h2>Edit balance</h2><p>{{ $balance->employee?->user?->name }} · {{ $balance->leaveType?->name }} · {{ $balance->year }}</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
    <form method="POST" action="{{ route('admin.hr.leave-settings.balances.update', $balance) }}">@csrf @method('PUT')
        <input type="hidden" name="_tab" value="{{ $id }}">
        <div class="eh-modal-body">
            @if($mine && $errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <div class="modal-grid">
                <div class="form-group"><label for="{{ $id }}-o">Allowance *</label><input id="{{ $id }}-o" type="number" step="0.5" min="0" max="366" name="opening_balance" required value="{{ $mine ? old('opening_balance') : $fmt($balance->opening_balance) }}"></div>
                <div class="form-group"><label for="{{ $id }}-a">Accrued</label><input id="{{ $id }}-a" type="number" step="0.5" min="0" max="366" name="accrued" value="{{ $mine ? old('accrued') : $fmt($balance->accrued) }}"></div>
                <div class="form-group"><label for="{{ $id }}-j">Adjustments</label><input id="{{ $id }}-j" type="number" step="0.5" min="-366" max="366" name="adjustments" value="{{ $mine ? old('adjustments') : $fmt($balance->adjustments) }}"><small class="form-hint">Carry-over or corrections. Use a minus for days taken off.</small></div>
                <div class="form-group"><label for="{{ $id }}-u">Used *</label><input id="{{ $id }}-u" type="number" step="0.5" min="0" max="366" name="used" required value="{{ $mine ? old('used') : $fmt($balance->used) }}"><small class="form-hint">Approved leave updates this automatically.</small></div>
            </div>
            <p class="ls-muted" style="margin:6px 0 0">Remaining = allowance + accrued + adjustments − used.</p>
        </div>
        <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save balance</button></div>
    </form>
</div></div>
@endforeach
@endif
@endsection
