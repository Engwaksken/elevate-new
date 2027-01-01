@extends('layouts.admin')
@section('title','Users | ElevateHer360 Administration')
@section('content')
@php
    $forcedType = $forcedType ?? null;
    $isParticipantsView = $forcedType === 'participant';
    $canEditUsers = auth()->user()?->hasPermission('users.edit') ?? false;
    $canDeleteUsers = auth()->user()?->hasPermission('users.delete') ?? false;
    $canBulkSelect = $canEditUsers || $canDeleteUsers;
    $activeType = $forcedType ?? request('user_type');
@endphp

<div class="admin-page-header">
<div>
    <span class="admin-eyebrow">People & Access</span>
    <h1>{{ $isParticipantsView ? 'Participants' : 'Users' }}</h1>
    <p>{{ $isParticipantsView ? 'All participant accounts and their status.' : 'Manage participant, staff, mentor and employer accounts, access status and assigned roles.' }}</p>
</div>
<div class="admin-page-actions">
    <x-export-buttons>@if($canEditUsers)<button type="button" data-modal-open="importUsersModal"><i class="fas fa-file-arrow-up" aria-hidden="true"></i> Bulk upload</button>@endif</x-export-buttons>
    @unless($isParticipantsView)
        <a href="{{ route('admin.participants.index') }}" class="btn btn-outline"><i class="fas fa-user-graduate"></i> Participants</a>
    @endunless
    @if($canEditUsers)
        <button type="button" class="btn btn-primary" data-modal-open="createUserModal">
            <i class="fas fa-user-plus"></i> Add User
        </button>
    @endif
</div>
</div>
@include('partials.import-errors')

@php
    $selectedBranch = $isParticipantsView && request('branch_id')
        ? $branches->firstWhere('id', (int) request('branch_id'))
        : null;
    $scopeLabel = $selectedBranch ? ' · '.$selectedBranch->name : '';
    $statCards = $isParticipantsView
        ? [
            ['total', 'Total Participants', 'fa-user-graduate'],
            ['today', 'Registered Today', 'fa-calendar-day'],
            ['month', 'Registered This Month ('.now()->format('M Y').')', 'fa-calendar-week'],
            ['year', 'Registered This Year ('.now()->format('Y').')', 'fa-calendar'],
            ['active', 'Active', 'fa-user-check'],
            ['inactive', 'Inactive / Pending', 'fa-user-clock'],
        ]
        : [
            ['total','Total Users','fa-users'],
            ['participants','Participants','fa-user-graduate'],
            ['staff','Staff','fa-user-tie'],
            ['mentors','Mentors','fa-handshake-angle'],
            ['employers','Employers','fa-building'],
            ['inactive','Inactive / Pending','fa-user-clock'],
        ];
@endphp

@if($isParticipantsView && !empty($branchStats))
@php
    $branchLink = fn ($id) => route('admin.participants.index', array_filter(
        array_merge(request()->except(['page', 'branch_id']), ['branch_id' => $id]),
        fn ($v) => $v !== null && $v !== ''
    ));
@endphp
<div style="margin:6px 0 10px;color:#475467;font-size:.8rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em">Participants by Branch</div>
<div class="admin-stats-grid compact">
    <a href="{{ $branchLink(null) }}" class="admin-stat {{ $selectedBranch ? '' : 'is-active' }}">
        <span class="admin-stat-icon"><i class="fas fa-sitemap"></i></span>
        <div><small>All Branches</small><strong>{{ number_format($branchStats['all']) }}</strong></div>
    </a>
    @foreach($branchStats['items'] as $item)
        @continue($selectedBranch && $selectedBranch->id !== $item['branch']->id)
        <a href="{{ $branchLink($item['branch']->id) }}" class="admin-stat {{ $selectedBranch ? 'is-active' : '' }}" title="Show participants in {{ $item['branch']->name }}">
            <span class="admin-stat-icon"><i class="fas fa-location-dot"></i></span>
            <div>
                <small>{{ $item['branch']->name }}@unless($item['branch']->is_active) (inactive)@endunless</small>
                <strong>{{ number_format($item['count']) }}</strong>
            </div>
        </a>
    @endforeach
</div>
<div style="margin:6px 0 10px;color:#475467;font-size:.8rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em">Registrations{{ $scopeLabel }}</div>
@endif

