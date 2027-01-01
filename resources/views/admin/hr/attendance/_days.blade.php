{{-- Days of one person. $days: date => day, $actions: whether HR can correct a day. --}}
@php $chips = ['attended' => 'approved', 'fieldwork' => 'approved', 'travel' => 'approved', 'absent' => 'rejected', 'short' => 'rejected', 'missing_punch' => 'pending', 'no_record' => 'pending']; @endphp
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Day</th><th>In</th><th>Out</th><th>Hours</th><th>Result</th><th>Note</th>@if($actions ?? false)<th class="table-actions">Action</th>@endif</tr></thead>
<tbody>
@forelse($days as $date => $d)
    <tr>
        <td>{{ \Carbon\Carbon::parse($date)->format('D d M') }}</td>
        <td>{{ $d['in'] ?? '-' }}@if($d['late'])<small class="admin-cell-hint">{{ $d['late'] }} min late</small>@endif</td>
        <td>{{ $d['out'] ?? '-' }}@if($d['early'])<small class="admin-cell-hint">{{ $d['early'] }} min early</small>@endif</td>
        <td>{{ $d['worked'] ? sprintf('%d:%02d', intdiv($d['worked'], 60), $d['worked'] % 60) : '-' }}@php $b = in_array($d['status'], ['attended', 'short'], true) ? \App\Services\Attendance\AttendanceCalculator::balance($d['worked'], $d['required'] ?? 0) : 0; @endphp @if($b > 0 || $d['status'] === 'short')<small class="admin-cell-hint">{{ sprintf('%d:%02d', intdiv(abs($b), 60), abs($b) % 60) }} {{ $b > 0 ? 'extra' : 'too few' }}</small>@endif</td>
        <td><span class="status-chip {{ $chips[$d['status']] ?? 'draft' }}">{{ \App\Services\Attendance\AttendanceCalculator::LABELS[$d['status']] }}</span></td>
        <td>{{ $d['note'] }}@if($d['adjusted']) Corrected by HR.@endif</td>
        @if($actions ?? false)<td class="table-actions">@if(! in_array($d['status'], ['future', 'not_employed'], true))<button type="button" class="btn btn-outline btn-sm" data-modal-open="correct-day" onclick="document.getElementById('correct-date').value='{{ $date }}'">Correct</button>@endif</td>@endif
    </tr>
@empty
    <tr><td colspan="7"><div class="admin-empty">No verified days for this month.</div></td></tr>
@endforelse
</tbody></table></div>
