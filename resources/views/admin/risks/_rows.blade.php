{{-- Register rows, shared by the Compliance & Risks tab and the full register. --}}
<div class="admin-table-wrap"><table class="admin-table">
<thead><tr><th>Risk</th><th>Level</th><th>Owner</th><th>Plan</th><th>Review by</th><th>Status</th><th class="table-actions">Actions</th></tr></thead>
<tbody>
@forelse($rows as $r)
<tr>
    <td><strong>{{ $r->title }}</strong><small class="admin-cell-hint">{{ $r->reference }} · {{ $r->category }}</small></td>
    <td>@include('admin.risks._level', ['level' => $r->level(), 'score' => $r->score()])</td>
    <td>{{ $r->owner?->name ?? 'No owner' }}</td>
    <td>{{ Str::limit($r->plan, 110) }}@if($r->progress)<small class="admin-cell-hint">Progress: {{ Str::limit($r->progress, 90) }}</small>@endif</td>
    <td style="white-space:nowrap">{{ $r->review_date->format('d M Y') }}@if($r->reviewIsDue())<small class="admin-cell-hint" style="color:#b42318;font-weight:700">Review due</small>@endif</td>
    <td>{{ \App\Models\Risk::STATUSES[$r->status] ?? $r->status }}</td>
    <td class="table-actions"><div class="action-group">
        <button class="btn-icon" type="button" data-modal-open="risk{{ $r->id }}" aria-label="{{ $canManage ? 'Edit' : 'Update' }} {{ $r->reference }}" title="{{ $canManage ? 'Edit' : 'Update' }}"><i class="fas fa-pen" aria-hidden="true"></i></button>
        @if($canDelete)<form method="POST" action="{{ route('admin.risks.destroy', $r) }}" onsubmit="return confirm('Delete {{ $r->reference }} for good? To keep its history, close it instead.')">@csrf @method('DELETE')<button class="btn-icon danger" aria-label="Delete {{ $r->reference }}" title="Delete"><i class="fas fa-trash" aria-hidden="true"></i></button></form>@endif
    </div></td>
</tr>
@empty
<tr><td colspan="7"><div class="admin-empty">{{ $empty }}</div></td></tr>
@endforelse
</tbody></table></div>