<div class="admin-stats-grid compact">
@foreach($statCards as [$key,$label,$icon])
<div class="admin-stat">
    <span class="admin-stat-icon"><i class="fas {{ $icon }}"></i></span>
    <div><small>{{ $label }}</small><strong>{{ number_format($stats[$key] ?? 0) }}</strong></div>
</div>
@endforeach
</div>

@if($isParticipantsView)
    @include('admin.users.partials.participant-tabs')
@endif

@if($isParticipantsView && $participantTab === 'activity')
    @include('admin.users.partials.participant-activity')
@elseif($isParticipantsView && $participantTab === 'signins')
    @include('admin.users.partials.participant-signins')
@else
<div class="admin-panel">
<form method="GET" class="admin-toolbar" data-auto-filter>
    <div class="search-box">
        <i class="fas fa-magnifying-glass"></i>
        <input name="search" value="{{ request('search') }}" placeholder="Search name, email, phone or participant ID...">
    </div>

    @unless($isParticipantsView)
    <select name="user_type">
        <option value="">All user types</option>
        <option value="participant" @selected($activeType==='participant')>Participant</option>
        <option value="staff" @selected($activeType==='staff')>Staff</option>
        <option value="mentor" @selected($activeType==='mentor')>Mentor</option>
        <option value="employer" @selected($activeType==='employer')>Employer</option>
    </select>
    @endunless

    <select name="status">
        <option value="">All statuses</option>
        @foreach(['active','inactive','suspended','pending'] as $status)
        <option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst($status) }}</option>
        @endforeach
    </select>

    <select name="branch_id">
        <option value="">All branches</option>
        @foreach($branches as $branch)
        <option value="{{ $branch->id }}" @selected((int) request('branch_id')===$branch->id)>{{ $branch->name }}</option>
        @endforeach
    </select>

    @unless($isParticipantsView)
    <select name="department_id" aria-label="Department">
        <option value="">All departments</option>
        <option value="none" @selected(request('department_id')==='none')>Staff without a department</option>
        @foreach($departments as $department)
        <option value="{{ $department->id }}" @selected(request('department_id')===(string) $department->id)>{{ $department->name }}</option>
        @endforeach
    </select>
    @endunless

    <select name="gender" aria-label="Gender"><option value="">All genders</option>@foreach(\App\Support\PersonalDetails::GENDERS as $value => $label)<option value="{{ $value }}" @selected(request('gender')===$value)>{{ $label }}</option>@endforeach<option value="none" @selected(request('gender')==='none')>Not recorded</option></select>
    @if($canEditUsers)<select name="pwd" aria-label="Person with disability"><option value="">PWD: all</option><option value="yes" @selected(request('pwd')==='yes')>PWD only</option><option value="no" @selected(request('pwd')==='no')>Not PWD</option></select>@endif

    <select name="course_id">
        <option value="">All courses</option>
        @foreach($courses as $course)
        <option value="{{ $course->id }}" @selected((int) request('course_id')===$course->id)>{{ $course->title }}</option>
        @endforeach
    </select>

    <select name="cohort_id">
        <option value="">All cohorts</option>
        @foreach($cohorts as $cohort)
        <option value="{{ $cohort->id }}" @selected((int) request('cohort_id')===$cohort->id)>{{ $cohort->name }}</option>
        @endforeach
    </select>

    <select name="per_page">
        @foreach([10,20,25,50,100] as $n)
        <option value="{{ $n }}" @selected((int)request('per_page',20)===$n)>{{ $n }}/page</option>
        @endforeach
    </select>

    <button class="btn btn-primary btn-sm" data-auto-filter-submit>Apply</button>
    @if(collect(request()->only(['search','user_type','status','branch_id','department_id','gender','pwd','course_id','cohort_id']))->filter(fn ($v) => filled($v))->isNotEmpty())
        <a href="{{ $isParticipantsView ? route('admin.participants.index') : route('admin.users.index') }}" class="btn btn-outline btn-sm"><i class="fas fa-xmark"></i> Clear filters</a>
    @endif
</form>

