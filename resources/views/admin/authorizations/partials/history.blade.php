{{-- Approval history. Expects $record. $requester = true hides comments the requester should not read. --}}
@php $requester ??= ! $record->discussableBy(auth()->user()); $renewed = $record->terms_version > 1; @endphp
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Approval history</h2></div></div>
    <div class="admin-table-wrap"><table class="admin-table">
        <thead><tr><th>When</th><th>What</th><th>Who</th><th>Amount</th><th>Comments</th></tr></thead>
        <tbody>
        @forelse($record->approvalActions as $action)
            <tr>
                <td>{{ $action->created_at?->format('d M Y H:i') }}</td>
                <td>{{ $action->label() }}@if($renewed)<small class="admin-cell-hint">Version {{ $action->terms_version }}</small>@endif</td>
                <td>{{ $action->actor_name ?? 'System' }}<small class="admin-cell-hint">{{ $action->actor_role }}</small></td>
                <td>{{ $action->amount !== null ? \App\Support\Money::show($action->amount, $action->currency) : '-' }}</td>
                <td>{{ ! $requester || $action->visible_to_requester ? ($action->comments ?: '-') : '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="admin-empty">Nothing recorded yet.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
