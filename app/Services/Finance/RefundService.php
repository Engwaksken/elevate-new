<?php

namespace App\Services\Finance;

use App\Jobs\ReadRefundReceipt;
use App\Models\PaymentVoucher;
use App\Models\Project;
use App\Models\StaffRefund;
use App\Models\StaffRefundReceipt;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\FinanceRoles;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Writes, submits, checks and pays staff refund claims. */
class RefundService
{
    public const MAX_RECEIPTS = 30;

    public const RECEIPT_RULES = ['file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'];

    public function __construct(private FinanceNumbers $numbers, private AuthorizationService $authorization, private RefundReconciliation $reconciliation, private NotificationDispatcher $notifications) {}

    public static function rules(): array
    {
        $amount = ['regex:/^\d{1,12}(\.\d{1,2})?$/'];

        return [
            'purpose' => ['required', 'string', 'max:2000'],
            'activity_id' => ['nullable', 'exists:activities,id'],
            'programme_id' => ['nullable', 'exists:programmes,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'budget_line_id' => ['nullable', 'exists:budget_lines,id'],
            'cost_centre' => ['nullable', 'string', 'max:100'],
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'amount_requested' => ['nullable', ...$amount],
            'partial_reason' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['nullable', Rule::in(array_keys(PaymentVoucher::METHODS))],
            'payment_details' => ['nullable', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.category' => ['nullable', Rule::in(StaffRefund::CATEGORIES)],
            'items.*.supplier' => ['nullable', 'string', 'max:190'],
            'items.*.expense_date' => ['required', 'date', 'before_or_equal:today'],
            'items.*.amount' => ['required', ...$amount],
        ];
    }

    public static function messages(): array
    {
        return ['items.*.amount.regex' => 'Enter each amount as a number with at most two decimals.', 'amount_requested.regex' => 'Enter the amount as a number with at most two decimals.', 'items.required' => 'Add at least one expense.'];
    }

    /** Plain names for the fields, so a message never says "items.1.amount". */
    public static function attributes(): array
    {
        return ['items.*.description' => 'expense description', 'items.*.category' => 'expense category', 'items.*.supplier' => 'paid to', 'items.*.expense_date' => 'expense date', 'items.*.amount' => 'expense amount', 'programme_id' => 'programme', 'project_id' => 'project', 'activity_id' => 'activity', 'budget_line_id' => 'budget line', 'amount_requested' => 'amount to claim'];
    }

    /** Create or change a draft. Totals are worked out here, never taken from the form. */
    public function save(array $data, User $user, ?StaffRefund $refund = null): StaffRefund
    {
        $total = array_sum(array_map(fn ($i) => Money::minor($i['amount']), $data['items']));
        $requested = filled($data['amount_requested'] ?? null) ? Money::minor($data['amount_requested']) : $total;
        if ($total <= 0 || $requested <= 0) {
            throw ValidationException::withMessages(['amount_requested' => 'The claim must be more than zero.']);
        }
        if ($requested > $total) {
            throw ValidationException::withMessages(['amount_requested' => 'You cannot claim more than you spent ('.Money::show(Money::decimal($total), strtoupper($data['currency'])).').']);
        }
        if ($requested < $total && blank($data['partial_reason'] ?? null)) {
            throw ValidationException::withMessages(['partial_reason' => 'Say why you are claiming less than you spent.']);
        }

        return DB::transaction(function () use ($data, $user, $refund, $total, $requested) {
            $employee = $user->employee()->with('department:id,name')->first();
            $attributes = [
                'staff_number' => $employee?->employee_number, 'staff_name' => $user->name, 'department' => $employee?->department?->name,
                'purpose' => $data['purpose'], 'activity_id' => $data['activity_id'] ?? null, 'project_id' => $data['project_id'] ?? null,
                // A project that belongs to a programme decides the programme.
                'programme_id' => (filled($data['project_id'] ?? null) ? Project::whereKey($data['project_id'])->value('programme_id') : null) ?? $data['programme_id'] ?? null,
                'budget_line_id' => $data['budget_line_id'] ?? null, 'cost_centre' => $data['cost_centre'] ?? null, 'currency' => strtoupper($data['currency']),
                'total_spent' => Money::decimal($total), 'amount_requested' => Money::decimal($requested), 'partial_reason' => $requested < $total ? $data['partial_reason'] : null,
                'payment_method' => $data['payment_method'] ?? null, 'payment_details' => $data['payment_details'] ?? null,
            ];
            if ($refund) {
                $refund = StaffRefund::lockForUpdate()->findOrFail($refund->id);
                $this->ensureEditable($refund);
                $refund->update($attributes);
            } else {
                $refund = StaffRefund::create($attributes + ['reference' => $this->numbers->refund(), 'user_id' => $user->id]);
            }

            $kept = [];
            foreach (array_values($data['items']) as $position => $row) {
                $values = ['description' => $row['description'], 'category' => $row['category'] ?? null, 'supplier' => $row['supplier'] ?? null, 'expense_date' => $row['expense_date'], 'amount' => Money::decimal(Money::minor($row['amount'])), 'position' => $position];
                $item = filled($row['id'] ?? null) ? $refund->items()->find($row['id']) : null;
                $item ? $item->update($values) : $item = $refund->items()->create($values);
                $kept[] = $item->id;
            }
            $refund->items()->whereNotIn('id', $kept)->get()->each->delete();

            return $refund->fresh();
        });
    }

    /** @param  UploadedFile[]  $files */
    public function attach(StaffRefund $refund, array $files, array $itemIds): int
    {
        $itemIds = $refund->items()->whereIn('id', $itemIds)->pluck('id')->all();
        if ($itemIds === []) {
            throw ValidationException::withMessages(['items' => 'Tick the expense(s) this receipt is for.']);
        }
        $stored = [];
        try {
            return DB::transaction(function () use ($refund, $files, $itemIds, &$stored) {
                $refund = StaffRefund::lockForUpdate()->findOrFail($refund->id);
                $this->ensureEditable($refund);
                if ($refund->receipts()->count() + count($files) > self::MAX_RECEIPTS) {
                    throw ValidationException::withMessages(['receipts' => 'A claim can hold up to '.self::MAX_RECEIPTS.' receipts.']);
                }
                foreach ($files as $file) {
                    $hash = hash_file('sha256', $file->getRealPath());
                    if ($refund->receipts()->where('sha256', $hash)->exists()) {
                        throw ValidationException::withMessages(['receipts' => '"'.$file->getClientOriginalName().'" is already on this claim. Tick more than one expense if it covers several.']);
                    }
                    $stored[] = $path = $file->store('finance/refunds/'.$refund->id, 'local');
                    $receipt = $refund->receipts()->create([
                        'path' => $path, 'name' => mb_substr($file->getClientOriginalName(), -180), 'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'sha256' => $hash,
                    ]);
                    $receipt->items()->sync($itemIds);
                }

                return count($files);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);
            throw $e;
        }
    }

    public function removeReceipt(StaffRefundReceipt $receipt): void
    {
        $this->ensureEditable($receipt->refund);
        $receipt->delete();
        Storage::disk('local')->delete($receipt->path);
    }

    public function deleteDraft(StaffRefund $refund): void
    {
        if ($refund->status !== 'draft' || $refund->approvalActions()->exists()) {
            throw ValidationException::withMessages(['refund' => 'Only a draft that was never submitted can be deleted.']);
        }
        $refund->delete();
        Storage::disk('local')->deleteDirectory('finance/refunds/'.$refund->id);
    }

    public function submit(StaffRefund $refund, User $user): StaffRefund
    {
        $from = $refund->status;
        $refund = DB::transaction(function () use ($refund, $user, &$from) {
            $refund = StaffRefund::lockForUpdate()->findOrFail($refund->id);
            $this->ensureEditable($refund);
            $from = $refund->status;
            $refund->ensureSomeoneCanAuthorize();
            if (! $refund->budget_line_id && blank($refund->cost_centre)) {
                throw ValidationException::withMessages(['budget_line_id' => 'Choose a budget line or give a cost centre.']);
            }
            $missing = $refund->items()->whereDoesntHave('receipts')->pluck('description');
            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages(['receipts' => 'Attach a receipt for: '.$missing->implode(', ').'.']);
            }
            $refund->forceFill($this->authorization->restarted($refund) + [
                'status' => 'submitted', 'submitted_at' => now(), 'declared_at' => now(), 'discrepancy_note' => null, 'discrepancy_by' => null,
            ])->save();

            // Files checked in an earlier round are unchanged, so those checks still hold; judge() compares them with the new lines.
            foreach ($refund->receipts()->whereIn('status', ['pending', 'failed'])->whereNull('read_at')->get() as $receipt) {
                $twin = StaffRefundReceipt::with('refund:id,reference')->whereKeyNot($receipt->id)->where('sha256', $receipt->sha256)->first();
                $receipt->update(['attempts' => 0, 'claimed_at' => null] + ($twin
                    ? ['status' => 'duplicate_suspected', 'note' => "The same file is on {$twin->refund?->reference}."]
                    : ['status' => 'pending', 'note' => null]));
            }
            $this->reconciliation->judge($refund);

            return $refund;
        });
        $this->authorization->submitted($refund, $user, $from);
        foreach ($refund->receipts()->where('status', 'pending')->whereNull('read_at')->pluck('id') as $id) {
            // A failed reading is retried later; it never stops the claim.
            rescue(fn () => ReadRefundReceipt::dispatch($id));
        }

        return $refund;
    }

    /** The Accountant's own reading of a receipt, with the reason. */
    public function verifyReceipt(StaffRefundReceipt $receipt, User $user, array $values, string $reason): void
    {
        DB::transaction(function () use ($receipt, $user, $values, $reason) {
            $refund = StaffRefund::lockForUpdate()->findOrFail($receipt->staff_refund_id);
            $receipt = StaffRefundReceipt::lockForUpdate()->findOrFail($receipt->id);
            $this->ensureReviewing($refund, $user);
            $before = $receipt->values();
            $receipt->update(array_intersect_key($values, array_flip(StaffRefundReceipt::FIELDS)) + ['status' => 'manually_verified', 'note' => null, 'verified_by' => $user->id, 'verified_at' => now(), 'claimed_at' => null]);
            $receipt->checks()->create(['user_id' => $user->id, 'action' => 'verified_by_hand', 'reason' => $reason, 'old_values' => $before, 'new_values' => $receipt->fresh()->values()]);
            // The totals changed, so an earlier explanation may no longer fit.
            $refund->forceFill(['discrepancy_note' => null, 'discrepancy_by' => null])->save();
            $this->reconciliation->judge($refund);
        });
    }

    public function justify(StaffRefund $refund, User $user, string $note): void
    {
        DB::transaction(function () use ($refund, $user, $note) {
            $refund = StaffRefund::lockForUpdate()->findOrFail($refund->id);
            $this->ensureReviewing($refund, $user);
            $refund->forceFill(['discrepancy_note' => $note, 'discrepancy_by' => $user->id])->save();
            $this->authorization->record($refund, 'discrepancy_justified', $user, $refund->status, $note, 'review');
        });
    }

    /** Record a full or part payment through a paid voucher, so it reaches the cash book and budget reports. */
    public function pay(StaffRefund $refund, User $user, array $data, array $proof): PaymentVoucher
    {
        try {
            [$refund, $voucher] = DB::transaction(function () use ($refund, $user, $data, $proof) {
                $refund = StaffRefund::lockForUpdate()->findOrFail($refund->id);
                if (! FinanceRoles::pays($user) || (int) $refund->user_id === (int) $user->id) {
                    $this->fail('amount', 'Only a finance officer other than the claimant can record this payment.');
                }
                if ($refund->status !== 'authorized' || ! $refund->isAuthorized()) {
                    $this->fail('amount', 'This claim is not authorized by the Executive Director, or is already paid.');
                }
                $amount = Money::minor($data['amount']);
                if ($amount <= 0 || $amount > $refund->outstandingMinor()) {
                    $this->fail('amount', 'Pay between 0.01 and the balance of '.Money::show(Money::decimal($refund->outstandingMinor()), $refund->currency).'.');
                }
                $reference = trim($data['payment_reference']);
                if (PaymentVoucher::where('payment_method', $data['payment_method'])->where('payment_reference', $reference)->where('status', '!=', 'cancelled')->exists()) {
                    $this->fail('payment_reference', 'This payment reference is already on another voucher.');
                }
                $voucher = PaymentVoucher::create([
                    'voucher_number' => $this->numbers->voucher(), 'staff_refund_id' => $refund->id, 'payee_type' => 'staff', 'payee_name' => $refund->staff_name,
                    'activity_id' => $refund->budgetLine?->activity_id ?? $refund->activity_id, 'budget_line_id' => $refund->budget_line_id, 'gl_code' => $refund->budgetLine?->gl_code ?: $refund->budgetLine?->code,
                    'description' => "Refund {$refund->reference}: {$refund->purpose}", 'amount' => Money::decimal($amount), 'currency' => $refund->currency,
                    'payment_method' => $data['payment_method'], 'payment_reference' => $reference, 'refund_payment_key' => mb_strtolower($data['payment_method'].'|'.$reference),
                    'voucher_date' => $data['paid_on'], 'paid_from_account' => $data['paid_from_account'] ?? null, 'status' => 'paid',
                    // The Executive Director's authorization is the approval of this voucher.
                    'prepared_by' => $user->id, 'approved_by' => $refund->authorized_by, 'approved_at' => $refund->authorized_at, 'paid_by' => $user->id, 'paid_at' => $data['paid_on'], 'proof_documents' => $proof,
                ]);
                $from = $refund->status;
                $paid = Money::minor($refund->paid_amount) + $amount;
                $refund->forceFill(['paid_amount' => Money::decimal($paid)] + ($paid === Money::minor($refund->authorized_amount) ? ['status' => 'paid', 'paid_at' => now()] : []))->save();
                $this->authorization->record($refund, 'paid', $user, $from, "{$voucher->voucher_number} · ".(PaymentVoucher::METHODS[$voucher->payment_method] ?? '').' · '.$reference, 'pay', true, $voucher->amount);

                return [$refund, $voucher];
            });
        } catch (UniqueConstraintViolationException) {
            $this->fail('payment_reference', 'This payment was already recorded. Refresh the page.');
        }
        if ($refund->user) {
            $this->notifications->notify($refund->user, 'finance_authorization', "{$refund->reference}: payment recorded", 'Open it to see the amount and any balance.', $refund->requesterUrl());
        }

        return $voucher;
    }

    /** Undo a payment recorded by mistake or bounced. The voucher stays, cancelled, with the reason. */
    public function reverse(PaymentVoucher $voucher, User $user, string $reason): void
    {
        DB::transaction(function () use ($voucher, $user, $reason) {
            $refund = StaffRefund::lockForUpdate()->findOrFail($voucher->staff_refund_id);
            $voucher = PaymentVoucher::lockForUpdate()->findOrFail($voucher->id);
            if (! FinanceRoles::approves($user) || (int) $voucher->paid_by === (int) $user->id || (int) $refund->user_id === (int) $user->id) {
                $this->fail('reason', 'The Head of Finance reverses a payment, and not the person who recorded or received it.');
            }
            if ($voucher->status !== 'paid') {
                $this->fail('reason', 'This payment is already reversed.');
            }
            if ($voucher->bank_reconciliation_id) {
                $this->fail('reason', 'This payment is in a bank reconciliation. Take it out of the reconciliation first.');
            }
            $voucher->update(['status' => 'cancelled', 'refund_payment_key' => null, 'notes' => trim($voucher->notes."\nReversed: ".$reason)]);
            $from = $refund->status;
            $refund->forceFill(['paid_amount' => Money::decimal(Money::minor($refund->paid_amount) - Money::minor($voucher->amount)), 'status' => 'authorized', 'paid_at' => null])->save();
            $this->authorization->record($refund, 'payment_reversed', $user, $from, "{$voucher->voucher_number}: {$reason}", 'pay', true, $voucher->amount);
        });
    }

    private function ensureEditable(StaffRefund $refund): void
    {
        if (! $refund->isEditable()) {
            $this->fail('refund', 'A submitted claim cannot be changed unless Finance returns it.');
        }
    }

    private function ensureReviewing(StaffRefund $refund, User $user): void
    {
        if ($reason = $this->authorization->refusal($refund, $user)) {
            $this->fail('decision', $reason);
        }
        if ($refund->authorizationStage() !== 'review') {
            $this->fail('decision', 'Receipts are checked during the Accountant\'s review only.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