@if($canBulkSelect)
<div class="admin-bulk-bar" id="usersBulkBar">
    <strong><span data-selected-count>0</span> selected</strong>
    <div class="admin-bulk-actions">
        @if($canEditUsers)
            <form method="POST" action="{{ route('admin.users.bulk-status') }}" data-bulk-form data-table="usersTable"
                  data-bulk-confirm="Update the status of {count} selected user(s)?" class="admin-bulk-status-form">
                @csrf
                <label for="bulkUserStatus" class="sr-only">New status</label>
                <select name="status" id="bulkUserStatus" class="form-select form-select-sm" required>
                    <option value="" disabled selected>Set status…</option>
                    @foreach(['active','inactive','suspended','pending'] as $status)
                        <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <button class="btn btn-primary btn-sm"><i class="fas fa-user-check"></i> Update Status</button>
            </form>
            @if(! $isParticipantsView && $departments->isNotEmpty())
            <form method="POST" action="{{ route('admin.users.bulk-department') }}" data-bulk-form data-table="usersTable"
                  data-bulk-confirm="Move the {count} selected user(s)? Staff get the new department's roles and lose the old one's; other account types are skipped."
                  class="admin-bulk-status-form">
                @csrf
                <label for="bulkUserDepartment" class="sr-only">Department</label>
                <select name="department_id" id="bulkUserDepartment" class="form-select form-select-sm" required>
                    <option value="" disabled selected>Set department…</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                    <option value="none">No department</option>
                </select>
                <button class="btn btn-primary btn-sm"><i class="fas fa-sitemap"></i> Update Department</button>
            </form>
            @endif
            @if($branches->isNotEmpty())
            <form method="POST" action="{{ route('admin.users.bulk-branch') }}" data-bulk-form data-table="usersTable"
                  data-bulk-confirm="Assign the {count} selected user(s) to this branch? Participants are moved to it; staff, mentors and employers keep their other branches."
                  class="admin-bulk-status-form">
                @csrf
                <label for="bulkUserBranch" class="sr-only">Branch</label>
                <select name="branch_id" id="bulkUserBranch" class="form-select form-select-sm" required>
                    <option value="" disabled selected>Set branch…</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}">{{ $branch->name }}@unless($branch->is_active) (inactive)@endunless</option>
                    @endforeach
                </select>
                <button class="btn btn-primary btn-sm"><i class="fas fa-location-dot"></i> Update Branch</button>
            </form>
            @endif
        @endif
        @if($canDeleteUsers)
            <form method="POST" action="{{ route('admin.users.bulk-destroy') }}" data-bulk-form data-table="usersTable"
                  data-bulk-confirm="Delete the {count} selected account(s)? Their enrolments, progress and submissions are removed too. This cannot be undone.">
                @csrf @method('DELETE')
                <button class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Delete Selected</button>
            </form>
        @endif
    </div>
</div>
@endif

<div class="admin-table-wrap">
<table class="admin-table" id="usersTable">
<thead>
<tr>
    @if($canBulkSelect)
        <th class="select-col"><input type="checkbox" data-select-all data-bulk-target="#usersBulkBar" aria-label="Select all users"></th>
    @endif
    <th>No.</th>
    <th>User</th>
    <th>Phone</th>
    <th>Type</th>
    <th>Gender</th>
    <th>Joined Date</th>
    <th>Status</th>
    <th>Roles</th>
    <th>Branches &amp; Courses</th>
    <th>Last Login</th>
    <th class="table-actions">Actions</th>
