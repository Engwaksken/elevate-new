{{-- Change a draft purchase request: a dialog over My Purchase Requests (see partials/record-modal-host). --}}
@php
    $returned = $purchaseRequest->approvals()->whereIn('decision', ['returned'])->latest('acted_at')->value('comments') ?: $purchaseRequest->approvalActions()->where('action', 'returned')->reorder('id', 'desc')->value('comments');
@endphp
<div class="eh-modal is-open" id="recordModal" data-record-modal data-record-modal-keep role="dialog" aria-modal="true" aria-labelledby="recordModalTitle"><div class="eh-modal-dialog eh-modal-lg" tabindex="-1">
<div class="eh-modal-header"><div><h2 id="recordModalTitle">Edit {{ $purchaseRequest->request_number }}</h2><p>Save it as a draft, or submit it for approval.</p></div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>
<form method="POST" action="{{ route('staff.purchase-requests.update', $purchaseRequest) }}">@csrf @method('PUT')
<div class="eh-modal-body">
@include('partials.record-modal-messages')
@if($returned)<div class="alert alert-info" role="status"><strong>Returned:</strong> {{ $returned }}</div>@endif
@include('staff.purchase-requests._fields', ['prefix' => 'pre', 'useOld' => $errors->any()])
</div>
<div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-outline" name="submit_now" value="0">Save draft</button><button class="btn btn-primary" name="submit_now" value="1"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit for approval</button></div>
</form></div></div>
