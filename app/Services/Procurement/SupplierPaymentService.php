<?php

namespace App\Services\Procurement;

use App\Mail\SystemMail;
use App\Models\PaymentVoucher;
use App\Models\User;
use App\Services\AuditService;
use App\Services\NotificationDispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * After a supplier is paid: the proof of payment goes to the supplier and to procurement,
 * who then follow up the supplier's receipt. Supplier replies go to the procurement officer.
 */
class SupplierPaymentService
{
    public function __construct(private SupplierMailer $mailer, private NotificationDispatcher $notifications, private AuditService $audit) {}

    /** Tell procurement and the supplier about the payment. Returns false when the supplier was not emailed. */
    public function sendProof(PaymentVoucher $voucher, User $by, ?string $email): bool
    {
        $voucher->loadMissing('supplier', 'purchaseOrder');
        $this->tellProcurement($voucher, $by);

        return filled($email) && $this->emailSupplier($voucher, $email, $this->contact($voucher, $by), 'Proof of payment '.$voucher->voucher_number, [
            config('organisation.name').' has paid you '.$this->amount($voucher).$this->forOrder($voucher).'. The proof of payment is attached.',
            $this->details($voucher),
            'Please reply to this email with your official receipt.',
        ]);
    }

    /** Ask the supplier for their receipt. Returns false when the email did not go out. */
    public function remind(PaymentVoucher $voucher, User $by, string $email): bool
    {
        $voucher->loadMissing('supplier', 'purchaseOrder');
        $sent = $this->emailSupplier($voucher, $email, $by, 'Reminder: receipt for payment '.$voucher->voucher_number, [
            'We have not yet received your official receipt for '.$this->amount($voucher).$this->forOrder($voucher).'. The proof of payment is attached again.',
            $this->details($voucher),
            'Please reply to this email with the receipt. If you have already sent it, please send it again.',
        ]);
        if ($sent) {
            $voucher->update(['receipt_reminded_at' => now(), 'receipt_reminders' => $voucher->receipt_reminders + 1]);
            $this->audit->log('payment_vouchers', 'receipt_reminder_sent', $voucher, [], ['sent_to' => $email]);
        }

        return $sent;
    }

    public function receiptRecorded(PaymentVoucher $voucher): void
    {
        $this->audit->log('payment_vouchers', 'receipt_recorded', $voucher, [], $voucher->only(['receipt_number', 'receipt_date', 'receipt_documents']));
        if ($voucher->payer && $voucher->paid_by !== $voucher->receipt_recorded_by) {
            $this->notifications->notify($voucher->payer, 'payment_receipt', "Receipt received for {$voucher->voucher_number}",
                "{$voucher->payee_name} sent a receipt for {$this->amount($voucher)}.",
                route('admin.finance.vouchers.index', ['search' => $voucher->voucher_number]), ['payment_voucher_id' => $voucher->id], false);
        }
    }

    /** Procurement officers, plus whoever raised the order if they still work in procurement. */
    private function officers(PaymentVoucher $voucher): Collection
    {
        $creator = $voucher->purchaseOrder?->creator;
        $officers = User::where('user_type', 'staff')->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('slug', 'procurement-officer'))->orderBy('id')->get();

        return collect($creator?->hasPermission('procurement.create') ? [$creator] : [])->concat($officers)->unique('id')->values();
    }

    private function contact(PaymentVoucher $voucher, User $fallback): User
    {
        return $this->officers($voucher)->first() ?? $fallback;
    }

    private function tellProcurement(PaymentVoucher $voucher, User $by): void
    {
        $url = route('admin.procurement.payments.index', ['search' => $voucher->voucher_number]);
        $title = "{$voucher->payee_name} has been paid";
        $message = "{$this->amount($voucher)}{$this->forOrder($voucher)}, reference {$voucher->payment_reference}. Follow up the supplier's receipt.";
        foreach ($this->officers($voucher)->where('id', '!=', $by->id) as $officer) {
            // The email carries the file itself, so it is sent here and not by the dispatcher.
            $this->notifications->notify($officer, 'payment_proof', $title, $message, $url, ['payment_voucher_id' => $voucher->id, 'for_role' => 'Procurement'], false);
            try {
                Mail::to($officer->email)->send(new SystemMail(subjectLine: $title, heading: $title, lines: [$message, 'The proof of payment is attached.'],
                    actionUrl: $url, actionLabel: 'Open supplier payments', greeting: 'Hello '.strtok((string) $officer->name, ' '), files: $this->files($voucher)));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function emailSupplier(PaymentVoucher $voucher, string $email, User $replyTo, string $heading, array $lines): bool
    {
        if (! $this->mailer->send($voucher->supplier, $email, $replyTo, $heading, $lines, files: $this->files($voucher))) {
            return false;
        }
        $voucher->update(['proof_sent_at' => now(), 'proof_sent_to' => $email]);
        $this->audit->log('payment_vouchers', 'proof_sent_to_supplier', $voucher, [], ['sent_to' => $email]);

        return true;
    }

    /** @return list<array{data:string,name:string,mime:string}> */
    private function files(PaymentVoucher $voucher): array
    {
        $disk = Storage::disk('local');

        return collect($voucher->proof_documents ?? [])->filter(fn ($f) => $disk->exists($f['path']))
            ->map(fn ($f) => ['data' => $disk->get($f['path']), 'name' => $f['name'], 'mime' => $disk->mimeType($f['path']) ?: 'application/octet-stream'])->values()->all();
    }

    private function amount(PaymentVoucher $voucher): string
    {
        return $voucher->currency.' '.number_format((float) $voucher->amount, 2);
    }

    private function forOrder(PaymentVoucher $voucher): string
    {
        return $voucher->purchaseOrder ? ' for purchase order '.$voucher->purchaseOrder->po_number : '';
    }

    private function details(PaymentVoucher $voucher): string
    {
        return 'Paid on '.$voucher->paid_at->format('d M Y').' by '.strtolower(PaymentVoucher::METHODS[$voucher->payment_method] ?? 'transfer').", reference {$voucher->payment_reference}.";
    }
}
