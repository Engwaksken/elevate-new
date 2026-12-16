<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Controller;
use App\Models\PaymentVoucher;
use App\Services\Procurement\SupplierPaymentService;
use App\Support\FinanceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Payments made to suppliers: procurement reads the proof of payment and follows up the receipt. */
class SupplierPaymentController extends Controller
{
    public function index(Request $request)
    {
        $receipt = (string) $request->query('receipt');
        $query = PaymentVoucher::toSuppliers()->where('status', 'paid')->with('supplier:id,name,email', 'purchaseOrder:id,po_number', 'receiptRecorder:id,name')->latest('paid_at')->latest('id');
        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($q) => $q->where('voucher_number', 'like', "%{$search}%")->orWhere('payee_name', 'like', "%{$search}%")
                ->orWhere('payment_reference', 'like', "%{$search}%")->orWhereHas('purchaseOrder', fn ($o) => $o->where('po_number', 'like', "%{$search}%")));
        }
        match ($receipt) {
            'received' => $query->whereNotNull('receipt_recorded_at'),
            'awaiting' => $query->whereNull('receipt_recorded_at'),
            default => null,
        };
        $paid = fn () => PaymentVoucher::toSuppliers()->where('status', 'paid');

        return view('admin.procurement.payments', [
            'payments' => $query->paginate(20)->withQueryString(),
            'receipt' => $receipt,
            'stats' => [
                'paid' => $paid()->count(),
                'awaiting' => $paid()->whereNull('receipt_recorded_at')->count(),
                'received' => $paid()->whereNotNull('receipt_recorded_at')->count(),
            ],
        ]);
    }

    /** A proof of payment or receipt file. Finance may open any; procurement only those of suppliers. */
    public function file(Request $request, PaymentVoucher $voucher, string $kind, int $file)
    {
        abort_unless($voucher->isSupplierPayment() || FinanceAccess::canView($request->user()), 403);
        $document = ($kind === 'proof' ? $voucher->proof_documents : $voucher->receipt_documents)[$file] ?? null;
        abort_unless($document && Storage::disk('local')->exists($document['path']), 404);

        return Storage::disk('local')->download($document['path'], $document['name']);
    }

    public function remind(Request $request, PaymentVoucher $voucher, SupplierPaymentService $payments)
    {
        $this->paidToSupplier($voucher);
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        if ($voucher->receipt_recorded_at) {
            return back()->with('error', 'The receipt for this payment is already recorded.');
        }
        if (! $voucher->proof_documents) {
            return back()->with('error', 'Finance has not attached the proof of payment yet.');
        }
        if ($voucher->receipt_reminded_at?->isToday()) {
            return back()->with('error', 'A reminder was already sent to this supplier today.');
        }

        return $payments->remind($voucher, $request->user(), $data['email'])
            ? back()->with('success', "Reminder sent to {$data['email']}.")
            : back()->with('error', 'The reminder was not sent. Check the mail settings and try again.');
    }

    public function receipt(Request $request, PaymentVoucher $voucher, SupplierPaymentService $payments)
    {
        $this->paidToSupplier($voucher);
        $data = $request->validate([
            'receipt_number' => ['nullable', 'string', 'max:100'],
            'receipt_date' => ['nullable', 'date', 'before_or_equal:today'],
            'receipt' => ['required', 'array', 'max:'.PaymentVoucher::MAX_FILES],
            'receipt.*' => PaymentVoucher::FILE_RULES,
        ], PaymentVoucher::fileMessages('receipt'));

        $old = array_column($voucher->receipt_documents ?? [], 'path');
        $voucher->update([
            'receipt_documents' => PaymentVoucher::storeFiles($request->file('receipt'), 'finance/receipts'),
            'receipt_number' => $data['receipt_number'] ?? null, 'receipt_date' => $data['receipt_date'] ?? null,
            'receipt_recorded_at' => now(), 'receipt_recorded_by' => $request->user()->id,
        ]);
        Storage::disk('local')->delete($old);
        $payments->receiptRecorded($voucher);

        return back()->with('success', 'Receipt saved.');
    }

    private function paidToSupplier(PaymentVoucher $voucher): void
    {
        abort_unless($voucher->isSupplierPayment() && $voucher->status === 'paid', 404);
    }
}
