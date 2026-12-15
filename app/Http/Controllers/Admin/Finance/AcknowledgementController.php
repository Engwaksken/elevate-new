<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\FinanceRequisition;
use App\Models\PaymentAcknowledgement;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Finance\FinanceNumbers;
use App\Support\FinanceAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Acknowledgement forms (WITU format): each payee signs for money received from an
 * advance or payment. Finance, or the staff member who received the advance, records
 * the forms and uploads the signed copies; finance then checks them, which accounts
 * for the advance.
 */
class AcknowledgementController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(FinanceAccess::canView($request->user()), 403);

        $query = PaymentAcknowledgement::with('requisition:id,requisition_number,amount,currency,requester_user_id', 'requisition.requester:id,name', 'creator:id,name', 'checker:id,name')->latest();
        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }
        if ($requisition = $request->integer('requisition')) {
            $query->where('finance_requisition_id', $requisition);
        }
        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('payee_name', 'like', "%{$search}%")->orWhere('event_name', 'like', "%{$search}%")->orWhere('reference_number', 'like', "%{$search}%"));
        }

        return view('admin.finance.acknowledgements', [
            'acknowledgements' => $query->paginate(25)->withQueryString(),
            'stats' => collect(PaymentAcknowledgement::STATUS_LABELS)->map(fn ($l, $s) => PaymentAcknowledgement::where('status', $s)->count()),
            'advances' => FinanceRequisition::with('requester:id,name', 'acknowledgements')->whereIn('status', ['approved', 'paid'])->latest()->limit(200)->get(),
            'filterRequisition' => $request->integer('requisition') ? FinanceRequisition::with('acknowledgements')->find($request->integer('requisition')) : null,
        ]);
    }

    /** One form per payee, sharing the event and payment description (e.g. a per diem list). */
    public function store(Request $request, FinanceNumbers $numbers, AuditService $audit)
    {
        $data = $request->validate([
            'finance_requisition_id' => ['required', 'exists:finance_requisitions,id'],
            'event_name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:190'],
            'event_date' => ['nullable', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'payer_name' => ['nullable', 'string', 'max:190'],
            'paid_on' => ['nullable', 'date'],
            'payees' => ['required', 'array', 'min:1', 'max:200'],
            'payees.*.name' => ['nullable', 'string', 'max:190'],
            'payees.*.address' => ['nullable', 'string', 'max:255'],
            'payees.*.phone' => ['nullable', 'string', 'max:50'],
            'payees.*.quantity' => ['nullable', 'numeric', 'min:0.01'],
            'payees.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $requisition = FinanceRequisition::findOrFail($data['finance_requisition_id']);
        $this->ensureCanRecord($request->user(), $requisition);
        if (! in_array($requisition->status, ['approved', 'paid'], true)) {
            throw ValidationException::withMessages(['finance_requisition_id' => 'Acknowledgements are recorded against approved or paid requisitions.']);
        }

        $payees = array_values(array_filter($data['payees'], fn ($p) => filled($p['name'] ?? null)));
        if ($payees === []) {
            throw ValidationException::withMessages(['payees' => 'Add at least one payee.']);
        }

        $created = DB::transaction(function () use ($payees, $data, $requisition, $numbers, $request) {
            return collect($payees)->map(function ($payee) use ($data, $requisition, $numbers, $request) {
                $qty = (float) ($payee['quantity'] ?? 1) ?: 1;
                $price = (float) ($payee['unit_price'] ?? 0);
                $total = round($qty * $price, 2);

                return PaymentAcknowledgement::create([
                    'reference_number' => $numbers->acknowledgement(),
                    'finance_requisition_id' => $requisition->id,
                    'payment_voucher_id' => $requisition->vouchers()->where('status', '!=', 'cancelled')->value('id'),
                    'activity_id' => $requisition->activity_id,
                    'event_name' => $data['event_name'], 'location' => $data['location'] ?? null, 'event_date' => $data['event_date'] ?? null,
                    'payee_name' => $payee['name'], 'payee_address' => $payee['address'] ?? null, 'payee_phone' => $payee['phone'] ?? null,
                    'items' => [['description' => $data['description'], 'quantity' => $qty, 'unit_price' => $price, 'total' => $total]],
                    'amount' => $total, 'currency' => $requisition->currency,
                    'payer_name' => ($data['payer_name'] ?? null) ?: $requisition->requester?->name,
                    'paid_on' => $data['paid_on'] ?? null, 'status' => 'pending', 'created_by' => $request->user()->id,
                ]);
            });
        });
        $audit->log('payment_acknowledgements', 'created', $created->first(), [], ['count' => $created->count(), 'requisition' => $requisition->requisition_number]);

        return back()->with('success', $created->count().' acknowledgement form(s) created. Print them for signing, then upload the signed copies.');
    }

    public function upload(Request $request, PaymentAcknowledgement $acknowledgement)
    {
        $this->ensureCanRecord($request->user(), $acknowledgement->requisition);
        if ($acknowledgement->status === 'verified') {
            return back()->with('error', 'This acknowledgement has already been checked.');
        }
        $request->validate(['signed_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']]);

        if ($acknowledgement->signed_document_path) {
            Storage::disk('local')->delete($acknowledgement->signed_document_path);
        }
        $acknowledgement->update([
            'signed_document_path' => $request->file('signed_document')->store('finance/acknowledgements', 'local'),
            'status' => 'received', 'check_notes' => $acknowledgement->status === 'queried' ? $acknowledgement->check_notes : null,
        ]);

        return back()->with('success', "Signed form for {$acknowledgement->payee_name} uploaded. Finance will check it.");
    }

    /** Finance checks the signed form against the amount: verified, or queried with a reason. */
    public function check(Request $request, PaymentAcknowledgement $acknowledgement, AuditService $audit)
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['finance.manage', 'finance.approve']), 403);
        $data = $request->validate(['outcome' => ['required', Rule::in(['verified', 'queried'])], 'check_notes' => ['nullable', 'string', 'max:2000']]);

        if (! $acknowledgement->signed_document_path) {
            return back()->with('error', 'Upload the signed form before checking it.');
        }
        if (! FinanceAccess::isIndependent($user, $acknowledgement->created_by) || ! FinanceAccess::isIndependent($user, $acknowledgement->requisition?->requester_user_id)) {
            return back()->with('error', 'Someone other than the person who recorded the form or received the advance must check it.');
        }
        if ($data['outcome'] === 'queried' && blank($data['check_notes'] ?? null)) {
            return back()->with('error', 'Say what is wrong when querying a form.');
        }

        $old = $acknowledgement->toArray();
        $acknowledgement->update(['status' => $data['outcome'], 'checked_by' => $user->id, 'checked_at' => now(), 'check_notes' => $data['check_notes'] ?? null]);
        $audit->log('payment_acknowledgements', $data['outcome'], $acknowledgement, $old, $acknowledgement->fresh()->toArray());

        return back()->with('success', "Acknowledgement {$acknowledgement->reference_number} ".($data['outcome'] === 'verified' ? 'checked.' : 'queried.'));
    }

    public function destroy(Request $request, PaymentAcknowledgement $acknowledgement)
    {
        $this->ensureCanRecord($request->user(), $acknowledgement->requisition);
        if ($acknowledgement->status === 'verified') {
            return back()->with('error', 'Checked acknowledgements cannot be deleted.');
        }
        if ($acknowledgement->signed_document_path) {
            Storage::disk('local')->delete($acknowledgement->signed_document_path);
        }
        $acknowledgement->delete();

        return back()->with('success', 'Acknowledgement deleted.');
    }

    public function pdf(Request $request, PaymentAcknowledgement $acknowledgement)
    {
        $this->ensureCanSee($request->user(), $acknowledgement);

        return Pdf::loadView('finance.documents.acknowledgement', ['ack' => $acknowledgement->load('requisition')])->setPaper('a4')
            ->download($acknowledgement->reference_number.'.pdf');
    }

    /** Blank form for manual use. */
    public function blank()
    {
        return Pdf::loadView('finance.documents.acknowledgement', ['ack' => null])->setPaper('a4')->download('acknowledgement-form.pdf');
    }

    /** All forms of one requisition in a single PDF, one per page. */
    public function batch(Request $request, FinanceRequisition $requisition)
    {
        $this->ensureCanRecord($request->user(), $requisition, true);
        $forms = $requisition->acknowledgements()->with('requisition')->orderBy('id')->get();
        abort_if($forms->isEmpty(), 404);

        return Pdf::loadView('finance.documents.acknowledgement-batch', ['forms' => $forms])->setPaper('a4')
            ->download($requisition->requisition_number.'-acknowledgements.pdf');
    }

    public function document(Request $request, PaymentAcknowledgement $acknowledgement)
    {
        $this->ensureCanSee($request->user(), $acknowledgement);
        abort_unless($acknowledgement->signed_document_path && Storage::disk('local')->exists($acknowledgement->signed_document_path), 404);

        return Storage::disk('local')->download($acknowledgement->signed_document_path, $acknowledgement->reference_number.'-signed.'.pathinfo($acknowledgement->signed_document_path, PATHINFO_EXTENSION));
    }

    private function ensureCanRecord(User $user, ?FinanceRequisition $requisition, bool $viewOnly = false): void
    {
        $owner = $requisition && (int) $requisition->requester_user_id === (int) $user->id;
        abort_unless($owner || FinanceAccess::canManage($user) || ($viewOnly && FinanceAccess::canView($user)), 403);
    }

    private function ensureCanSee(User $user, PaymentAcknowledgement $acknowledgement): void
    {
        $owner = (int) $acknowledgement->created_by === (int) $user->id || (int) $acknowledgement->requisition?->requester_user_id === (int) $user->id;
        abort_unless($owner || FinanceAccess::canView($user), 403);
    }
}