</tr>
</thead>
<tbody>
@forelse($users as $user)
<tr>
    @if($canBulkSelect)
        <td><input type="checkbox" data-row-select value="{{ $user->id }}" aria-label="Select {{ $user->name }}"></td>
    @endif
    <td>{{ $users->firstItem() + $loop->index }}</td>
    <td>
        <strong>{{ $user->name }}</strong>
        @if($user->participant_code)<span class="participant-code">{{ $user->participant_code }}</span>@endif
        <small class="admin-cell-hint">{{ $user->email }}</small>
    </td>
    <td>{{ $user->phone ?: '-' }}</td>
    <td>{{ ucfirst($user->user_type) }}</td>
    <td>{{ \App\Support\PersonalDetails::genderLabel($user->profile, '-') }}@if($canEditUsers && $user->profile?->is_pwd)<small class="admin-cell-hint" title="{{ \App\Support\PersonalDetails::impairmentsLabel($user->profile) ?: 'Type of impairment not recorded' }}">PWD</small>@endif</td>
    <td>{{ $user->created_at?->format('d M Y') ?: '-' }}</td>
    <td><span class="status-chip {{ $user->status }}">{{ ucfirst($user->status) }}</span></td>
    <td>
        @if($user->roles->count())
            {{ $user->roles->pluck('name')->join(', ') }}
        @else
            <span class="admin-cell-hint">No roles</span>
        @endif
    </td>
    <td>
        @if($user->user_type === 'staff' && $user->employee?->department_id && ($departmentName = $departments->firstWhere('id', $user->employee->department_id)?->name))
            <small class="admin-cell-hint" style="margin-top:0"><i class="fas fa-sitemap" aria-hidden="true"></i> {{ $departmentName }}</small>
        @endif
        @if($user->user_type === 'staff' && ($user->branches->isNotEmpty() || $user->instructedCourses->isNotEmpty()))
            @foreach($user->branches as $branch)<span class="branch-chip">{{ $branch->name }}</span>@endforeach
            @if($user->instructedCourses->isNotEmpty())
                <small class="admin-cell-hint" title="{{ $user->instructedCourses->pluck('title')->join(', ') }}">{{ $user->instructedCourses->count() }} {{ \Illuminate\Support\Str::plural('course', $user->instructedCourses->count()) }}</small>
            @endif
        @elseif($user->user_type === 'participant' && ($user->profile?->branch || $user->enrolments->isNotEmpty()))
            {{-- Participants keep one branch on their profile; cohorts come from their enrolments. --}}
            @if($user->profile?->branch)<span class="branch-chip">{{ $user->profile->branch->name }}</span>@endif
            @php
                $activeParticipantEnrolments = $user->enrolments->filter(fn ($enrolment) =>
                    ! in_array($enrolment->status, \App\Services\EnrolmentService::INACTIVE_STATUSES, true)
                );
                $participantCohorts = $activeParticipantEnrolments->pluck('cohort.name')->filter()->unique();
                $coreEnrolments = $activeParticipantEnrolments->filter(fn ($enrolment) =>
                    $enrolment->course && $enrolment->course->compulsoryFor->isEmpty()
                );
                $coreCourses = $coreEnrolments->pluck('course.title')->filter()->unique();
                $enrolledCourseIds = $activeParticipantEnrolments->pluck('course_id')->map(fn ($id) => (int) $id)->all();
                $missingCompulsoryCourses = $coreEnrolments
                    ->flatMap(fn ($enrolment) => $enrolment->course->compulsoryCourses)
                    ->unique('id')
                    ->reject(fn ($course) => in_array((int) $course->id, $enrolledCourseIds, true));
            @endphp
            @if($participantCohorts->isNotEmpty())
                <small class="admin-cell-hint">{{ $participantCohorts->join(', ') }}</small>
            @endif
            @if($coreCourses->isNotEmpty())
                <small class="admin-cell-hint">{{ $coreCourses->join(', ') }}</small>
            @elseif($activeParticipantEnrolments->isNotEmpty())
                <small class="admin-cell-hint">No active core course</small>
            @endif
            @if($missingCompulsoryCourses->isNotEmpty())
                <small class="admin-cell-hint" style="color:#b54708"><strong>Missing compulsory:</strong> {{ $missingCompulsoryCourses->pluck('title')->join(', ') }}</small>
                @if($canEditUsers)
                    <form method="POST" action="{{ route('admin.participants.sync-compulsory', $user) }}" style="margin-top:6px">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm"><i class="fas fa-arrows-rotate"></i> Assign missing</button>
                    </form>
                @endif
            @endif
        @else
            <span class="admin-cell-hint">-</span>
        @endif
    </td>
    <td>{{ optional($user->last_login_at)->format('d M Y H:i') ?: '-' }}</td>
    <td class="table-actions">
        @if($canEditUsers)
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="editUser{{ $user->id }}">
                <i class="fas fa-pen"></i> Edit
            </button>
        @endif
        @if($canEditUsers && $user->hasTwoFactor() && $user->id !== auth()->id() && (! $user->isSuperAdmin() || auth()->user()->isSuperAdmin()))
            <form method="POST" action="{{ route('admin.users.two-step.reset', $user) }}" style="display:inline"
                  onsubmit="return confirm('Turn off two-step sign-in for this person? Do this only if you are sure they asked for it, for example after losing their phone.')">
                @csrf @method('DELETE')
                <button class="btn btn-outline btn-sm"><i class="fas fa-shield-halved"></i> Turn off two-step</button>
            </form>
        @endif
        @if($canDeleteUsers && $user->id !== auth()->id() && ! $user->isSuperAdmin())
            <form method="POST" action="{{ route('admin.users.bulk-destroy') }}" style="display:inline"
                  onsubmit="return confirm('Delete {{ addslashes($user->name) }}? Their enrolments, progress and submissions are removed too. This cannot be undone.')">
                @csrf @method('DELETE')
                <input type="hidden" name="ids[]" value="{{ $user->id }}">
                <button class="btn btn-outline btn-sm" aria-label="Delete {{ $user->name }}"><i class="fas fa-trash"></i> Delete</button>
            </form>
        @endif
        @if(! $canEditUsers && ! $canDeleteUsers)
            <span class="admin-cell-hint">-</span>
        @endif
    </td>
