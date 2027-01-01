<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\BudgetLine;
use App\Models\FinanceRequisition;
use App\Models\PaymentVoucher;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\AuditService;
use App\Services\Finance\BudgetBalance;
use App\Services\Finance\FinanceNumbers;
use App\Services\NotificationDispatcher;
use App\Services\Payroll\PayrollService;
use App\Services\Procurement\SupplierPaymentService;
use App\Support\FinanceAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Payment vouchers: prepared from an approved requisition or a purchase order,
 * approved by someone other than the preparer, then marked paid. Paying a supplier
 * sends the proof of payment to the supplier and to procurement.
 */
class PaymentVoucherController extends Controller
{
    public function index(Request $request)
    {
        $query = PaymentVoucher::with(['budgetLine.activity:id,title,activity_code', 'preparer:id,name', 'approver:id,name', 'payer:id,name', 'requisition:id,requisition_number', 'purchaseOrder:id,po_number', 'payrollRun:id,reference', 'supplier:id,name,email'])->latest('voucher_date')->latest('id');

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }
        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('voucher_number', 'like', "%{$search}%")->orWhere('payee_name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")->orWhere('payment_reference', 'like', "%{$search}%"));
        }

        return view('admin.finance.vouchers', [
            'vouchers' => $query->paginate((int) $request->get('per_page', 20))->withQueryString(),
            'readyRequisitions' => FinanceRequisition::with('requester:id,name', 'budgetLine')->where('status', 'approved')
                ->whereDoesntHave('vouchers', fn ($v) => $v->where('status', '!=', 'cancelled'))->latest()->get(),
            'readyOrders' => PurchaseOrder::with('supplier:id,name', 'purchaseRequest:id,request_number,budget_line_id')
                ->whereIn('status', ['issued', 'partially_received', 'received', 'completed'])
                ->whereDoesntHave('vouchers', fn ($v) => $v->where('status', '!=', 'cancelled'))->latest()->get(),
            'accounts' => ReconciliationController::accounts(),
            'stats' => collect(PaymentVoucher::STATUSES)->mapWithKeys(fn ($s) => [$s => PaymentVoucher::where('status', $s)->count()])
                ->put('paid_total', PaymentVoucher::where('status', 'paid')->sum('amount')),
        ]);
    }

    public function store(Request $request, FinanceNumbers $numbers, BudgetBalance $balance, AuditService $audit)
    {
        \App\Support\FinanceCodes::resolveOther($request);
        $data = $request->validate([
            'source' => ['required', Rule::in(['requisition', 'purchase_order', 'direct'])],
            'finance_requisition_id' => ['required_if:source,requisition', 'nullable', 'exists:finance_requisitions,id'],
            'purchase_order_id' => ['required_if:source,purchase_order', 'nullable', 'exists:purchase_orders,id'],
            'budget_line_id' => ['required_if:source,direct', 'nullable', 'exists:budget_lines,id'],
            'payee_name' => ['required_if:source,direct', 'nullable', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required_if:source,direct', 'nullable', 'numeric', 'min:0.01'],
            'payment_method' => ['required', Rule::in(array_keys(PaymentVoucher::METHODS))],
            'voucher_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'gl_code' => ['nullable', 'string', 'max:100'],
        ]);

        $voucher = ['payment_method' => $data['payment_method'], 'voucher_date' => $data['voucher_date'], 'notes' => $data['notes'] ?? null];

        if ($data['source'] === 'requisition') {
            $req = FinanceRequisition::findOrFail($data['finance_requisition_id']);
            if ($req->status !== 'approved' || $req->vouchers()->where('status', '!=', 'cancelled')->exists()) {
                throw ValidationException::withMessages(['finance_requisition_id' => 'Only an approved requisition without a voucher can be paid.']);
            }
            $voucher += [
                'payee_type' => 'staff', 'payee_name' => $req->payee_name ?: $req->requester?->name, 'finance_requisition_id' => $req->id,
                'activity_id' => $req->activity_id, 'budget_line_id' => $req->budget_line_id, 'amount' => $req->amount, 'currency' => $req->currency,
                'description' => ($data['description'] ?? null) ?: $req->requisition_number.': '.$req->purpose,
            ];
        } elseif ($data['source'] === 'purchase_order') {
            $po = PurchaseOrder::with('purchaseRequest', 'supplier')->findOrFail($data['purchase_order_id']);
            if ($po->vouchers()->where('status', '!=', 'cancelled')->exists()) {
                throw ValidationException::withMessages(['purchase_order_id' => 'This purchase order already has a voucher.']);
            }
            if ($refusal = $po->purchaseRequest?->commitmentRefusal($po->total_amount, $po->currency)) {
                throw ValidationException::withMessages(['purchase_order_id' => $refusal]);
            }
            $voucher += [
                'payee_type' => 'supplier', 'supplier_id' => $po->supplier_id, 'payee_name' => $po->supplier?->name, 'purchase_order_id' => $po->id,
                'activity_id' => $po->purchaseRequest?->activity_id, 'budget_line_id' => $po->purchaseRequest?->budget_line_id,
                'amount' => $po->total_amount, 'currency' => $po->currency,
                'description' => ($data['description'] ?? null) ?: 'Payment for purchase order '.$po->po_number,
            ];
        } else {
            $line = BudgetLine::findOrFail($data['budget_line_id']);
            $available = $balance->line($line)['available'];
            if ((float) $data['amount'] > $available + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Only '.$line->currency.' '.number_format(max($available, 0), 2).' is left on this budget line.']);
            }
            $supplier = Supplier::where('name', $data['payee_name'])->first();
            $voucher += [
                'payee_type' => $supplier ? 'supplier' : 'other', 'supplier_id' => $supplier?->id, 'payee_name' => $data['payee_name'],
                'activity_id' => $line->activity_id, 'budget_line_id' => $line->id, 'amount' => $data['amount'], 'currency' => $line->currency,
                'description' => ($data['description'] ?? null) ?: 'Payment',
            ];
        }

        // Blank GL: the requisition's GL code, else the budget line's (its GL code, then its line code).
        $sourceLine = isset($voucher['budget_line_id']) ? BudgetLine::find($voucher['budget_line_id']) : null;
        $voucher['gl_code'] = ($data['gl_code'] ?? null) ?: (isset($req) ? $req->gl_code : null) ?: ($sourceLine?->gl_code ?: $sourceLine?->code);

        $created = DB::transaction(fn () => PaymentVoucher::create($voucher + [
            'voucher_number' => $numbers->voucher(), 'status' => 'draft', 'prepared_by' => $request->user()->id,
        ]));
        $audit->log('payment_vouchers', 'created', $created, [], $created->toArray());

        return back()->with('success', "Voucher {$created->voucher_number} prepared. Someone other than you must approve it.");
    }

    public function approve(Request $request, PaymentVoucher $voucher, AuditService $audit, NotificationDispatcher $notifications)
    {
        abort_unless($voucher->status === 'draft', 422, 'Only draft vouchers can be approved.');
        if (! FinanceAccess::isIndependent($request->user(), $voucher->prepared_by)) {
            return back()->with('error', 'The person who prepared a voucher cannot approve it.');
        }
        if ($voucher->payroll_run_id && ! FinanceAccess::isIndependent($request->user(), $voucher->payrollRun()->value('prepared_by'))) {
            return back()->with('error', 'The person who prepared a payroll cannot approve its voucher.');
        }
        if ($refusal = $this->notAuthorized($voucher)) {
            return back()->with('error', $refusal);
        }
        $old = $voucher->toArray();
        $voucher->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        $audit->log('payment_vouchers', 'approved', $voucher, $old, $voucher->fresh()->toArray());

        if ($voucher->preparer) {
            $notifications->notify($voucher->preparer, 'payment_voucher', "Voucher {$voucher->voucher_number} approved", 'Ready to pay.', route('admin.finance.vouchers.index', ['search' => $voucher->voucher_number]));
        }

        return back()->with('success', "Voucher {$voucher->voucher_number} approved.");
    }

    public function pay(Request $request, PaymentVoucher $voucher, AuditService $audit, SupplierPaymentService $payments)
    {
        abort_unless($voucher->status === 'approved', 422, 'Only approved vouchers can be marked paid.');
        if ($refusal = $this->notAuthorized($voucher)) {
            return back()->with('error', $refusal);
        }
        $data = $request->validate(['payment_reference' => ['required', 'string', 'max:190'], 'paid_on' => ['nullable', 'date'], 'paid_from_account' => ['nullable', 'string', 'max:120'],
            'proof' => [$voucher->isSupplierPayment() ? 'required' : 'nullable', 'array', 'max:'.PaymentVoucher::MAX_FILES], 'proof.*' => PaymentVoucher::FILE_RULES,
            'supplier_email' => ['nullable', 'email', 'max:190'],
        ], PaymentVoucher::fileMessages('proof'));
        $proof = $request->file('proof') ? PaymentVoucher::storeFiles($request->file('proof'), 'finance/proofs') : null;
        $old = $voucher->toArray();

        DB::transaction(function () use ($voucher, $data, $request, $proof) {
            $voucher->update(['status' => 'paid', 'proof_documents' => $proof, 'payment_reference' => $data['payment_reference'], 'paid_by' => $request->user()->id, 'paid_at' => $data['paid_on'] ?? now(), 'paid_from_account' => trim($data['paid_from_account'] ?? '') ?: null]);
            $voucher->requisition?->update(['status' => 'paid']);
        });
        $audit->log('payment_vouchers', 'paid', $voucher, $old, $voucher->fresh()->toArray());
        app(PayrollService::class)->voucherPaid($voucher);

        return $voucher->isSupplierPayment()
            ? $this->sendProof($voucher, $request, $payments, "Voucher {$voucher->voucher_number} marked paid.")
            : back()->with('success', "Voucher {$voucher->voucher_number} marked paid.");
    }

    /** Attach or replace the proof of a payment already made to a supplier, and send it. */
    public function proof(Request $request, PaymentVoucher $voucher, SupplierPaymentService $payments)
    {
        abort_unless($voucher->isSupplierPayment() && $voucher->status === 'paid', 404);
        $request->validate([
            'proof' => [$voucher->proof_documents ? 'nullable' : 'required', 'array', 'max:'.PaymentVoucher::MAX_FILES], 'proof.*' => PaymentVoucher::FILE_RULES,
            'supplier_email' => ['nullable', 'email', 'max:190'],
        ], PaymentVoucher::fileMessages('proof'));
        if ($request->file('proof')) {
            $old = array_column($voucher->proof_documents ?? [], 'path');
            $voucher->update(['proof_documents' => PaymentVoucher::storeFiles($request->file('proof'), 'finance/proofs')]);
            Storage::disk('local')->delete($old);
        }

        return $this->sendProof($voucher, $request, $payments, 'Proof of payment saved.');
    }

    private function sendProof(PaymentVoucher $voucher, Request $request, SupplierPaymentService $payments, string $done)
    {
        $email = $request->input('supplier_email');
        $sent = $payments->sendProof($voucher, $request->user(), $email);
        $done .= ' Procurement has been notified.';

        return $sent
            ? back()->with('success', "{$done} The proof of payment was sent to {$email}.")
            : back()->with('success', $done)->with('error', $email
                ? 'The supplier email was not sent. Check the mail settings, then use "Send proof".'
                : 'The supplier was not emailed because there is no email address. Use "Send proof" to add one.');
    }

    public function cancel(Request $request, PaymentVoucher $voucher, AuditService $audit)
    {
        abort_if(in_array($voucher->status, ['paid', 'cancelled'], true), 422, 'Paid or cancelled vouchers cannot be cancelled.');
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $old = $voucher->toArray();
        $voucher->update(['status' => 'cancelled', 'notes' => trim(($voucher->notes ? $voucher->notes."\n" : '').'Cancelled: '.$data['reason'])]);
        $audit->log('payment_vouchers', 'cancelled', $voucher, $old, $voucher->fresh()->toArray());
        app(PayrollService::class)->voucherCancelled($voucher, $data['reason']);

        return back()->with('success', "Voucher {$voucher->voucher_number} cancelled.");
    }

    /** An order from a request that needs the Executive Director is only paid while that authorization stands. */
    private function notAuthorized(PaymentVoucher $voucher): ?string
    {
        return $voucher->purchaseOrder?->purchaseRequest?->commitmentRefusal($voucher->amount, $voucher->currency);
    }

    /** Printable voucher with signature blocks. */
    public function pdf(PaymentVoucher $voucher)
    {
        $voucher->load('budgetLine.activity', 'requisition.items', 'purchaseOrder', 'payrollRun', 'preparer', 'approver', 'payer', 'supplier');

        return Pdf::loadView('admin.finance.voucher-pdf', ['voucher' => $voucher])->setPaper('a4')
            ->download($voucher->voucher_number.'.pdf');
    }
}
