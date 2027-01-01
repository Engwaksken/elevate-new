<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\PaymentVoucher;
use App\Models\Project;
use App\Models\StaffRefund;
use App\Models\StaffRefundReceipt;
use App\Services\Files\FilePreviewService;
use App\Services\Finance\ReceiptReader;
use App\Services\Finance\RefundService;
use App\Support\FinanceRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Staff claim back money they spent on official work. Everyone sees only their own claims here. */
class StaffRefundController extends Controller
{
    use ExportsTables;

    public function __construct(private RefundService $refunds) {}

    public function index(Request $request)
    {
        $mine = fn () => StaffRefund::where('user_id', $request->user()->id);
        $query = $mine()->withCount('receipts')->latest('id');
        if (isset(StaffRefund::STATUS_LABELS[$request->query('status')])) {
            $query->where('status', $request->query('status'));
        }
        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($q) => $q->where('reference', 'like', "%{$search}%")->orWhere('purpose', 'like', "%{$search}%"));
        }
        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'My refund claims', $query, [
                'Reference' => 'reference', 'Purpose' => 'purpose', 'Currency' => 'currency', 'Spent' => 'total_spent', 'Claimed' => 'amount_requested', 'Paid' => 'paid_amount',
                'Status' => fn ($r) => $r->statusLabel(), 'Submitted' => fn ($r) => $r->submitted_at?->format('d M Y'),
            ]);
        }

        return view('staff.refunds.index', [
            'refunds' => $query->paginate(15)->withQueryString(),
            'stats' => [
                'Drafts and returned' => $mine()->whereIn('status', ['draft', 'returned'])->count(),
                'In progress' => $mine()->whereIn('status', ['submitted', 'finance_reviewed', 'finance_approved'])->count(),
                'Waiting for payment' => $mine()->where('status', 'authorized')->count(),
                'Paid' => $mine()->where('status', 'paid')->count(),
            ],
        ]);
    }

    public function create()
    {
        return $this->form(new StaffRefund);
    }

    public function store(Request $request)
    {
        $refund = $this->refunds->save($request->validate(RefundService::rules(), RefundService::messages()), $request->user());

        return redirect()->route('staff.refunds.show', $refund)->with('success', "{$refund->reference} saved. Now attach the receipts and submit it.");
    }

    public function edit(Request $request, StaffRefund $refund)
    {
        $this->own($request, $refund);
        if (! $refund->isEditable()) {
            return redirect()->route('staff.refunds.show', $refund)->with('error', 'A submitted claim cannot be changed unless Finance returns it.');
        }

        return $this->form($refund->load('items'));
    }

    public function update(Request $request, StaffRefund $refund)
    {
        $this->own($request, $refund);
        $this->refunds->save($request->validate(RefundService::rules(), RefundService::messages()), $request->user(), $refund);

        return redirect()->route('staff.refunds.show', $refund)->with('success', 'Claim saved.');
    }

    public function show(Request $request, StaffRefund $refund, ReceiptReader $reader)
    {
        $this->own($request, $refund);

        return view('staff.refunds.show', [
            'refund' => $refund->load('items.receipts', 'receipts.items', 'activity', 'project', 'budgetLine', 'approvalActions', 'vouchers'),
            'aiReads' => $reader->available(),
        ]);
    }

    public function destroy(Request $request, StaffRefund $refund)
    {
        $this->own($request, $refund);
        $this->refunds->deleteDraft($refund);

        return redirect()->route('staff.refunds.index')->with('success', 'Draft deleted.');
    }

    public function attach(Request $request, StaffRefund $refund)
    {
        $this->own($request, $refund);
        $data = $request->validate([
            'receipts' => ['required', 'array', 'min:1', 'max:10'], 'receipts.*' => RefundService::RECEIPT_RULES,
            'item_ids' => ['required', 'array', 'min:1'], 'item_ids.*' => ['integer'],
        ], ['item_ids.required' => 'Tick the expense(s) this receipt is for.', 'receipts.*.mimes' => 'Attach PDF, JPG or PNG files.', 'receipts.*.mimetypes' => 'Attach PDF, JPG or PNG files.', 'receipts.*.max' => 'Each file must be 10 MB or smaller.', 'receipts.*.uploaded' => 'A file failed to upload. It may be larger than the server allows.']);
        $count = $this->refunds->attach($refund, $request->file('receipts'), $data['item_ids']);

        return back()->with('success', $count === 1 ? 'Receipt attached.' : "{$count} receipts attached.");
    }

    public function detach(Request $request, StaffRefundReceipt $receipt)
    {
        $this->own($request, $receipt->refund);
        $this->refunds->removeReceipt($receipt);

        return back()->with('success', 'Receipt removed.');
    }

    public function submit(Request $request, StaffRefund $refund)
    {
        $this->own($request, $refund);
        $request->validate(['declaration' => ['accepted']], ['declaration.accepted' => 'Confirm the declaration before you submit.']);
        $this->refunds->submit($refund, $request->user());

        return redirect()->route('staff.refunds.show', $refund)->with('success', "{$refund->reference} submitted. The Accountant checks it next.");
    }

    /** A receipt: the claimant, Finance and the Executive Director only. */
    public function receipt(Request $request, StaffRefundReceipt $receipt, FilePreviewService $preview)
    {
        abort_unless((int) $receipt->refund->user_id === (int) $request->user()->id || FinanceRoles::isTeam($request->user()), 403);

        return $this->file($request, $preview, $receipt->path, $receipt->name);
    }

    /** Proof that a claim was paid. */
    public function proof(Request $request, PaymentVoucher $voucher, int $file, FilePreviewService $preview)
    {
        abort_unless($voucher->staff_refund_id, 404);
        abort_unless((int) $voucher->staffRefund?->user_id === (int) $request->user()->id || FinanceRoles::isTeam($request->user()), 403);
        $document = $voucher->proof_documents[$file] ?? abort(404);

        return $this->file($request, $preview, $document['path'], $document['name']);
    }

    private function file(Request $request, FilePreviewService $preview, string $path, string $name)
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return $preview->wantsPreview($request) ? $preview->respond($request, 'local', $path, $name) : Storage::disk('local')->download($path, str_replace(['/', '\\'], '-', $name));
    }

    private function form(StaffRefund $refund)
    {
        return view('staff.refunds.form', [
            'refund' => $refund,
            'activities' => Activity::orderBy('title')->get(['id', 'title', 'activity_code']),
            'projects' => Project::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    private function own(Request $request, StaffRefund $refund): void
    {
        abort_unless($refund->user_id !== null && (int) $refund->user_id === (int) $request->user()->id, 403);
    }
}