</tr>
@empty
<tr><td colspan="{{ $canBulkSelect ? 12 : 11 }}"><div class="admin-empty">No users found.</div></td></tr>
@endforelse
</tbody>
</table>
</div>

<div class="admin-pagination">{{ $users->links() }}</div>
</div>
@endif

@if($canEditUsers)
@php
    $roleGroups = \App\Support\RoleGroups::group($roles);
    $userFormTabs = [
        'account' => ['label' => 'Account', 'icon' => 'fa-id-card', 'fields' => ['name', 'email', 'phone']],
        'personal' => ['label' => 'Gender & Disability', 'icon' => 'fa-person', 'fields' => \App\Support\PersonalDetails::FIELDS],
        'access' => ['label' => 'Roles & Access', 'icon' => 'fa-user-shield', 'fields' => ['user_type', 'status', 'roles', 'roles.*']],
        'assignments' => ['label' => 'Department & Branches', 'icon' => 'fa-building', 'fields' => ['department_id', 'branches', 'branches.*', 'courses', 'courses.*']],
        'security' => ['label' => 'Security', 'icon' => 'fa-lock', 'fields' => ['password', 'password_confirmation']],
    ];
@endphp

<div class="eh-modal" id="createUserModal" aria-hidden="true">
<div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header">
    <div><h2>Add User</h2><p>Create a participant or staff account.</p></div>
    <button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button>
</div>

<form method="POST" action="{{ route('admin.users.store') }}">
@csrf
<input type="hidden" name="sync_assignments" value="1">
<div class="eh-modal-body">
<x-form-tabs id="user-create" label="New user details" :tabs="$userFormTabs">
<x-form-tab name="account">
<div class="modal-grid">
    <div class="form-group full"><label>Full Name *</label><input name="name" value="{{ old('name') }}" required></div>
    <div class="form-group"><label>Email *</label><input type="email" name="email" value="{{ old('email') }}" required></div>
    <div class="form-group"><label>Phone</label><input name="phone" value="{{ old('phone') }}"></div>
</div>
</x-form-tab>

<x-form-tab name="personal"><div class="modal-grid">
@include('partials.personal-details-fields', ['profile' => null, 'id' => 'create-user', 'useOld' => ! old('_edit_user')])
</div></x-form-tab>

