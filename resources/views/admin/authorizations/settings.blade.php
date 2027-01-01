@extends('layouts.admin')
@section('title','Authorization settings | ElevateHer360 Administration')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow"><a href="{{ route('admin.authorizations.index') }}">Authorizations</a></span><h1>Authorization settings</h1></div></div>
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Who decides</h2><p>Change this under Users, by giving people the role.</p></div></div>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Step</th><th>Role</th><th>People</th></tr></thead><tbody>
        <tr><td>Review</td><td>Accountant</td><td>{{ $accountants->pluck('name')->implode(', ') ?: ($approvers->isNotEmpty() ? 'Nobody. A Head of Finance can review, but then a different one must approve.' : 'Nobody') }}</td></tr>
        <tr><td>Approve</td><td>Head of Finance</td><td>{{ $approvers->pluck('name')->implode(', ') ?: 'Nobody' }}</td></tr>
        <tr><td>Authorize</td><td>Executive Director</td><td>{{ $executives->pluck('name')->implode(', ') ?: 'Nobody' }}</td></tr>
    </tbody></table></div>
</section>
<section class="admin-panel" style="margin-bottom:16px">
    <div class="admin-panel-head"><div><h2>Purchase requests and concept notes</h2></div></div>
    @if($policy->enabled())
        <p>Since {{ $policy->since()->timezone(config('app.timezone'))->format('d M Y H:i') }}, every newly submitted purchase request and concept note needs the Accountant, the Head of Finance and the Executive Director. This cannot be switched off here.</p>
    @else
        <p>They still follow the earlier approval steps. When you switch this on, every request submitted from then on needs the Executive Director. New reimbursement requisitions stop, and staff use Staff refunds instead.</p>
        <p><strong>Requests already in progress keep the earlier steps</strong> and are never shown as authorized: {{ collect($inProgress)->map(fn ($n, $label) => $n.' '.strtolower($label))->implode(' and ') }} now. A request that is returned and submitted again follows the new steps.</p>
        <form method="POST" action="{{ route('admin.authorizations.settings.save') }}">@csrf<input type="hidden" name="setting" value="enforce">
            <label class="modal-check"><input type="checkbox" name="confirm" value="1" required> <span>The Executive Director and Finance agreed to this. I understand it cannot be switched off here.</span></label>
            <p><button class="btn btn-primary">Require the Executive Director's authorization</button></p>
        </form>
    @endif
</section>
<section class="admin-panel">
    <div class="admin-panel-head"><div><h2>Reading receipts with AI</h2><p>Optional. The Accountant can always check receipts by hand.</p></div></div>
    @if(! $active)
        <p>No AI provider is active under Platform Configuration, so receipts are checked by hand.</p>
    @elseif(! $active->supportsFiles())
        <p>The active provider ({{ $active->provider }}) is not set up to read files, so receipts are checked by hand.</p>
    @else
        <form method="POST" action="{{ route('admin.authorizations.settings.save') }}">@csrf<input type="hidden" name="setting" value="ai">
            <label class="modal-check"><input type="checkbox" name="approve_ai" value="1" @checked($policy->receiptDestination() === $active->destination())> <span>Send receipt files to {{ $active->provider }} to be read. Receipts can contain names, phone numbers and card details.</span></label>
            <small class="form-hint">If the provider or its address changes, receipts stop going out until you approve it here again.</small>
            <p><button class="btn btn-primary">Save</button></p>
        </form>
    @endif
</section>
@endsection
