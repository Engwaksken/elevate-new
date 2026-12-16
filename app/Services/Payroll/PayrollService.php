<?php

namespace App\Services\Payroll;

use App\Models\BudgetLine;
use App\Models\Employee;
use App\Models\PaymentVoucher;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Finance\BudgetBalance;
use App\Services\Finance\FinanceNumbers;
use App\Services\NotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function __construct(
        private FinanceNumbers $numbers,
        private BudgetBalance $balance,
        private NotificationDispatcher $notifications,
        private AuditService $audit,
    ) {}

    public function create(User $by, string $period, string $currency, ?string $notes): PayrollRun
    {
        return DB::transaction(function () use ($by, $period, $currency, $notes) {
            $run = PayrollRun::create(['reference' => $this->numbers->payroll(), 'period' => $period, 'currency' => $currency, 'notes' => $notes, 'prepared_by' => $by->id]);
            $this->addFromContracts($run);
            $this->log($run, 'created');

            return $run;
        });
    }

    /** Adds everyone with an active contract covering the month who is not on the payroll yet. Returns how many. */
    public function addFromContracts(PayrollRun $run): int
    {
        $added = 0;
        $onPayroll = $run->items()->pluck('employee_id')->all();
        foreach ($this->staff($run)->whereNotIn('id', $onPayroll) as $employee) {
            if ($contract = $employee->contracts->first(fn ($c) => (float) $c->gross_salary > 0 && $c->currency === $run->currency)) {
                $this->addEmployee($run, $employee, $contract);
                $added++;
            }
        }

        return $added;
    }

    /** Active staff who are not on this payroll (e.g. no active contract with a salary in this currency). */
    public function missing(PayrollRun $run)
    {
        return $this->staff($run)->whereNotIn('id', $run->items->pluck('employee_id')->all())->values();
    }

    public function addEmployee(PayrollRun $run, Employee $employee, $contract = null, ?float $basic = null): PayrollItem
    {
        $start = $run->monthStart();
        $partMonth = $contract && ($contract->start_date->gt($start) || ($contract->end_date && $contract->end_date->lt($start->copy()->endOfMonth()->startOfDay())));
        // Consultants and agreements are not on PAYE/NSSF, and the rates are for UGX pay: HR enters any deductions.
        $auto = $run->currency === config('payroll.statutory_currency') && in_array($contract?->contract_type, [null, '', 'Employment'], true);

        return $run->items()->create([
            'employee_id' => $employee->id,
            'employee_name' => $employee->user?->name ?? 'Employee '.$employee->employee_number,
            'employee_number' => $employee->employee_number,
            'job_title' => $employee->position?->title,
            'basic_salary' => $basic ?? $contract?->gross_salary ?? 0,
            'statutory_auto' => $auto,
            'notes' => $partMonth ? 'Contract covers part of the month: adjust the basic pay.' : null,
        ]);
    }

    public function submit(PayrollRun $run, User $by): void
    {
        $this->require($run->isEditable(), 'Only a draft or returned payroll can be sent to finance.');
        $run->load('items');
        $this->require($run->items->isNotEmpty(), 'Add at least one employee before sending.');
        if ($bad = $run->items->first(fn ($i) => $i->gross() <= 0 || (float) $i->net_pay < 0)) {
            $this->require(false, "Check {$bad->employee_name}: pay must be above zero and deductions cannot exceed it.");
        }

        $run->update(['status' => 'submitted', 'submitted_at' => now(), 'prepared_by' => $by->id, 'reviewed_by' => null, 'reviewed_at' => null]);
        $this->log($run, 'submitted');

        $users = User::where('user_type', 'staff')->where('status', 'active')->whereKeyNot($by->id)->get()
            ->filter(fn (User $u) => $u->hasPermission('finance.manage'));
        $this->notifications->notifyMany($users, 'payroll', "Payroll for {$run->periodLabel()} is ready for finance",
            "{$run->reference}: {$run->items->count()} staff. Check it, choose the budget line and prepare the voucher.", route('admin.payroll.show', $run), ['payroll_run_id' => $run->id, 'for_role' => 'Finance']);
    }

    public function returnToHr(PayrollRun $run, User $by, string $reason): void
    {
        $this->require($run->status === 'submitted', 'Only a payroll waiting for finance can be returned.');
        $run->update(['status' => 'returned', 'finance_notes' => $reason, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
        $this->log($run, 'returned');
        $this->tellPreparer($run, "Payroll for {$run->periodLabel()} was returned", $reason);
    }

    /** Finance accepts: a draft voucher for the full cost is charged to the budget line and follows the normal voucher approval. */
    public function accept(PayrollRun $run, User $by, BudgetLine $line, string $method, ?string $notes): PaymentVoucher
    {
        $voucher = DB::transaction(function () use ($run, $by, $line, $method, $notes) {
            $run = PayrollRun::lockForUpdate()->with('items')->findOrFail($run->id);
            $this->require($run->status === 'submitted', 'This payroll is no longer waiting for finance.');
            $this->require((int) $run->prepared_by !== (int) $by->id || $by->isSuperAdmin(), 'The person who prepared a payroll cannot accept it for finance.');
            if ($line->currency !== $run->currency) {
                throw ValidationException::withMessages(['budget_line_id' => "This payroll is in {$run->currency}; choose a budget line in {$run->currency}."]);
            }
            $cost = $run->totals()['cost'];
            $available = $this->balance->line($line)['available'];
            if ($cost > $available + 0.001) {
                throw ValidationException::withMessages(['budget_line_id' => "The payroll costs {$run->currency} ".number_format($cost, 2).' but only '.number_format(max($available, 0), 2).' is left on this budget line.']);
            }

            $voucher = PaymentVoucher::create([
                'voucher_number' => $this->numbers->voucher(), 'payee_type' => 'staff', 'payee_name' => 'Staff payroll '.$run->periodLabel(),
                'payroll_run_id' => $run->id, 'activity_id' => $line->activity_id, 'budget_line_id' => $line->id, 'gl_code' => $line->gl_code ?: $line->code,
                'description' => "{$run->reference}: net pay, PAYE and NSSF for {$run->items->count()} staff, {$run->periodLabel()}",
                'amount' => $cost, 'currency' => $run->currency, 'payment_method' => $method, 'voucher_date' => today(), 'prepared_by' => $by->id, 'notes' => $notes,
            ]);
            $run->update(['status' => 'accepted', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'finance_notes' => $notes]);

            return $voucher;
        });

        $this->audit->log('payment_vouchers', 'created', $voucher, [], $voucher->toArray());
        $this->log($run->refresh(), 'accepted');
        $this->tellPreparer($run, "Payroll for {$run->periodLabel()} was accepted by finance", "Voucher {$voucher->voucher_number} was prepared and is awaiting approval.");

        return $voucher;
    }

    /** Keeps the payroll in step with its voucher. */
    public function voucherPaid(PaymentVoucher $voucher): void
    {
        if ($run = PayrollRun::find($voucher->payroll_run_id)) {
            $run->update(['status' => 'paid']);
            $this->log($run, 'paid');
            $this->tellPreparer($run, "Payroll for {$run->periodLabel()} was paid", "Voucher {$voucher->voucher_number}, reference {$voucher->payment_reference}.");
        }
    }

    public function voucherCancelled(PaymentVoucher $voucher, string $reason): void
    {
        if ($run = PayrollRun::find($voucher->payroll_run_id)) {
            $run->update(['status' => 'submitted', 'finance_notes' => "Voucher {$voucher->voucher_number} cancelled: {$reason}"]);
            $this->log($run, 'voucher_cancelled');
        }
    }

    /** Totals only: individual salaries stay out of the audit trail. */
    public function log(PayrollRun $run, string $action): void
    {
        $totals = $run->load('items')->totals();
        $this->audit->log('payroll', $action, $run, [], $run->only(['reference', 'period', 'currency', 'status', 'finance_notes']) + ['staff' => $run->items->count(), 'amount' => $totals['cost']]);
    }

    private function tellPreparer(PayrollRun $run, string $title, string $message): void
    {
        if ($run->preparer) {
            $this->notifications->notify($run->preparer, 'payroll', $title, $message, route('admin.payroll.show', $run), ['payroll_run_id' => $run->id]);
        }
    }

    private function staff(PayrollRun $run)
    {
        $start = $run->monthStart();

        return Employee::with(['user', 'position', 'contracts' => fn ($q) => $q->where('status', 'active')
            ->whereDate('start_date', '<=', $start->copy()->endOfMonth())
            ->where(fn ($w) => $w->whereNull('end_date')->orWhereDate('end_date', '>=', $start))->latest('start_date')])
            ->where('status', '!=', 'exited')->get()->sortBy(fn ($e) => $e->user?->name);
    }

    private function require(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['payroll' => $message]);
        }
    }
}
