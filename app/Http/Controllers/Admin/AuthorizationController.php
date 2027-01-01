<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Concerns\OpensRecordDialogs;
use App\Http\Controllers\Controller;
use App\Models\AiIntegration;
use App\Models\ConceptNote;
use App\Models\FinanceDiscussionComment;
use App\Models\PaymentVoucher;
use App\Models\PurchaseRequest;
use App\Models\StaffRefund;
use App\Services\AuditService;
use App\Services\Files\FilePreviewService;
use App\Services\Finance\AuthorizationPolicy;
use App\Services\Finance\AuthorizationQueue;
use App\Services\Finance\AuthorizationService;
use App\Services\Finance\DiscussionService;
use App\Support\FinanceRoles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Refunds, purchase requests and concept notes waiting for Finance or the Executive Director. */
class AuthorizationController extends Controller
{
    use ExportsTables;
    use OpensRecordDialogs;

    public const KINDS = ['refund' => StaffRefund::class, 'procurement' => PurchaseRequest::class, 'concept_note' => ConceptNote::class];

    public function index(Request $request, AuthorizationQueue $queue)
    {
        $user = $request->user();
        abort_unless(FinanceRoles::isTeam($user) || $user->isSuperAdmin(), 403);
        $show = in_array($request->query('show'), ['mine', 'progress', 'authorized'], true) ? $request->query('show') : (FinanceRoles::isTeam($user) ? 'mine' : 'progress');
        $rows = $queue->rows($user, $show, $request->query('kind'), trim((string) $request->query('search')));

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Authorizations', $rows, [
                'Reference' => fn ($r) => $r->reference(), 'Type' => fn ($r) => AuthorizationQueue::KIND_LABELS[$r->authorizationKind()], 'For' => fn ($r) => $r->headline(), 'Requester' => fn ($r) => AuthorizationQueue::requesterName($r),
                'Amount' => fn ($r) => $r->terms()[0], 'Currency' => fn ($r) => $r->terms()[1], 'Status' => fn ($r) => $r->statusLabel(), 'Authorized on' => fn ($r) => $r->authorized_at?->format('d M Y'),
            ]);
        }

        return $this->listing($user, $queue, $rows, $show);
    }

    /** The list, with one request open over it when $dialog names a view. */
    private function listing($user, AuthorizationQueue $queue, $rows, string $show, ?string $dialog = null, array $data = [])
    {
        return view('admin.authorizations.index', ['dialog' => $dialog, 'dialogData' => $data, 'rows' => $rows, 'show' => $show, 'counts' => $queue->counts($user), 'enabled' => app(AuthorizationPolicy::class)->enabled()]);
    }

    /** A purchase request as Finance and the Executive Director need it, without the procurement pages. */
    public function purchase(Request $request, PurchaseRequest $purchaseRequest, AuthorizationQueue $queue)
    {
        $user = $request->user();
        abort_unless(FinanceRoles::isTeam($user) || $user->hasPermission('procurement.view'), 403);
        abort_if($purchaseRequest->status === 'draft' && ! $purchaseRequest->approvalActions()->exists(), 404);

        $data = ['record' => $purchaseRequest->load('items', 'requester:id,name', 'budgetLine', 'activity', 'quotations.supplier', 'approvals.user:id,name', 'purchaseOrders')];
        if ($this->wantsDialogOnly($request)) {
            return view('admin.authorizations.purchase', $data);
        }
        if (! FinanceRoles::isTeam($user) && ! $user->isSuperAdmin()) {
            return view('partials.record-page', ['title' => $purchaseRequest->request_number, 'backUrl' => route('admin.procurement.requests.index'), 'backLabel' => 'Purchase requests', 'dialog' => 'admin.authorizations.purchase', 'dialogData' => $data]);
        }
        $show = FinanceRoles::isTeam($user) ? 'mine' : 'progress';

        return $this->listing($user, $queue, $queue->rows($user, $show, null, ''), $show, 'admin.authorizations.purchase', $data);
    }

    public function decide(Request $request, string $kind, int $id, AuthorizationService $authorization)
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,return,reject'], 'comments' => ['nullable', 'string', 'max:3000'], 'version' => ['required', 'integer']]);
        $record = $authorization->decide($this->find($kind, $id), $request->user(), $data['decision'], $data['comments'] ?? null, (int) $data['version']);

        return back()->with('success', $record->reference().': '.match ($record->status) {
            'finance_reviewed' => 'recommended. The Head of Finance decides next.',
            'finance_approved' => 'approved by Finance. The Executive Director decides next.',
            'rejected' => 'rejected.',
            $record::returnedStatus() => 'returned to the requester.',
            default => 'authorized.',
        });
    }

    public function discuss(Request $request, string $kind, int $id, DiscussionService $discussion)
    {
        $record = $this->find($kind, $id);
        abort_unless($record->discussableBy($request->user()), 403);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'], 'needs_clarification' => ['nullable', 'boolean'], 'parent_id' => ['nullable', 'integer'], 'mentions' => ['nullable', 'array', 'max:20'], 'mentions.*' => ['integer'],
            'files' => ['nullable', 'array', 'max:'.PaymentVoucher::MAX_FILES], 'files.*' => PaymentVoucher::FILE_RULES,
        ], PaymentVoucher::fileMessages('files'));
        $discussion->post($record, $request->user(), $data, $request->file('files', []));

        return redirect()->to(url()->previous().'#discussion')->with('success', 'Message added.');
    }

    public function discussionFile(Request $request, FinanceDiscussionComment $comment, int $file, FilePreviewService $preview)
    {
        abort_unless($comment->subject?->discussableBy($request->user()), 403);
        $document = $comment->files[$file] ?? abort(404);
        abort_unless(Storage::disk('local')->exists($document['path']), 404);

        return $preview->wantsPreview($request) ? $preview->respond($request, 'local', $document['path'], $document['name']) : Storage::disk('local')->download($document['path'], $document['name']);
    }

    public function settings(Request $request, AuthorizationPolicy $policy)
    {
        abort_unless(AuthorizationPolicy::manages($request->user()), 403);
        $open = fn (string $model, array $statuses) => $model::where('authorization_required', false)->whereIn('status', $statuses)->count();

        return view('admin.authorizations.settings', [
            'policy' => $policy, 'active' => AiIntegration::activeSystem(),
            'inProgress' => ['Purchase requests' => $open(PurchaseRequest::class, ['submitted', 'manager_approved', 'finance_approved', 'procurement_review', 'approved', 'sourcing']), 'Concept notes' => $open(ConceptNote::class, ['submitted'])],
            'executives' => FinanceRoles::forStage('authorize'), 'approvers' => FinanceRoles::forStage('approve'),
            'accountants' => FinanceRoles::forStage('review')->reject(fn ($u) => FinanceRoles::approves($u)),
        ]);
    }

    public function saveSettings(Request $request, AuthorizationPolicy $policy, AuditService $audit)
    {
        abort_unless(AuthorizationPolicy::manages($request->user()), 403);
        $data = $request->validate(['setting' => ['required', Rule::in(['enforce', 'ai'])], 'confirm' => ['required_if:setting,enforce', 'accepted_if:setting,enforce'], 'approve_ai' => ['nullable', 'boolean']]);

        if ($data['setting'] === 'enforce') {
            foreach (['review' => 'an Accountant', 'approve' => 'a Head of Finance', 'authorize' => 'an Executive Director'] as $stage => $who) {
                if (FinanceRoles::forStage($stage)->isEmpty()) {
                    return back()->with('error', "Give someone the role of {$who} first. Otherwise every request would stop there.");
                }
            }
            $policy->enable();
            $audit->log('finance_authorization', 'enforcement_enabled', null, [], ['since' => $policy->since()?->toIso8601String()]);

            return back()->with('success', 'New purchase requests and concept notes now need the Executive Director\'s authorization.');
        }

        $active = AiIntegration::activeSystem();
        $destination = $request->boolean('approve_ai') && $active?->supportsFiles() ? $active->destination() : null;
        $policy->approveReceiptDestination($destination);
        $audit->log('finance_authorization', 'receipt_ai_changed', null, [], ['destination' => $destination]);

        return back()->with('success', $destination ? "Receipts will be read by {$active->provider}." : 'Receipts are checked by hand only.');
    }

    private function find(string $kind, int $id): Model
    {
        return (self::KINDS[$kind] ?? abort(404))::findOrFail($id);
    }
}
