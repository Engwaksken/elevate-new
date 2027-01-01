<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Concerns\OpensRecordDialogs;
use App\Http\Controllers\Controller;
use App\Models\PaymentVoucher;
use App\Models\StaffRefund;
use App\Models\StaffRefundReceipt;
use App\Services\Finance\AuthorizationService;
use App\Services\Finance\RefundReconciliation;
use App\Services\Finance\RefundService;
use App\Support\FinanceRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Refund claims for Finance and the Executive Director. Administrators can follow them but take no step. */
class RefundController extends Controller
{
    use ExportsTables;
    use OpensRecordDialogs;

    public function __construct(private RefundService $refunds) {}

    public function index(Request $request)
    {
        $this->view($request);
        $query = $this->visible()->withCount('receipts')->latest('submitted_at')->latest('id');
        if (isset(StaffRefund::STATUS_LABELS[$request->query('status')])) {
            $query->where('status', $request->query('status'));
        }
        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($q) => $q->where('reference', 'like', "%{$search}%")->orWhere('staff_name', 'like', "%{$search}%")->orWhere('purpose', 'like', "%{$search}%"));
        }
        foreach (['from' => '>=', 'to' => '<='] as $field => $operator) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($field))) {
                $query->whereDate('submitted_at', $operator, $request->query($field));
            }
        }
        if ($request->query('receipts') === 'attention') {
            $query->whereHas('receipts', fn ($q) => $q->whereNotIn('status', StaffRefundReceipt::VERIFIED));
        }
        if ($format = $this->exportFormat($request)) {
            // Payment details stay on the page.
            return $this->exportTable($format, 'Staff refunds', $query->with('budgetLine', 'programme:id,name', 'project:id,name', 'financeReviewer:id,name', 'financeApprover:id,name', 'authorizer:id,name'), [
                'Reference' => 'reference', 'Staff' => 'staff_name', 'Staff number' => 'staff_number', 'Department' => 'department', 'Purpose' => 'purpose', 'Programme' => 'programme.name', 'Project' => 'project.name', 'Budget line' => fn ($r) => $r->budgetLine?->label() ?? $r->cost_centre,
                'Currency' => 'currency', 'Spent' => 'total_spent', 'Claimed' => 'amount_requested', 'Authorized' => 'authorized_amount', 'Paid' => 'paid_amount', 'Status' => fn ($r) => $r->statusLabel(),
                'Submitted' => fn ($r) => $r->submitted_at?->format('d M Y'), 'Reviewed by' => 'financeReviewer.name', 'Approved by' => 'financeApprover.name', 'Authorized by' => 'authorizer.name', 'Authorized on' => fn ($r) => $r->authorized_at?->format('d M Y'),
            ]);
        }

        return $this->listing($query);
    }

    /** The list, with one claim open over it when $dialog names a view. */
    private function listing($query, ?string $dialog = null, array $data = [])
    {
        return view('admin.finance.refunds.index', [
            'dialog' => $dialog,
            'dialogData' => $data,
            'refunds' => $query->paginate(20)->withPath(route('admin.finance.refunds.index'))->withQueryString(),
            'stats' => $this->visible()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(Request $request, StaffRefund $refund, RefundReconciliation $reconciliation, AuthorizationService $authorization)
    {
        $this->view($request);
        abort_if($refund->status === 'draft', 404);
        $user = $request->user();
        if ((int) $refund->user_id === (int) $user->id) {
            return redirect()->route('staff.refunds.show', $refund);
        }

        $data = [
            'record' => $refund->load('items.receipts', 'receipts.items', 'receipts.checks.user:id,name', 'receipts.verifier:id,name', 'activity', 'programme', 'project', 'budgetLine', 'vouchers.payer:id,name'),
            'summary' => $reconciliation->summary($refund),
            'duplicates' => $refund->receipts->mapWithKeys(fn ($r) => [$r->id => $r->status === 'duplicate_suspected' ? $reconciliation->duplicateOf($r) : null]),
            'canCheck' => $refund->authorizationStage() === 'review' && $authorization->refusal($refund, $user) === null,
            'canPay' => $refund->status === 'authorized' && FinanceRoles::pays($user) && (int) $refund->user_id !== (int) $user->id,
            'accounts' => ReconciliationController::accounts(),
        ];

        // The dialog alone when the list page asks for it, otherwise the list with the dialog open.
        return $this->wantsDialogOnly($request)
            ? view('admin.finance.refunds.show', $data)
            : $this->listing($this->visible()->withCount('receipts')->latest('submitted_at')->latest('id'), 'admin.finance.refunds.show', $data);
    }

    public function verify(Request $request, StaffRefundReceipt $receipt)
    {
        $data = $request->validate([
            'merchant' => ['required', 'string', 'max:190'], 'receipt_number' => ['nullable', 'string', 'max:100'],
            'receipt_date' => ['required', 'date', 'before_or_equal:today'], 'currency' => ['required', 'regex:/^[A-Za-z]{3}$/'],
            'total' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/'], 'tax' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:1000'],
        ], ['reason.required' => 'Say what you checked.']);
        $data['currency'] = strtoupper($data['currency']);
        $this->refunds->verifyReceipt($receipt, $request->user(), $data + ['receipt_number' => null, 'tax' => null], $data['reason']);

        return back()->with('record_tab', 'receipts')->with('success', 'Receipt checked.');
    }

    public function justify(Request $request, StaffRefund $refund)
    {
        $this->refunds->justify($refund, $request->user(), $request->validate(['discrepancy_note' => ['required', 'string', 'max:2000']])['discrepancy_note']);

        return back()->with('record_tab', 'receipts')->with('success', 'Explanation saved.');
    }

    public function pay(Request $request, StaffRefund $refund)
    {
        // Before any file is stored; RefundService checks again inside the transaction.
        abort_unless(FinanceRoles::pays($request->user()), 403);
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/'], 'payment_method' => ['required', Rule::in(array_keys(PaymentVoucher::METHODS))],
            'payment_reference' => ['required', 'string', 'max:150'], 'paid_on' => ['required', 'date', 'before_or_equal:today'], 'paid_from_account' => ['nullable', 'string', 'max:120'],
            'proof' => ['nullable', 'array', 'max:'.PaymentVoucher::MAX_FILES], 'proof.*' => PaymentVoucher::FILE_RULES,
        ], PaymentVoucher::fileMessages('proof'));
        $proof = $request->file('proof') ? PaymentVoucher::storeFiles($request->file('proof'), 'finance/proofs') : [];
        try {
            $voucher = $this->refunds->pay($refund, $request->user(), $data, $proof);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete(array_column($proof, 'path'));
            throw $e;
        }

        return back()->with('record_tab', 'payment')->with('success', "Payment recorded on voucher {$voucher->voucher_number}.");
    }

    public function reverse(Request $request, PaymentVoucher $voucher)
    {
        abort_unless($voucher->staff_refund_id, 404);
        $this->refunds->reverse($voucher, $request->user(), $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']);

        return back()->with('record_tab', 'payment')->with('success', "Payment {$voucher->voucher_number} reversed. The claim is waiting for payment again.");
    }

    private function visible()
    {
        return StaffRefund::where('status', '!=', 'draft');
    }

    private function view(Request $request): void
    {
        abort_unless(FinanceRoles::isTeam($request->user()) || $request->user()->isSuperAdmin(), 403);
    }
}