<x-form-tab name="access">
<div class="modal-grid">
    <div class="form-group"><label>User Type *</label>
        <select name="user_type" required>
            <option value="participant" @selected(old('user_type')==='participant')>Participant</option>
            <option value="staff" @selected(old('user_type')==='staff')>Staff</option>
            <option value="mentor" @selected(old('user_type')==='mentor')>Mentor</option>
            <option value="employer" @selected(old('user_type')==='employer')>Employer</option>
        </select>
    </div>

    <div class="form-group"><label>Status *</label>
        <select name="status" required>
            @foreach(['active','inactive','suspended','pending'] as $status)
            <option value="{{ $status }}" @selected(old('status','active')===$status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
    </div>

    @include('admin.users._roles', ['selectedRoles' => old('roles', []), 'prefix' => 'create'])
</div>
</x-form-tab>

<x-form-tab name="assignments">
@include('admin.users._assignments', ['assignedBranches' => old('branches', []), 'assignedCourses' => old('courses', []), 'prefix' => 'create', 'isParticipant' => old('user_type', 'participant') === 'participant', 'assignedDepartment' => old('department_id')])
</x-form-tab>

<x-form-tab name="security">
<div class="modal-grid">
    <div class="form-group full"><p class="form-hint" style="margin:0">The user is emailed their login details with a <strong>temporary password</strong> and asked to change it after signing in. Leave the fields blank to generate one automatically, or set it yourself.</p></div>
    <div class="form-group"><label>Temporary password</label><input type="password" name="password" autocomplete="new-password" placeholder="Leave blank to generate"><small class="form-hint">If set: minimum 8 characters, mixed case and a number.</small></div>
    <div class="form-group"><label>Confirm password</label><input type="password" name="password_confirmation" autocomplete="new-password" placeholder="Only if you set a password"></div>
</div>
</x-form-tab>
</x-form-tabs>
</div>

<div class="eh-modal-footer">
    <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
    <button class="btn btn-primary">Create User</button>
</div>
</form>
</div>
</div>

{{-- Edit forms are only needed where the user list is shown. --}}
@if(! $isParticipantsView || $participantTab === 'participants')
@foreach($users as $user)
<div class="eh-modal" id="editUser{{ $user->id }}" aria-hidden="true">
<div class="eh-modal-dialog eh-modal-lg">
<div class="eh-modal-header">
    <div><h2>Edit User</h2><p>{{ $user->name }}@if($user->participant_code) · Participant ID {{ $user->participant_code }}@endif</p></div>
    <button type="button" class="eh-modal-close" data-modal-close><i class="fas fa-xmark"></i></button>
</div>

<form method="POST" action="{{ route('admin.users.update',$user) }}">
@csrf @method('PUT')
<input type="hidden" name="sync_assignments" value="1">
<input type="hidden" name="_edit_user" value="{{ $user->id }}">
<div class="eh-modal-body">
@if($errors->any() && (int) old('_edit_user') === $user->id)<div class="alert alert-danger" role="alert" style="margin-bottom:12px">@foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>@endif
<x-form-tabs id="user-edit-{{ $user->id }}" label="User details" :tabs="$userFormTabs">
<x-form-tab name="account">
<div class="modal-grid">
    <div class="form-group full"><label>Full Name *</label><input name="name" value="{{ $user->name }}" required></div>
    <div class="form-group"><label>Email *</label><input type="email" name="email" value="{{ $user->email }}" required></div>
    <div class="form-group"><label>Phone</label><input name="phone" value="{{ $user->phone }}"></div>
</div>
</x-form-tab>

<x-form-tab name="personal"><div class="modal-grid">
@include('partials.personal-details-fields', ['profile' => $user->profile, 'id' => 'edit-user-'.$user->id, 'useOld' => (int) old('_edit_user') === $user->id])
</div></x-form-tab>

<x-form-tab name="access">
<div class="modal-grid">
    <div class="form-group"><label>User Type *</label>
        <select name="user_type" required>
            <option value="participant" @selected($user->user_type==='participant')>Participant</option>
            <option value="staff" @selected($user->user_type==='staff')>Staff</option>
            <option value="mentor" @selected($user->user_type==='mentor')>Mentor</option>
            <option value="employer" @selected($user->user_type==='employer')>Employer</option>
        </select>
    </div>

    <div class="form-group"><label>Status *</label>
        <select name="status" required>
            @foreach(['active','inactive','suspended','pending'] as $status)
            <option value="{{ $status }}" @selected($user->status===$status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
    </div>

    @include('admin.users._roles', ['selectedRoles' => $user->roles->modelKeys(), 'prefix' => 'edit-'.$user->id])
</div>
</x-form-tab>

<x-form-tab name="assignments">
@include('admin.users._assignments', ['assignedBranches' => $user->isParticipant() ? ($user->profile?->branch_id ? [$user->profile->branch_id] : []) : $user->branches->pluck('id')->all(), 'assignedCourses' => $user->isParticipant() ? $user->enrolments->where('status', '!=', 'withdrawn')->pluck('course_id')->all() : $user->instructedCourses->pluck('id')->all(), 'prefix' => 'edit-'.$user->id, 'isParticipant' => $user->isParticipant(), 'assignedDepartment' => $user->employee?->department_id])
</x-form-tab>

<x-form-tab name="security">
<div class="modal-grid">
    <div class="form-group"><label>New Password</label><input type="password" name="password" autocomplete="new-password"><small class="form-hint">Leave blank to keep the current password. A password set here is temporary: the user must change it at their next sign-in.</small></div>
    <div class="form-group"><label>Confirm New Password</label><input type="password" name="password_confirmation" autocomplete="new-password"></div>
</div>
</x-form-tab>
</x-form-tabs>
</div>

<div class="eh-modal-footer">
    <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
    <button class="btn btn-primary">Save Changes</button>
</div>
</form>
</div>
</div>
@endforeach
@endif
@endif

@if($errors->any())
<script>
document.addEventListener('DOMContentLoaded', function () {
    @if(old('_edit_user'))
    document.querySelector('[data-modal-open="editUser{{ (int) old('_edit_user') }}"]')?.click();
    @else
    document.querySelector('[data-modal-open="createUserModal"]')?.click();
    @endif
});
</script>
@endif
<script>
document.addEventListener('change', function (event) {
    const branch = event.target.closest('input[name="branches[]"]');
    if (!branch || !branch.checked) return;
    const form = branch.closest('form');
    const userType = form?.querySelector('select[name="user_type"]');
    if (userType?.value !== 'participant') return;
    form.querySelectorAll('input[name="branches[]"]').forEach(input => { if (input !== branch) input.checked = false; });
});
// Roles: show the groups that fit the account type (others are disabled so they are not sent) and keep the count current.
(function () {
    function refresh(form) {
        const picker = form?.querySelector('[data-role-picker]');
        if (!picker) return;
        const type = form.querySelector('select[name="user_type"]')?.value;
        const audience = type === 'staff' ? 'staff' : 'partner';
        picker.querySelectorAll('[data-role-audience]').forEach(group => {
            const show = group.dataset.roleAudience === audience;
            group.hidden = !show;
            group.querySelectorAll('input').forEach(input => { input.disabled = !show; });
        });
        picker.querySelector('[data-role-help-staff]').hidden = audience !== 'staff';
        picker.querySelector('[data-role-help-partner]').hidden = audience === 'staff';
        picker.querySelector('[data-role-count]').textContent = '(' + picker.querySelectorAll('input:checked:not(:disabled)').length + ' selected)';
    }
    document.addEventListener('change', event => {
        if (event.target.matches('select[name="user_type"], [data-role-picker] input')) refresh(event.target.closest('form'));
    });
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-role-picker]').forEach(p => refresh(p.closest('form'))));
})();
// Department applies to staff only; say which roles the chosen department brings.
(function () {
    const defaultHint = 'Staff get an employee record with an automatic number, and the roles of their department.';
    function refresh(form) {
        const type = form.querySelector('select[name="user_type"]')?.value;
        form.querySelectorAll('[data-staff-only]').forEach(el => { el.hidden = type !== 'staff'; });
        const select = form.querySelector('[data-department-select]');
        const hint = form.querySelector('[data-department-hint]');
        if (!select || !hint) return;
        const roles = select.selectedOptions[0]?.dataset.roles;
        hint.textContent = roles ? 'Also gets: ' + roles + ' (from the department).' : defaultHint;
    }
    document.addEventListener('change', function (event) {
        if (event.target.matches('select[name="user_type"], [data-department-select]')) refresh(event.target.closest('form'));
    });
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-department-select]').forEach(s => refresh(s.closest('form'))));
})();
</script>
@if($canEditUsers)
@include('partials.bulk-upload-modal', [
    'id' => 'importUsersModal', 'title' => 'Bulk upload users', 'noun' => 'users',
    'action' => route('admin.users.import'), 'template' => route('admin.users.import-template'),
    'columns' => \App\Services\Users\UserImporter::columns(),
    'notes' => 'Each person gets an email with a temporary password, exactly as when added one by one. Staff also get an employee record with an automatic employee number.',
    'guide' => 'Roles: '.\App\Models\Role::orderBy('name')->pluck('name')->join(', ').'.',
])
@endif
@endsection
