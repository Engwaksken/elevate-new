@extends('layouts.admin')
@section('title','HR Operations | ElevateHer360 Administration')
@section('content')
@include('admin.dashboard._tabs')
<div class="admin-page-header">
    <div><span class="admin-eyebrow">Human Resources</span><h1>HR Operations</h1><p>Recruitment, the employee directory, policies, staff documents, leave and performance in one place.</p></div>
    <div class="admin-page-actions">
        @if(auth()->user()->hasPermission('hr.manage'))
            <a href="{{ route('admin.hr.recruitment.index') }}#new" class="btn btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Post a job</a>
        @endif
    </div>
</div>
@include('admin.hr.partials.nav')

<div class="admin-stats-grid compact">
@foreach([
    ['employees','Employees','fa-users', route('admin.hr.employees.index')],
    ['on_leave','Staff currently on leave','fa-person-walking-luggage', '#hr-current-leave'],
    ['open_vacancies','Open vacancies','fa-briefcase', route('admin.hr.recruitment.index', ['status' => 'open'])],
    ['new_applicants','New applicants','fa-inbox', route('admin.hr.recruitment.index')],
    ['shortlisted','Shortlisted / interview','fa-list-check', route('admin.hr.recruitment.index')],
    ['staff_outstanding','Staff with outstanding items','fa-triangle-exclamation', route('admin.hr.compliance.index', ['filter' => 'outstanding'])],
    ['documents_to_review','Documents to review','fa-file-circle-check', route('admin.hr.compliance.index').'#review'],
    ['policies','Active policies','fa-scale-balanced', route('admin.hr.policies.index')],
    ['policies_to_approve','Signed policies to approve','fa-file-signature', route('admin.hr.policies.index')],
    ['leave_pending','Leave requests pending','fa-calendar-minus', route('admin.hr.leave.index')],
] as [$key,$label,$icon,$url])
<a class="admin-stat" href="{{ $url }}"><span class="admin-stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><div><small>{{ $label }}</small><strong>{{ number_format($stats[$key] ?? 0) }}</strong></div></a>
@endforeach
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin:16px 0">
    <section class="admin-panel" id="hr-current-leave">
        <h2 style="margin-top:0;font-size:1.05rem">Staff currently on leave</h2>
        @forelse($currentLeave as $leave)
            <div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid var(--ad-border,#eee)">
                <div><a href="{{ route('admin.hr.employees.show', $leave->employee) }}"><strong>{{ $leave->employee?->user?->name ?? 'Staff member' }}</strong></a><small class="admin-cell-hint">{{ $leave->leaveType?->name ?? 'Leave' }}</small></div>
                <div style="text-align:right">Returns {{ $leave->end_date?->copy()->addDay()->format('d M Y') }}<small class="admin-cell-hint">Through {{ $leave->end_date?->format('d M Y') }}</small></div>
            </div>
        @empty<div class="admin-empty">No staff are currently on approved leave.</div>@endforelse
    </section>
    <section class="admin-panel">
        <h2 style="margin-top:0;font-size:1.05rem">Contracts for review (next 3 months)</h2>
        @forelse($upcomingContracts as $contract)
            <div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid var(--ad-border,#eee)">
                <a href="{{ route('admin.hr.employees.show', $contract->employee) }}">{{ $loop->iteration }}. <strong>{{ $contract->employee?->user?->name ?? 'Staff member' }}</strong></a>
                <span>Expires {{ $contract->end_date?->format('d M Y') }}</span>
            </div>
        @empty<div class="admin-empty">No active contracts expire in the next three months.</div>@endforelse
    </section>
</div>

<section class="admin-panel" style="min-width:0">
<x-form-tabs id="hr" label="HR lists" :tabs="[
    'leave-balances' => ['label' => 'Staff leave balances '.now()->year, 'icon' => 'fa-calendar-days'],
    'interviews' => ['label' => 'Upcoming interviews ('.$stats['interviews'].')', 'icon' => 'fa-comments'],
    'vacancies' => ['label' => 'Open vacancies ('.$stats['open_vacancies'].')', 'icon' => 'fa-briefcase'],
    'outstanding' => ['label' => 'Outstanding documents & policies ('.$stats['staff_outstanding'].')', 'icon' => 'fa-triangle-exclamation'],
]">
    <x-form-tab name="leave-balances">
        <form method="GET" action="{{ route('admin.hr.dashboard') }}#hr-leave-balances" class="admin-toolbar" data-auto-filter>
            <div class="search-box"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input name="search" style="width:100%!important;max-width:none!important" value="{{ $balanceSearch }}" placeholder="Search staff or leave type..." aria-label="Search leave balances"></div>
            <select name="staff" aria-label="Staff member"><option value="">All staff</option>@foreach($balanceStaff as $person)<option value="{{ $person->id }}" @selected((int) request('staff') === $person->id)>{{ $person->user?->name ?? 'Employee '.$person->employee_number }}</option>@endforeach</select>
            <select name="leave_type" aria-label="Leave type"><option value="">All leave types</option>@foreach($balanceTypes as $type)<option value="{{ $type->id }}" @selected((int) request('leave_type') === $type->id)>{{ $type->name }}</option>@endforeach</select>
            <select name="per_page" aria-label="Rows per page">@foreach([10,25,50,100] as $n)<option value="{{ $n }}" @selected($balancePerPage === $n)>{{ $n }}/page</option>@endforeach</select>
            <button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.hr.dashboard') }}#hr-leave-balances" class="btn btn-outline btn-sm">Reset</a>
        </form>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Staff member</th><th>Leave type</th><th>Remaining</th></tr></thead><tbody>
        @forelse($leaveBalances as $balance)
            <tr><td><a href="{{ route('admin.hr.employees.show', $balance->employee) }}">{{ $balance->employee?->user?->name ?? 'Staff member' }}</a></td><td>{{ $balance->leaveType?->name ?? 'Leave' }}</td><td>{{ number_format((float) $balance->remaining, 2) }} days</td></tr>
        @empty<tr><td colspan="3" class="admin-empty">{{ $balancesFiltered ? 'No leave balances match these filters.' : 'No leave balance records for this year.' }}</td></tr>@endforelse
        </tbody></table></div>
        {{ $leaveBalances->links() }}
    </x-form-tab>
    <x-form-tab name="interviews">
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Applicant</th><th>Vacancy</th><th>When</th><th>How</th></tr></thead><tbody>
        @forelse($upcomingInterviews as $interview)
            <tr><td><strong>{{ $interview->applicant->name }}</strong></td><td><a href="{{ route('admin.hr.recruitment.show', [$interview->vacancy, 'tab' => 'interviews']) }}">{{ $interview->vacancy->title }}</a></td><td>{{ $interview->scheduled_at->format('D d M Y, H:i') }}</td><td>{{ \App\Models\RecruitmentInterview::MODES[$interview->mode] ?? $interview->mode }}</td></tr>
        @empty<tr><td colspan="4"><div class="admin-empty">No interviews scheduled.</div></td></tr>@endforelse
        </tbody></table></div>
        @if($stats['interviews'] > $upcomingInterviews->count())<p class="admin-cell-hint" style="margin:12px 0 0">Showing the next {{ $upcomingInterviews->count() }}.</p>@endif
    </x-form-tab>
    <x-form-tab name="vacancies">
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Job</th><th>Closes</th><th>Applicants</th></tr></thead><tbody>
        @forelse($vacancies as $vacancy)
            <tr><td><a href="{{ route('admin.hr.recruitment.show', $vacancy) }}"><strong>{{ $vacancy->title }}</strong></a></td><td>{{ $vacancy->closing_date?->format('d M Y') ?? 'No closing date' }}</td><td>{{ number_format($vacancy->applicants_count) }}</td></tr>
        @empty<tr><td colspan="3"><div class="admin-empty">No open vacancies. <a href="{{ route('admin.hr.recruitment.index') }}">Post one</a>.</div></td></tr>@endforelse
        </tbody></table></div>
        @if($stats['open_vacancies'] > $vacancies->count())<p style="margin:12px 0 0"><a href="{{ route('admin.hr.recruitment.index', ['status' => 'open']) }}">See all {{ $stats['open_vacancies'] }} open vacancies</a></p>@endif
    </x-form-tab>
    <x-form-tab name="outstanding">
        @if(auth()->user()->hasPermission('hr.manage') && $outstanding->isNotEmpty())
            <form method="POST" action="{{ route('admin.hr.compliance.remind') }}" style="display:flex;justify-content:flex-end;margin-bottom:12px">@csrf<input type="hidden" name="scope" value="all"><button class="btn btn-outline btn-sm"><i class="fas fa-bell" aria-hidden="true"></i> Remind all</button></form>
        @endif
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Staff member</th><th>Documents missing</th><th>Policies to sign</th></tr></thead><tbody>
        @forelse($outstanding as $row)
            <tr><td><strong>{{ $row['user']->name }}</strong></td><td>{{ $row['documents'] }}</td><td>{{ $row['policies'] }}</td></tr>
        @empty<tr><td colspan="3"><div class="admin-empty">Every staff member is up to date.</div></td></tr>@endforelse
        </tbody></table></div>
        @if($stats['staff_outstanding'] > $outstanding->count())<p style="margin:12px 0 0"><a href="{{ route('admin.hr.compliance.index', ['filter' => 'outstanding']) }}">See all {{ $stats['staff_outstanding'] }} staff</a></p>@endif
    </x-form-tab>
</x-form-tabs>
</section>
@endsection
