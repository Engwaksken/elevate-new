{{-- Needs $e. --}}
@php $chip = $e->isOverdue() || $e->status === 'Lost' ? 'background:#fee4e2;color:#b42318' : ($e->isOpen() ? 'background:#d1e9ff;color:#1849a9' : 'background:#dcfae6;color:#05603a'); @endphp
<span class="status-chip" style="{{ $chip }}">{{ $e->status }}</span>@if($e->isOverdue())<small class="admin-cell-hint">Overdue</small>@endif
