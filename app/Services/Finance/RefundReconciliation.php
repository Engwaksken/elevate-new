<?php

namespace App\Services\Finance;

use App\Models\StaffRefund;
use App\Models\StaffRefundReceipt;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Compares receipts with expense lines and with the amount claimed. Works the same with or without AI. */
class RefundReconciliation
{
    /** Finance must check these by hand before the claim can move on. */
    private const UNRESOLVED = ['pending', 'failed', 'unreadable', 'duplicate_suspected'];

    public function __construct(private AuthorizationPolicy $policy) {}

    /**
     * Amounts are in minor units. difference = verified receipts less the amount claimed.
     *
     * @return array{requested:int, lines:int, verified:int, difference:int, unresolved:Collection, needs_note:bool}
     */
    public function summary(StaffRefund $refund): array
    {
        $receipts = $refund->receipts()->get();
        // Each receipt counts once, however many expense lines it covers.
        $verified = $receipts->filter(fn ($r) => in_array($r->status, StaffRefundReceipt::VERIFIED, true) && $r->currency === $refund->currency)
            ->sum(fn ($r) => Money::minor($r->total));
        $requested = Money::minor($refund->amount_requested);
        $difference = $verified - $requested;

        return [
            'requested' => $requested,
            'lines' => $refund->items()->get()->sum(fn ($i) => Money::minor($i->amount)),
            'verified' => $verified,
            'difference' => $difference,
            'unresolved' => $receipts->whereIn('status', self::UNRESOLVED)->values(),
            'needs_note' => $difference < -$this->policy->toleranceMinor() || $receipts->contains('status', 'discrepancy'),
        ];
    }

    /** The Accountant can recommend the claim only when every receipt is checked and any difference is explained. */
    public function ensureReady(StaffRefund $refund): void
    {
        $summary = $this->summary($refund);
        if ($summary['unresolved']->isNotEmpty()) {
            throw ValidationException::withMessages(['decision' => 'Check these receipts first: '.$summary['unresolved']->map(fn ($r) => $r->name.' ('.strtolower(StaffRefundReceipt::STATUS_LABELS[$r->status]).')')->implode(', ').'.']);
        }
        if ($summary['needs_note'] && blank($refund->discrepancy_note)) {
            throw ValidationException::withMessages(['decision' => 'The receipts and the claim do not agree. Correct the receipt, return the claim, or explain the difference.']);
        }
    }

    /** Matched or discrepancy for every receipt that has been read, comparing receipts that share expense lines as one group. */
    public function judge(StaffRefund $refund): void
    {
        $receipts = $refund->receipts()->with('items')->get()->keyBy('id');
        foreach ($this->groups($receipts) as $group) {
            $lines = $group->flatMap->items->unique('id')->sum(fn ($i) => Money::minor($i->amount));
            $total = $group->sum(fn ($r) => Money::minor($r->total));
            $unread = $group->contains(fn ($r) => $r->total === null || in_array($r->status, ['failed', 'unreadable', 'duplicate_suspected'], true));
            $foreign = $group->contains(fn ($r) => $r->total !== null && $r->currency !== $refund->currency);

            foreach ($group as $receipt) {
                // Only what was read automatically: a person's decision is never overwritten.
                if (! $receipt->read_at || $receipt->total === null || ! in_array($receipt->status, ['pending', 'matched', 'discrepancy'], true)) {
                    continue;
                }
                [$status, $note] = match (true) {
                    $foreign => ['discrepancy', "The receipt is not in {$refund->currency}."],
                    $unread => ['pending', 'Waiting for the other receipt for the same expense.'],
                    abs($total - $lines) <= $this->policy->toleranceMinor() => ['matched', null],
                    default => ['discrepancy', 'Receipts add up to '.Money::show(Money::decimal($total), $refund->currency).' but the expense lines to '.Money::show(Money::decimal($lines), $refund->currency).'.'],
                };
                $receipt->update(['status' => $status, 'note' => $note]);
            }
        }
    }

    /** An earlier receipt this one looks like, on any claim. It is a question for Finance, not an accusation. */
    public function duplicateOf(StaffRefundReceipt $receipt): ?StaffRefundReceipt
    {
        $others = fn () => StaffRefundReceipt::with('refund:id,reference')->whereKeyNot($receipt->id)->orderBy('id');
        if ($same = $others()->where('sha256', $receipt->sha256)->first()) {
            return $same;
        }
        if ($receipt->total === null || blank($receipt->merchant)) {
            return null;
        }
        $merchant = $this->normal($receipt->merchant);

        return $others()->where('total', $receipt->total)
            ->where(function ($q) use ($receipt) {
                $q->whereRaw('1 = 0');
                if (filled($receipt->receipt_number)) {
                    $q->orWhere('receipt_number', $receipt->receipt_number);
                }
                if ($receipt->receipt_date) {
                    $q->orWhereDate('receipt_date', $receipt->receipt_date->toDateString());
                }
            })->get()->first(function ($other) use ($receipt, $merchant) {
                // Two different receipt numbers from one shop on one day are two purchases.
                $different = filled($receipt->receipt_number) && filled($other->receipt_number) && $receipt->receipt_number !== $other->receipt_number;

                return ! $different && $this->normal((string) $other->merchant) === $merchant;
            });
    }

    private function normal(string $name): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($name));
    }

    /** @return array<int, Collection<int, StaffRefundReceipt>> receipts joined through shared expense lines */
    private function groups(Collection $receipts): array
    {
        $groups = [];
        $left = $receipts->all();
        while ($left) {
            $group = [array_shift($left)];
            $lines = $group[0]->items->modelKeys();
            do {
                $grew = false;
                foreach ($left as $key => $receipt) {
                    if (array_intersect($receipt->items->modelKeys(), $lines)) {
                        $group[] = $receipt;
                        $lines = array_merge($lines, $receipt->items->modelKeys());
                        unset($left[$key]);
                        $grew = true;
                    }
                }
            } while ($grew);
            $groups[] = collect($group);
        }

        return $groups;
    }
}
