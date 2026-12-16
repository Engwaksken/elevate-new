<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\BudgetLine;
use App\Models\Employee;
use App\Models\PaymentVoucher;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Services\Payroll\PayrollService;
use App\Support\FinanceAccess;
use App\Support\HrOptions;
use App\Support\PayrollAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Monthly payroll: HR prepares it and sends it to finance, who put it on a payment voucher. */
class PayrollController extends Controller
{
    use ExportsTables;

    public function index(Request $request)
    {
        $canPrepare = PayrollAccess::canPrepare($request->user());

        return view('admin.payroll.index', [
            // Finance sees a payroll once HR has sent it.
            'runs' => PayrollRun::with(['items', 'preparer:id,name'])
                ->when(! $canPrepare, fn ($q) => $q->whereIn('status', ['submitted', 'accepted', 'paid']))
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->orderByDesc('period')->orderBy('currency')->paginate(20)->withQueryString(),
            'canPrepare' => $canPrepare,
        ]);
    }

    public function store(Request $request, PayrollService $payroll)
    {
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m', Rule::unique('payroll_runs')->where('currency', $request->input('currency'))],
            'currency' => ['required', Rule::in(HrOptions::CURRENCIES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['period.unique' => 'There is already a payroll for this month and currency.']);
        $run = $payroll->create($request->user(), $data['period'], $data['currency'], $data['notes'] ?? null);

        return redirect()->route('admin.payroll.show', $run)
            ->with('success', "{$run->reference} created with {$run->items()->count()} staff from their active contracts. Check each line before sending it to finance.");
    }

    public function show(Request $request, PayrollRun $run, PayrollService $payroll)
    {
        $user = $request->user();
        abort_unless(PayrollAccess::canPrepare($user) || ! $run->isEditable(), 403, 'HR is still preparing this payroll.');
        $run->load('items', 'preparer:id,name', 'reviewer:id,name', 'vouchers');

        if ($format = $this->exportFormat($request)) {
            $money = fn (string $column) => fn ($i) => number_format((float) $i->{$column}, 2, '.', '');

            return $this->exportTable($format, "Payroll {$run->periodLabel()} {$run->currency}", $run->items, [
                'Staff No.' => 'employee_number', 'Name' => 'employee_name', 'Job title' => 'job_title', 'Basic' => $money('basic_salary'), 'Allowances' => $money('allowances'),
                'Gross' => fn ($i) => number_format($i->gross(), 2, '.', ''), 'PAYE' => $money('paye'), 'NSSF employee' => $money('nssf_employee'), 'Other deductions' => $money('other_deductions'),
                'Net pay' => $money('net_pay'), 'NSSF employer' => $money('nssf_employer'), 'Notes' => 'notes',
            ], ['Reference' => $run->reference, 'Status' => PayrollRun::STATUS_LABELS[$run->status]]);
        }

        $canEdit = $run->isEditable() && PayrollAccess::canPrepare($user);

        return view('admin.payroll.show', [
            'run' => $run, 'totals' => $run->totals(), 'canEdit' => $canEdit,
            'missing' => $canEdit ? $payroll->missing($run) : collect(),
            'canProcess' => $run->status === 'submitted' && FinanceAccess::canManage($user),
            'voucher' => $run->vouchers->where('status', '!=', 'cancelled')->last(),
        ]);
    }

    public function refresh(PayrollRun $run, PayrollService $payroll)
    {
        $this->ensureEditable($run);
        $added = $payroll->addFromContracts($run);
        $payroll->log($run, 'updated');

        return back()->with('success', $added
            ? "{$added} staff added from their contracts."
            : 'Everyone with a contract salary is already on this payroll. Lines already here were not changed.');
    }

    public function addItem(Request $request, PayrollRun $run, PayrollService $payroll)
    {
        $this->ensureEditable($run);
        $data = $request->validate([
            'employee_id' => ['required', 'exists:employees,id', Rule::unique('payroll_items')->where('payroll_run_id', $run->id)],
            'basic_salary' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
        ], ['employee_id.unique' => 'This employee is already on the payroll.']);
        $employee = Employee::with(['user', 'position', 'contracts' => fn ($q) => $q->where('status', 'active')->latest('start_date')])->findOrFail($data['employee_id']);
        $item = $payroll->addEmployee($run, $employee, $employee->contracts->first(), (float) $data['basic_salary']);
        $payroll->log($run, 'updated');

        return back()->with('success', "{$item->employee_name} added.");
    }

    public function updateItem(Request $request, PayrollRun $run, PayrollItem $item, PayrollService $payroll)
    {
        $this->ensureEditable($run);
        abort_unless((int) $item->payroll_run_id === (int) $run->id, 404);
        $optional = ['allowances', 'other_deductions', 'paye', 'nssf_employee', 'nssf_employer'];
        $data = $request->validate([
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'statutory_auto' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ] + array_fill_keys($optional, ['nullable', 'numeric', 'min:0', 'max:9999999999']));
        foreach ($optional as $key) {
            $data[$key] = $data[$key] ?? 0;
        }
        $item->update($data);
        $payroll->log($run, 'updated');

        return (float) $item->net_pay < 0
            ? back()->with('error', "{$item->employee_name}: deductions are more than the pay. Correct this before sending.")
            : back()->with('success', "{$item->employee_name} updated. Net pay {$run->currency} ".number_format((float) $item->net_pay, 2).'.');
    }

    public function destroyItem(PayrollRun $run, PayrollItem $item, PayrollService $payroll)
    {
        $this->ensureEditable($run);
        abort_unless((int) $item->payroll_run_id === (int) $run->id, 404);
        $item->delete();
        $payroll->log($run, 'updated');

        return back()->with('success', "{$item->employee_name} removed from this payroll.");
    }

    public function destroy(PayrollRun $run, PayrollService $payroll)
    {
        $this->ensureEditable($run);
        if ($run->vouchers()->exists()) {
            return back()->with('error', 'This payroll has been on a voucher, so it is kept for the records.');
        }
        $payroll->log($run, 'deleted');
        $run->delete();

        return redirect()->route('admin.payroll.index')->with('success', "{$run->reference} deleted.");
    }

    public function submit(Request $request, PayrollRun $run, PayrollService $payroll)
    {
        $payroll->submit($run, $request->user());

        return back()->with('success', "{$run->reference} sent to finance.");
    }

    public function returnToHr(Request $request, PayrollRun $run, PayrollService $payroll)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $payroll->returnToHr($run, $request->user(), $data['reason']);

        return redirect()->route('admin.payroll.index')->with('success', "{$run->reference} returned to HR.");
    }

    public function accept(Request $request, PayrollRun $run, PayrollService $payroll)
    {
        $data = $request->validate([
            'budget_line_id' => ['required', 'exists:budget_lines,id'],
            'payment_method' => ['required', Rule::in(array_keys(PaymentVoucher::METHODS))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $voucher = $payroll->accept($run, $request->user(), BudgetLine::findOrFail($data['budget_line_id']), $data['payment_method'], $data['notes'] ?? null);

        return back()->with('success', "Voucher {$voucher->voucher_number} prepared. Someone other than you must approve it.");
    }

    private function ensureEditable(PayrollRun $run): void
    {
        abort_unless($run->isEditable(), 422, 'This payroll is with finance and can no longer be changed.');
    }
}
