@extends('layouts.app')
@section('content')
<div class="card"><h1>Employer Jobs</h1>
@if(!empty($priorities))
<h2 style="font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;color:#475467;margin:10px 0"><i class="fas fa-bolt" aria-hidden="true"></i> Your priorities</h2>
<div class="admin-stats-grid">
    @foreach($priorities as $item)
        <x-stat-card :label="$item['label']" :value="$item['value']" :icon="$item['icon']" :href="$item['url']"
            :tone="$item['value'] > 0 ? ($item['tone'] === 'default' ? null : $item['tone']) : 'success'"
            :hint="$item['value'] > 0 ? ($item['tone'] === 'warning' ? 'Waiting on you' : null) : 'All clear'" />
    @endforeach
</div>
@endif

@if($employer->status==='approved')
<form method="POST" action="{{ route('employer.jobs.store') }}">@csrf
<label>Job title</label><input name="title" required>
<label>Industry</label><input name="industry">
<label>Location</label><input name="location">
<label>Country</label><input name="country">
<label>Description</label><textarea name="description"></textarea>
<label>Requirements</label><textarea name="requirements"></textarea>
<label>Skills (comma separated)</label><input name="skills_text">
<label>Deadline</label><input type="date" name="application_deadline">
<label>Positions</label><input type="number" name="positions" value="1">
<button>Submit Job</button>
</form>
@else
<p>Your employer profile must be approved before posting jobs.</p>
@endif
</div>
<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0 8px"><h2>Posted Jobs</h2><x-export-buttons /></div>
@foreach($jobs as $job)<div class="card">{{ $job->title }} · {{ $job->status }}</div>@endforeach
{{ $jobs->links() }}
@endsection
