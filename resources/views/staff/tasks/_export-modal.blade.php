{{-- Download a week's or a month's tasks as CSV or PDF, plus the detailed weekly report. --}}
<div class="eh-modal" id="task-export" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="task-export-title">
<div class="eh-modal-dialog">
<form method="GET" action="{{ route('staff.tasks.index') }}" data-task-export data-export-group>
    <div class="eh-modal-header">
        <div><h2 id="task-export-title">Export tasks</h2><p>Tasks that start, are due or were finished in the period you choose.</p></div>
        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
    </div>
    <div class="eh-modal-body"><div class="modal-grid">
        <div class="form-group"><label for="te-period">Period</label>
            <select id="te-period" name="period" data-export-period>
                <option value="week">Weekly</option>
                <option value="month">Monthly</option>
            </select>
        </div>
        <div class="form-group" data-export-for="week"><label for="te-week">Any day in the week</label>
            <input id="te-week" type="date" name="week" value="{{ $isCurrentWeek ? today()->toDateString() : $weekStart->toDateString() }}">
        </div>
        <div class="form-group" data-export-for="month" hidden><label for="te-month">Month</label>
            <select id="te-month" name="month">
                @for($i = -1; $i < 24; $i++)
                    @php $m = today()->startOfMonth()->subMonthsNoOverflow($i); @endphp
                    <option value="{{ $m->format('Y-m') }}" @selected($i === 0)>{{ $m->format('F Y') }}</option>
                @endfor
            </select>
        </div>
        @if($hasTeam)
        <div class="form-group full"><label for="te-who">Whose tasks</label>
            <select id="te-who" name="who">
                <option value="">Mine</option>
                <option value="team" @selected($view === 'team' && ! request('member'))>Everyone in my team</option>
                @foreach($team as $member)<option value="{{ $member->id }}" @selected($view === 'team' && (int) request('member') === $member->id)>{{ $member->name }}</option>@endforeach
            </select>
        </div>
        @endif
    </div>
    <x-export-columns :url="route('staff.tasks.index', ['export' => 'csv', 'period' => 'week'])" inline />
    <p class="st-muted" data-export-for="week"><i class="fas fa-circle-info" aria-hidden="true"></i> For a report with KPI progress and day-by-day tasks, open <a href="{{ route('staff.tasks.weekly-report', array_filter(['week' => $weekStart->toDateString(), 'member' => $view === 'team' ? request('member') : null])) }}">the weekly report (PDF)</a> for the week of {{ $weekStart->format('d M Y') }}.</p>
    </div>
    <div class="eh-modal-footer">
        <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
        <button class="btn btn-outline" name="export" value="csv"><i class="fas fa-file-csv"></i> CSV (Excel)</button>
        <button class="btn btn-primary" name="export" value="pdf"><i class="fas fa-file-pdf"></i> PDF</button>
    </div>
</form>
</div>
</div>
<script>
document.querySelectorAll('[data-task-export]').forEach(form => {
    const period = form.querySelector('[data-export-period]');
    const sync = () => form.querySelectorAll('[data-export-for]').forEach(box => { box.hidden = box.dataset.exportFor !== period.value; });
    period.addEventListener('change', sync);
    sync();
});
</script>
