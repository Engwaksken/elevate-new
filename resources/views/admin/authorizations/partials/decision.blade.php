{{-- Where a request is in Accountant > Head of Finance > Executive Director, and the decision form for whoever is next. Expects $record. --}}
@php
    $stage = $record->authorizationStage();
    $refusal = $stage ? app(\App\Services\Finance\AuthorizationService::class)->refusal($record, auth()->user()) : null;
    [$termsAmount, $termsCurrency] = $record->terms();
    $people = ['review' => [$record->financeReviewer, $record->finance_reviewed_at], 'approve' => [$record->financeApprover, $record->finance_approved_at], 'authorize' => [$record->authorizer, $record->authorized_at]];
    $verb = ['review' => 'Recommend', 'approve' => 'Approve', 'authorize' => 'Authorize'];
@endphp
<style>
.auth-steps{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 14px;padding:0;list-style:none}
.auth-steps li{flex:1 1 170px;border:1px solid #e4e7ec;border-radius:10px;padding:8px 12px;background:#fff}
.auth-steps li.done{border-color:#12b76a;background:#ecfdf3}
.auth-steps li.now{border-color:#800000}
.auth-steps strong,.auth-steps small{display:block}
.auth-steps small{color:#667085}
.auth-actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin-top:10px}
</style>
<section class="admin-panel" style="margin-bottom:16px">
    <ol class="auth-steps" aria-label="Approval steps">
        @foreach(\App\Support\FinanceRoles::STAGE_LABELS as $key => $label)
            @php [$person, $at] = $people[$key]; @endphp
            <li class="{{ $at ? 'done' : ($stage === $key ? 'now' : '') }}"><strong>{{ $label }}</strong><small>@if($at){{ $person?->name ?? 'Former staff member' }}, {{ $at->format('d M Y H:i') }}@elseif($stage === $key)Waiting @else Not yet @endif</small></li>
        @endforeach
    </ol>
    @if($stage && $refusal === null)
        <form method="POST" action="{{ route('admin.authorizations.decide', [$record->authorizationKind(), $record->getKey()]) }}">@csrf
            <input type="hidden" name="version" value="{{ $record->terms_version }}">
            <p style="margin:0 0 8px"><strong>{{ $verb[$stage] }} {{ \App\Support\Money::show($termsAmount, $termsCurrency) }}?</strong></p>
            <div class="form-group"><label for="auth-comments">Comments</label><textarea id="auth-comments" name="comments" rows="2" maxlength="3000">{{ old('comments') }}</textarea><small class="form-hint">Needed to return or reject. The requester sees the reason for a return or rejection, not other comments.</small></div>
            <div class="auth-actions">
                <button class="btn btn-outline" name="decision" value="reject" onclick="return confirm('Reject {{ $record->reference() }}? This closes it.')">Reject</button>
                <button class="btn btn-outline" name="decision" value="return">Return for correction</button>
                <button class="btn btn-primary" name="decision" value="approve">{{ $verb[$stage] }}</button>
            </div>
        </form>
    @elseif($stage)
        <p class="form-hint" style="margin:0">{{ $refusal }}</p>
    @elseif($record->isAuthorized())
        <p style="margin:0">The Executive Director authorized <strong>{{ \App\Support\Money::show($record->authorized_amount, $record->authorized_currency) }}</strong>.</p>
    @endif
</section>
