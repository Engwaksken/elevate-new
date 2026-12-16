<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Models\PaymentVoucher;
use App\Services\AuditService;
use App\Services\Finance\ReconciliationService;
use App\Support\FinanceAccess;
use App\Support\HrOptions;
use App\Support\ReportFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Monthly bank reconciliation: prepared by finance, signed off by someone else once it agrees. */
class ReconciliationController extends Controller
{
    public function index(ReconciliationService $service)
    {
        $items = BankReconciliation::with(['preparer:id,name', 'completer:id,name'])->orderByDesc('period')->orderBy('account_name')->paginate(20);
        $items->getCollection()->each(fn ($r) => $r->difference = $service->figures($r)['difference']);

        return view('admin.finance.reconciliations.index', [
            'reconciliations' => $items, 'accounts' => self::accounts(), 'currencies' => HrOptions::CURRENCIES, 'canManage' => FinanceAccess::canManage(auth()->user()),
        ]);
    }

    public function store(Request $request, AuditService $audit, ReconciliationService $service)
    {
        $request->merge(['account_name' => trim((string) $request->input('account_name'))]);
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m'),
                Rule::unique('bank_reconciliations')->where('account_name', $request->input('account_name'))->where('currency', $request->input('currency'))],
            'account_name' => ['required', 'string', 'max:120'],
            'currency' => ['required', Rule::in(HrOptions::CURRENCIES)],
        ], ['period.unique' => 'This account already has a reconciliation for that month.', 'period.before_or_equal' => 'Choose this month or an earlier one.']);

        // Carries forward the last signed-off closing balance.
        $previous = BankReconciliation::where('account_name', $data['account_name'])->where('currency', $data['currency'])
            ->where('status', 'completed')->where('period', '<', $data['period'])->orderByDesc('period')->first();
        $recon = BankReconciliation::create($data + ['opening_balance' => $previous ? $service->figures($previous)['book'] : 0, 'prepared_by' => $request->user()->id]);
        $audit->log('bank_reconciliations', 'created', $recon, [], $recon->toArray());

        return redirect()->route('admin.finance.reconciliations.show', $recon)
            ->with('success', 'Reconciliation started.'.($previous ? " Opening balance carried forward from {$previous->periodLabel()}." : ''));
    }

    public function show(Request $request, BankReconciliation $reconciliation, ReconciliationService $service)
    {
        $reconciliation->load('preparer:id,name', 'completer:id,name');
        $report = $service->report($reconciliation);

        if (in_array($request->query('format'), ['pdf', 'csv'], true)) {
            return ReportFile::download($request->query('format'), 'Monthly bank reconciliation', "{$reconciliation->account_name} · {$reconciliation->periodLabel()} · {$reconciliation->currency}", $report);
        }

        $user = $request->user();
        $draft = ! $reconciliation->isCompleted();

        return view('admin.finance.reconciliations.show', [
            'recon' => $reconciliation, 'report' => $report,
            'payments' => $draft ? $service->payments($reconciliation) : collect(),
            'canEdit' => $draft && FinanceAccess::canManage($user),
            'canComplete' => $draft && FinanceAccess::canApprove($user) && FinanceAccess::isIndependent($user, $reconciliation->prepared_by),
        ]);
    }

    public function update(Request $request, BankReconciliation $reconciliation, AuditService $audit, ReconciliationService $service)
    {
        $this->ensureDraft($reconciliation);
        $amount = ['required', 'numeric', 'min:0', 'max:999999999999'];
        $balance = ['required', 'numeric', 'min:-999999999999', 'max:999999999999']; // an account can be overdrawn
        $data = $request->validate([
            'opening_balance' => $balance, 'statement_balance' => $balance,
            'receipts' => $amount, 'bank_charges' => $amount, 'deposits_in_transit' => $amount,
            'notes' => ['nullable', 'string', 'max:2000'],
            'payments' => ['nullable', 'array'], 'payments.*' => ['nullable', Rule::in(['outstanding', 'cleared'])],
        ]);

        $old = $reconciliation->toArray();
        DB::transaction(function () use ($reconciliation, $data, $service, $request) {
            foreach ($service->payments($reconciliation)->where('bank_locked', false) as $voucher) {
                if (! array_key_exists($voucher->id, $data['payments'] ?? [])) {
                    continue;
                }
                $state = $data['payments'][$voucher->id];
                PaymentVoucher::whereKey($voucher->id)->update([
                    'paid_from_account' => $state ? $reconciliation->account_name : null,
                    'bank_reconciliation_id' => $state === 'cleared' ? $reconciliation->id : null,
                ]);
            }
            $reconciliation->update(collect($data)->except('payments')->all() + ['prepared_by' => $request->user()->id]);
        });
        $audit->log('bank_reconciliations', 'updated', $reconciliation, $old, $reconciliation->fresh()->toArray());
        $difference = $service->figures($reconciliation->fresh())['difference'];

        return back()->with('success', abs($difference) < 0.01
            ? 'Saved. The books and the bank agree, so it is ready to be signed off.'
            : "Saved. There is still a difference of {$reconciliation->currency} ".number_format($difference, 2).'.');
    }

    public function complete(Request $request, BankReconciliation $reconciliation, AuditService $audit, ReconciliationService $service)
    {
        $this->ensureDraft($reconciliation);
        if (! FinanceAccess::isIndependent($request->user(), $reconciliation->prepared_by)) {
            return back()->with('error', 'The person who prepared a reconciliation cannot sign it off.');
        }
        $figures = $service->figures($reconciliation);
        if (abs($figures['difference']) >= 0.01) {
            return back()->with('error', "There is still a difference of {$reconciliation->currency} ".number_format($figures['difference'], 2).'. It must be zero before signing off.');
        }
        $reconciliation->update(['status' => 'completed', 'snapshot' => $figures, 'completed_by' => $request->user()->id, 'completed_at' => now()]);
        $audit->log('bank_reconciliations', 'completed', $reconciliation, ['status' => 'draft'], $reconciliation->only(['account_name', 'period', 'status']));

        return back()->with('success', 'Reconciliation signed off.');
    }

    public function destroy(BankReconciliation $reconciliation, AuditService $audit)
    {
        $this->ensureDraft($reconciliation);
        DB::transaction(function () use ($reconciliation) {
            PaymentVoucher::where('bank_reconciliation_id', $reconciliation->id)->update(['bank_reconciliation_id' => null]);
            $reconciliation->delete();
        });
        $audit->log('bank_reconciliations', 'deleted', $reconciliation, $reconciliation->toArray());

        return redirect()->route('admin.finance.reconciliations.index')->with('success', 'Draft reconciliation deleted.');
    }

    /** Account names already used, offered as suggestions. */
    public static function accounts(): array
    {
        return BankReconciliation::distinct()->pluck('account_name')
            ->merge(PaymentVoucher::whereNotNull('paid_from_account')->distinct()->pluck('paid_from_account'))
            ->unique()->sort()->values()->all();
    }

    private function ensureDraft(BankReconciliation $reconciliation): void
    {
        abort_if($reconciliation->isCompleted(), 422, 'A signed-off reconciliation cannot be changed.');
    }
}
