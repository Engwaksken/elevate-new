<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\BankReconciliation;
use App\Models\BudgetLine;
use App\Models\Employee;
use App\Models\PaymentVoucher;
use App\Models\PayrollRun;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Workplan;
use App\Services\Finance\MonthlyReports;
use App\Services\Payroll\StatutoryDeductions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Payroll from HR to finance, monthly finance reports, reconciliation and LPOs emailed to suppliers. */
class PayrollAndMonthlyFinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;
    private User $accountant;
    private User $director;
    private int $vouchers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        $this->hr = $this->staff('hr');
        $this->accountant = $this->staff('accountant');
        $this->director = $this->staff('executive-director');
    }

    private function staff(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active'] + $attributes);
        $user->roles()->attach(Role::where('slug', $role)->firstOrFail());

        return $user;
    }

    private function employee(string $name, ?float $gross, array $contract = []): Employee
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active']);
        $employee = Employee::updateOrCreate(['user_id' => $user->id], ['employee_number' => 'E'.$user->id, 'status' => 'active']);
        if ($gross) {
            $employee->contracts()->create($contract + ['contract_type' => 'Employment', 'start_date' => '2026-01-01', 'gross_salary' => $gross, 'currency' => 'UGX', 'status' => 'active']);
        }

        return $employee;
    }

    private function line(float $amount = 12000000, array $activity = []): BudgetLine
    {
        $workplan = Workplan::create(['title' => 'Plan 2026']);
        $activity = Activity::create($activity + ['workplan_id' => $workplan->id, 'title' => 'Operations', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);

        return BudgetLine::create(['activity_id' => $activity->id, 'code' => 'S1', 'description' => 'Salaries', 'category' => 'Personnel', 'quantity' => 1, 'unit_cost' => $amount, 'frequency' => 1, 'currency' => 'UGX']);
    }

    private function voucher(array $attributes): PaymentVoucher
    {
        $n = ++$this->vouchers;

        return PaymentVoucher::create($attributes + [
            'voucher_number' => "PV-T-{$n}", 'payee_name' => "Payee {$n}", 'description' => 'Test', 'amount' => 100000, 'currency' => 'UGX', 'voucher_date' => '2026-12-01', 'status' => 'paid',
            'payment_reference' => "REF{$n}", 'prepared_by' => $this->accountant->id, 'approved_by' => $this->director->id, 'approved_at' => '2026-12-02', 'paid_at' => '2026-12-05',
        ]);
    }

    private function payroll(): PayrollRun
    {
        $this->actingAs($this->hr)->post(route('admin.payroll.store'), ['period' => '2026-12', 'currency' => 'UGX'])->assertSessionHasNoErrors();

        return PayrollRun::sole();
    }

    public function test_stat_cards_keep_the_zeros_of_small_amounts(): void
    {
        foreach ([[0, '0'], [500, '500'], [5000, '5,000'], [-1200, '-1,200'], [20000, '20K'], [1630000, '1.63M'], [84000000, '84M']] as [$amount, $shown]) {
            $this->assertSame($shown, \App\Support\FinanceAccess::compact($amount));
        }
    }

    public function test_uganda_paye_bands_and_nssf(): void
    {
        $calc = new StatutoryDeductions;
        foreach ([200000 => 0, 235000 => 0, 335000 => 10000, 410000 => 25000, 1000000 => 202000, 10000000 => 2902000, 12000000 => 3702000] as $gross => $paye) {
            $this->assertEquals($paye, $calc->for($gross)['paye'], "PAYE on {$gross}");
        }
        $this->assertEquals(['paye' => 202000, 'nssf_employee' => 50000, 'nssf_employer' => 100000], $calc->for(1000000));
    }

    public function test_payroll_goes_from_hr_to_finance_to_paid(): void
    {
        $this->employee('Amina Full', 1000000);
        $this->employee('Grace Consultant', 500000, ['contract_type' => 'Consultant']);
        $this->employee('Ended Person', 900000, ['end_date' => '2026-10-31']);
        $noContract = $this->employee('No Contract', null);
        $run = $this->payroll();

        $this->assertSame(['Amina Full', 'Grace Consultant'], $run->items->pluck('employee_name')->all());
        $this->assertEquals(748000, $run->items[0]->net_pay);
        $this->assertEquals(500000, $run->items[1]->net_pay, 'no PAYE or NSSF is assumed for consultants');
        $this->actingAs($this->hr)->get(route('admin.payroll.show', $run))->assertOk()->assertSee('No Contract')->assertSee('748,000.00');
        $this->actingAs($this->hr)->get(route('admin.payroll.index'))->assertOk()->assertSee('December 2026');
        $this->actingAs($this->hr)->post(route('admin.payroll.store'), ['period' => '2026-12', 'currency' => 'UGX'])->assertSessionHasErrors('period');

        // Adjust a line, add and remove staff.
        $this->actingAs($this->hr)->put(route('admin.payroll.items.update', [$run, $run->items[0]]), ['basic_salary' => 1000000, 'allowances' => 0, 'other_deductions' => 48000, 'statutory_auto' => 1])->assertSessionHas('success');
        $this->assertEquals(700000, $run->items[0]->fresh()->net_pay);
        $this->actingAs($this->hr)->post(route('admin.payroll.items.store', $run), ['employee_ids' => [$noContract->id], 'basic_salary' => [$noContract->id => 200000]])->assertSessionHas('success');
        $added = $run->items()->where('employee_id', $noContract->id)->sole();
        $this->actingAs($this->hr)->delete(route('admin.payroll.items.destroy', [$run, $added]))->assertSessionHas('success');

        // Finance cannot see it until it is sent.
        $this->actingAs($this->accountant)->get(route('admin.payroll.show', $run))->assertForbidden();
        $this->actingAs($this->accountant)->get(route('admin.payroll.index'))->assertOk()->assertDontSee($run->reference);
        $this->actingAs($this->hr)->post(route('admin.payroll.submit', $run))->assertSessionHas('success');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->accountant->id, 'type' => 'payroll']);
        $this->actingAs($this->hr)->delete(route('admin.payroll.destroy', $run))->assertStatus(422);

        // Returned with a reason, then sent again.
        $this->actingAs($this->accountant)->post(route('admin.payroll.return', $run), ['reason' => 'Check allowances'])->assertSessionHas('success');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->hr->id, 'type' => 'payroll', 'message' => 'Check allowances']);
        $this->actingAs($this->hr)->post(route('admin.payroll.submit', $run))->assertSessionHas('success');
        $this->actingAs($this->accountant)->get(route('admin.payroll.show', $run))->assertOk()->assertSee('Accept and prepare voucher');

        // Cost = 1,500,000 gross + 100,000 employer NSSF. It has to fit the budget line.
        $this->actingAs($this->accountant)->post(route('admin.payroll.accept', $run), ['budget_line_id' => $this->line(1000)->id, 'payment_method' => 'bank_transfer'])->assertSessionHasErrors('budget_line_id');
        $this->assertSame('submitted', $run->fresh()->status);
        $line = $this->line();
        $this->actingAs($this->accountant)->post(route('admin.payroll.accept', $run), ['budget_line_id' => $line->id, 'payment_method' => 'bank_transfer'])->assertSessionHasNoErrors();
        $voucher = PaymentVoucher::sole();
        $this->assertEquals(1600000, $voucher->amount);
        $this->assertSame('accepted', $run->fresh()->status);

        // Cancelling the voucher gives the payroll back to finance.
        $this->actingAs($this->accountant)->post(route('admin.finance.vouchers.cancel', $voucher), ['reason' => 'Wrong line'])->assertSessionHas('success');
        $this->assertSame('submitted', $run->fresh()->status);
        $this->actingAs($this->accountant)->post(route('admin.payroll.accept', $run), ['budget_line_id' => $line->id, 'payment_method' => 'bank_transfer'])->assertSessionHasNoErrors();
        $voucher = PaymentVoucher::latest('id')->first();

        $this->actingAs($this->director)->post(route('admin.finance.vouchers.approve', $voucher))->assertSessionHas('success');
        $this->actingAs($this->accountant)->get(route('admin.finance.vouchers.index'))->assertOk()->assertSee($run->reference);
        $this->actingAs($this->accountant)->post(route('admin.finance.vouchers.pay', $voucher), ['payment_reference' => 'EFT-1', 'paid_from_account' => 'Stanbic UGX'])->assertSessionHas('success');
        $this->assertSame('paid', $run->fresh()->status);
        $this->assertSame('Stanbic UGX', $voucher->fresh()->paid_from_account);

        $this->assertStringContainsString('Amina Full', $this->actingAs($this->hr)->get(route('admin.payroll.show', [$run, 'export' => 'csv']))->streamedContent());
        // Individual salaries are not copied into the audit trail.
        $this->assertStringNotContainsString('Amina Full', AuditLog::whereIn('module', ['payroll', 'payment_vouchers'])->get()->toJson());
    }

    public function test_several_staff_are_added_to_a_payroll_at_once(): void
    {
        $paid = $this->employee('Amina Full', 1000000);
        [$one, $two, $three] = [$this->employee('One', null), $this->employee('Two', null), $this->employee('Three', null)];
        $run = $this->payroll();
        $add = fn (array $ids, array $pay) => $this->actingAs($this->hr)->post(route('admin.payroll.items.store', $run), ['employee_ids' => $ids, 'basic_salary' => $pay]);

        $this->actingAs($this->hr)->get(route('admin.payroll.show', $run))->assertOk()->assertSee('name="employee_ids[]"', false);
        $add([], [])->assertSessionHasErrors('employee_ids');
        // One missing amount, or someone already on it, adds nobody.
        $add([$one->id, $two->id], [$one->id => 300000])->assertSessionHasErrors("basic_salary.{$two->id}");
        $add([$one->id, $paid->id], [$one->id => 300000, $paid->id => 5])->assertSessionHasErrors('employee_ids');
        $this->assertSame(1, $run->items()->count());

        // Pay typed for someone who is not ticked is ignored.
        $add([$one->id, $two->id], [$one->id => 300000, $two->id => 450000, $three->id => 1])->assertSessionHas('success', '2 staff added.');
        $this->assertEquals(['Amina Full' => 1000000, 'One' => 300000, 'Two' => 450000], $run->items()->pluck('basic_salary', 'employee_name')->map(fn ($v) => (float) $v)->all());
    }

    public function test_payroll_is_confidential(): void
    {
        $this->employee('Amina Full', 1000000);
        $run = $this->payroll();
        $this->actingAs($this->hr)->post(route('admin.payroll.submit', $run));

        foreach (['procurement-officer', 'operations-lead', 'viewer', 'instructor'] as $role) {
            $this->actingAs($this->staff($role))->get(route('admin.payroll.show', $run))->assertForbidden();
        }
        $this->actingAs($this->accountant)->post(route('admin.payroll.store'), ['period' => '2026-11', 'currency' => 'UGX'])->assertForbidden();
        $this->actingAs($this->hr)->post(route('admin.payroll.accept', $run), [])->assertForbidden();
    }

    public function test_someone_who_prepared_the_payroll_cannot_approve_its_voucher(): void
    {
        $this->employee('Amina Full', 1000000);
        $this->hr->roles()->attach(Role::where('slug', 'finance')->first());
        $this->hr = $this->hr->fresh();
        $run = $this->payroll();
        $this->actingAs($this->hr)->post(route('admin.payroll.submit', $run));
        $data = ['budget_line_id' => $this->line()->id, 'payment_method' => 'bank_transfer'];
        $this->actingAs($this->hr)->post(route('admin.payroll.accept', $run), $data)->assertSessionHasErrors('payroll');
        $this->actingAs($this->accountant)->post(route('admin.payroll.accept', $run), $data)->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('admin.finance.vouchers.approve', PaymentVoucher::sole()))->assertSessionHas('error');
        $this->assertSame('draft', PaymentVoucher::sole()->status);
    }

    private function report(string $key): array
    {
        $date = Carbon::createFromFormat('!Y-m', '2026-12');

        return app(MonthlyReports::class)->build($key, $date, $date, 'UGX');
    }

    public function test_monthly_finance_and_budget_figures(): void
    {
        $line = $this->line(12000000);
        $this->voucher(['budget_line_id' => $line->id, 'amount' => 1500000]);
        $this->voucher(['budget_line_id' => $line->id, 'amount' => 400000, 'paid_at' => '2026-11-30 23:00:00']);
        $this->voucher(['amount' => 50000]);
        $this->voucher(['amount' => 70000, 'status' => 'approved', 'paid_at' => null]);
        $this->voucher(['amount' => 999, 'currency' => 'USD']);

        $finance = $this->report('monthly-finance')['stats'];
        $this->assertEquals([1550000, 400000, 1150000, 0, 70000], array_values($finance));

        $budget = $this->report('monthly-budget');
        $this->assertEquals([1000000, 1550000, -500000, 50000], array_values($budget['stats']));
        $this->assertEquals([12000000, 1000000, 1500000, -500000, 12000000, 1900000], array_slice($budget['sections'][0]['rows'][0], 2));
    }

    public function test_budget_monitoring_flags_lines(): void
    {
        $over = $this->line(100000);
        $fast = $this->line(1000000, ['start_date' => '2026-12-01', 'end_date' => '2027-11-30']);
        $behind = $this->line(1000000);
        $this->line(1000000, ['start_date' => null, 'end_date' => null]);
        $this->line(1000000, ['start_date' => '2027-02-01', 'end_date' => '2027-03-31']);
        $this->voucher(['budget_line_id' => $over->id, 'amount' => 150000]);
        $this->voucher(['budget_line_id' => $fast->id, 'amount' => 600000]);
        $this->voucher(['budget_line_id' => $behind->id, 'amount' => 100000]);

        [$attention, $other] = $this->report('budget-monitoring')['sections'];
        $this->assertSame(['Overspent', 'Spending too fast', 'Behind plan'], array_column($attention['rows'], 0));
        $this->assertSame(['No dates', 'Not started'], array_column($other['rows'], 0));
    }

    public function test_audit_report_finds_control_problems(): void
    {
        $line = $this->line();
        $this->voucher(['budget_line_id' => $line->id, 'approved_by' => $this->accountant->id, 'payment_reference' => 'SAME']);
        $this->voucher(['budget_line_id' => $line->id, 'payment_reference' => 'SAME']);
        $this->voucher(['amount' => 5]);

        $found = collect($this->report('audit')['sections'][0]['rows'])->pluck(1, 0);
        $this->assertSame(1, $found['Prepared and approved by the same person']);
        $this->assertSame(2, $found['Payment reference used more than once']);
        $this->assertSame(1, $found['Paid without a budget line']);
        $this->assertSame(0, $found['Paid without a recorded approval']);
        $this->assertSame(1, $found['Month with payments but no signed-off reconciliation']);
    }

    public function test_only_finance_it_and_administrators_see_the_activity_log_in_the_audit_report(): void
    {
        $this->voucher(['budget_line_id' => $this->line()->id]);
        AuditLog::create(['user_id' => $this->accountant->id, 'module' => 'payment_vouchers', 'action' => 'approved', 'occurred_at' => now()]);
        $it = $this->staff('it-lead');
        $it->roles()->attach(Role::where('slug', 'viewer')->first());
        $url = route('admin.finance.reports.monthly', 'audit');

        foreach ([$this->staff('finance'), $this->accountant, $it, $this->staff('administrator')] as $user) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee('Activity log')->assertSee('Actions by person');
        }
        foreach ([$this->director, $this->staff('operations-lead'), $this->staff('viewer')] as $user) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee('Control checks')->assertDontSee('Activity log')->assertDontSee('Actions by person');
            $this->assertStringNotContainsStringIgnoringCase('activity log', $this->get($url.'?format=csv')->assertOk()->streamedContent());
        }
    }

    public function test_every_report_opens_and_downloads(): void
    {
        $this->voucher(['budget_line_id' => $this->line()->id, 'payee_name' => '=cmd()']);
        $this->actingAs($this->accountant);
        foreach (array_keys(MonthlyReports::REPORTS) as $key) {
            $this->get(route('admin.finance.reports.monthly', $key))->assertOk()->assertSee('December 2026');
            $this->assertStringStartsWith('%PDF', $this->get(route('admin.finance.reports.monthly', [$key, 'format' => 'pdf']))->assertOk()->getContent());
            $csv = $this->get(route('admin.finance.reports.monthly', [$key, 'format' => 'csv']))->assertOk()->streamedContent();
            $this->assertStringNotContainsString(',=cmd()', $csv);
        }
        $this->get(route('admin.finance.reports.budget-vs-actual'))->assertOk()->assertSee('Budget monitoring');
        $this->get('/admin/finance/reports/nope')->assertNotFound();
        $this->actingAs($this->hr)->get(route('admin.finance.reports.monthly', 'audit'))->assertForbidden();
    }

    public function test_monthly_reconciliation_must_agree_and_be_signed_off_by_someone_else(): void
    {
        $cleared = $this->voucher(['amount' => 300000]);
        $late = $this->voucher(['amount' => 200000]);
        $other = $this->voucher(['amount' => 70000]);
        $this->actingAs($this->accountant)->post(route('admin.finance.reconciliations.store'), ['period' => '2026-12', 'account_name' => 'Stanbic UGX', 'currency' => 'UGX'])->assertSessionHasNoErrors();
        $recon = BankReconciliation::sole();
        $this->actingAs($this->accountant)->get(route('admin.finance.reconciliations.show', $recon))->assertOk()->assertSee($late->voucher_number);

        // Books: 1,000,000 + 500,000 - 10,000 - 500,000 = 990,000. Bank: 1,190,000 - 200,000 outstanding.
        $form = ['opening_balance' => 1000000, 'receipts' => 500000, 'bank_charges' => 10000, 'deposits_in_transit' => 0, 'statement_balance' => 1180000,
            'payments' => [$cleared->id => 'cleared', $late->id => 'outstanding', $other->id => '']];
        $this->actingAs($this->accountant)->put(route('admin.finance.reconciliations.update', $recon), $form)->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post(route('admin.finance.reconciliations.complete', $recon))->assertSessionHas('error');
        $this->actingAs($this->accountant)->put(route('admin.finance.reconciliations.update', $recon), ['statement_balance' => 1190000] + $form)->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->paid_from_account);

        $this->actingAs($this->accountant)->post(route('admin.finance.reconciliations.complete', $recon))->assertForbidden();
        $this->actingAs($this->director)->post(route('admin.finance.reconciliations.complete', $recon))->assertSessionHas('success');
        $this->assertTrue($recon->fresh()->isCompleted());
        $this->actingAs($this->accountant)->put(route('admin.finance.reconciliations.update', $recon), $form)->assertStatus(422);
        $this->assertStringStartsWith('%PDF', $this->actingAs($this->director)->get(route('admin.finance.reconciliations.show', [$recon, 'format' => 'pdf']))->getContent());
        $this->actingAs($this->director)->get(route('admin.finance.reconciliations.index'))->assertOk()->assertSee('Signed off');

        // Next month carries the balance forward and still lists the outstanding payment.
        $this->travelTo('2027-01-31 10:00:00');
        $this->actingAs($this->accountant)->post(route('admin.finance.reconciliations.store'), ['period' => '2027-01', 'account_name' => 'Stanbic UGX', 'currency' => 'UGX'])->assertSessionHasNoErrors();
        $next = BankReconciliation::latest('id')->first();
        $this->assertEquals(990000, $next->opening_balance);
        $this->actingAs($this->accountant)->put(route('admin.finance.reconciliations.update', $next), ['opening_balance' => 990000, 'receipts' => 0, 'bank_charges' => 0, 'deposits_in_transit' => 0, 'statement_balance' => 990000, 'payments' => [$late->id => 'cleared']])
            ->assertSessionHas('success', 'Saved. The books and the bank agree, so it is ready to be signed off.');
        $this->assertSame($next->id, $late->fresh()->bank_reconciliation_id);
        $this->actingAs($this->accountant)->get(route('admin.finance.reconciliations.show', $recon))->assertOk()->assertSee('990,000');
    }

    private function orderFixture(?string $email = 'sales@supplier.test'): array
    {
        $officer = $this->staff('procurement-officer', ['email' => 'officer@witu.test']);
        $supplier = Supplier::create(['name' => 'Strong Ltd', 'status' => 'approved', 'prequalified_at' => now(), 'email' => $email]);
        $pr = PurchaseRequest::create(['request_number' => 'PR-1', 'requester_user_id' => $officer->id, 'status' => 'approved', 'estimated_total' => 1000, 'currency' => 'UGX', 'justification' => 'x']);
        $pr->items()->create(['item_name' => 'Laptop', 'quantity' => 2, 'unit' => 'pcs', 'estimated_unit_cost' => 500, 'estimated_total' => 1000]);

        return [$officer, ['purchase_request_id' => $pr->id, 'supplier_id' => $supplier->id, 'order_date' => '2026-12-16', 'currency' => 'UGX']];
    }

    public function test_the_lpo_is_emailed_to_the_supplier_when_the_order_is_raised(): void
    {
        Mail::fake();
        [$officer, $data] = $this->orderFixture();
        $this->actingAs($officer)->post(route('admin.procurement.purchase-orders.store'), $data + ['send_to_supplier' => 1])->assertSessionHas('success')->assertSessionMissing('error');

        $order = PurchaseOrder::sole();
        $this->assertSame('sales@supplier.test', $order->sent_to);
        $this->assertNotNull($order->sent_at);
        Mail::assertSent(SystemMail::class, fn ($mail) => $mail->hasTo('sales@supplier.test') && $mail->hasReplyTo('officer@witu.test')
            && str_starts_with($mail->files[0]['data'], '%PDF') && str_contains($mail->subjectLine, $order->po_number));

        $this->actingAs($officer)->post(route('admin.procurement.purchase-orders.send', $order), ['supplier_email' => 'new@supplier.test'])->assertSessionHas('success');
        $this->assertSame('new@supplier.test', $order->fresh()->sent_to);
        $this->actingAs($officer)->get(route('admin.procurement.purchase-orders.index'))->assertOk()->assertSee('LPO sent 16 Dec 2026');
        $this->assertStringStartsWith('%PDF', $this->actingAs($officer)->get(route('admin.procurement.purchase-orders.pdf', $order))->getContent());
        $this->actingAs($this->accountant)->post(route('admin.procurement.purchase-orders.send', $order), ['supplier_email' => 'x@y.test'])->assertForbidden();
    }

    public function test_the_lpo_email_really_carries_the_pdf(): void
    {
        [$officer, $data] = $this->orderFixture();
        $this->actingAs($officer)->post(route('admin.procurement.purchase-orders.store'), $data + ['send_to_supplier' => 1])->assertSessionMissing('error');
        $sent = collect(Mail::mailer('array')->getSymfonyTransport()->messages())
            ->first(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress() === 'sales@supplier.test');
        $this->assertNotNull($sent);
        $this->assertStringStartsWith('%PDF', $sent->getOriginalMessage()->getAttachments()[0]->getBody());
        $this->assertStringNotContainsString('do not reply', $sent->getOriginalMessage()->getHtmlBody());
    }

    public function test_a_failed_lpo_email_is_reported_and_the_order_is_kept(): void
    {
        config(['mail.default' => 'log']);
        [$officer, $data] = $this->orderFixture();
        $this->actingAs($officer)->post(route('admin.procurement.purchase-orders.store'), $data + ['send_to_supplier' => 1])->assertSessionHas('error');
        $this->assertNull(PurchaseOrder::sole()->sent_at);
    }

    public function test_an_order_without_a_supplier_email_asks_for_one(): void
    {
        Mail::fake();
        [$officer, $data] = $this->orderFixture(null);
        $this->actingAs($officer)->post(route('admin.procurement.purchase-orders.store'), $data + ['send_to_supplier' => 1])->assertSessionHas('error');
        $this->assertSame(1, PurchaseOrder::count());
        Mail::assertNotSent(SystemMail::class, fn ($mail) => str_contains($mail->subjectLine, 'Local purchase order'));
    }
}
