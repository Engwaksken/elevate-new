<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\PaymentVoucher;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Paying a supplier sends the proof of payment to them and procurement, who follow up the receipt. */
class SupplierPaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->seed(RolePermissionSeeder::class);
        $this->officer = $this->staff('procurement-officer');
        $this->accountant = $this->staff('accountant');
    }

    private function staff(string ...$roles): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $user->roles()->attach(Role::whereIn('slug', $roles)->pluck('id'));

        return $user;
    }

    private function voucher(array $attributes = [], ?string $email = 'sales@supplier.test'): PaymentVoucher
    {
        static $n = 0;
        $n++;
        $supplier = Supplier::create(['name' => "Supplier {$n}", 'email' => $email, 'status' => 'approved']);
        $request = PurchaseRequest::create(['request_number' => "PR-{$n}", 'requester_user_id' => $this->accountant->id, 'status' => 'ordered', 'estimated_total' => 1000, 'currency' => 'UGX', 'justification' => 'x']);
        $order = PurchaseOrder::create(['po_number' => "PO-{$n}", 'purchase_request_id' => $request->id, 'supplier_id' => $supplier->id, 'order_date' => now(), 'subtotal' => 1000, 'total_amount' => 1000, 'currency' => 'UGX', 'status' => 'received', 'created_by' => $this->officer->id]);

        $voucher = PaymentVoucher::create($attributes + ['voucher_number' => "PV-{$n}", 'supplier_id' => $supplier->id, 'payee_name' => $supplier->name, 'purchase_order_id' => $order->id, 'amount' => 1000, 'description' => 'Laptops', 'voucher_date' => now(), 'status' => 'approved', 'prepared_by' => $this->accountant->id]);
        Mail::fake(); // forget the purchase request's own emails

        return $voucher;
    }

    private function pop(string $name = 'pop.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF");
    }

    private function pay(PaymentVoucher $voucher, array $data = [])
    {
        return $this->actingAs($this->accountant)->post(route('admin.finance.vouchers.pay', $voucher), $data + ['payment_reference' => 'TT-9', 'proof' => [$this->pop()], 'supplier_email' => 'sales@supplier.test']);
    }

    public function test_paying_a_supplier_sends_the_proof_to_the_supplier_and_procurement(): void
    {
        $voucher = $this->voucher();
        $this->actingAs($this->accountant)->get(route('admin.finance.vouchers.index'))->assertOk()->assertSee('name="proof[]"', false)->assertSee('sales@supplier.test');

        $this->pay($voucher, ['proof' => null])->assertSessionHasErrors('proof');
        $this->pay($voucher, ['proof' => [UploadedFile::fake()->create('pop.exe', 5)]])->assertSessionHasErrors('proof.0');
        $this->assertSame('approved', $voucher->fresh()->status);
        Mail::assertNothingSent();

        $this->pay($voucher)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $voucher->refresh();
        $this->assertSame(['paid', 'sales@supplier.test'], [$voucher->status, $voucher->proof_sent_to]);
        $this->assertNotNull($voucher->proof_sent_at);

        foreach (['sales@supplier.test', $this->officer->email] as $to) {
            Mail::assertSent(SystemMail::class, fn ($mail) => $mail->hasTo($to) && ($mail->files[0]['name'] ?? null) === 'pop.pdf');
        }
        // The supplier's reply, with the receipt, reaches the procurement officer.
        Mail::assertSent(SystemMail::class, fn ($mail) => $mail->hasTo('sales@supplier.test') && $mail->hasReplyTo($this->officer->email));
        $notice = UserNotification::where('type', 'payment_proof')->sole();
        $this->assertSame($this->officer->id, $notice->user_id);
        $this->actingAs($this->officer)->get($notice->action_url)->assertOk()->assertSee($voucher->voucher_number)->assertSee('pop.pdf')->assertSee('Awaited');
        $this->get(route('admin.procurement.payments.file', [$voucher, 'proof', 0]))->assertOk()->assertDownload('pop.pdf');
    }

    public function test_without_a_supplier_email_the_proof_can_be_sent_later(): void
    {
        $voucher = $this->voucher([], null);
        $this->pay($voucher, ['supplier_email' => ''])->assertSessionHasNoErrors()->assertSessionHas('error');
        $this->assertSame('paid', $voucher->fresh()->status);
        $this->assertNull($voucher->fresh()->proof_sent_at);
        $this->assertSame(1, UserNotification::where('type', 'payment_proof')->count());

        $this->post(route('admin.finance.vouchers.proof', $voucher), ['supplier_email' => 'new@supplier.test'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('new@supplier.test', $voucher->fresh()->proof_sent_to);
        $this->actingAs($this->officer)->post(route('admin.finance.vouchers.proof', $voucher), ['supplier_email' => 'x@y.test'])->assertForbidden();
    }

    public function test_the_officer_reminds_the_supplier_and_records_the_receipt(): void
    {
        $voucher = $this->voucher();
        $this->pay($voucher);
        $reminders = fn () => Mail::sent(SystemMail::class, fn ($m) => str_starts_with($m->subjectLine, 'Reminder:'));

        $this->actingAs($this->accountant)->post(route('admin.procurement.payments.remind', $voucher), ['email' => 'sales@supplier.test'])->assertForbidden();
        $this->actingAs($this->officer)->get(route('admin.dashboard'))->assertOk()->assertSeeInOrder(['Supplier receipts to follow up', '1']);
        $this->post(route('admin.procurement.payments.remind', $voucher), ['email' => 'sales@supplier.test'])->assertSessionHas('success');
        $this->assertCount(1, $reminders());
        $this->assertTrue($reminders()->first()->hasReplyTo($this->officer->email));
        $this->assertSame('pop.pdf', $reminders()->first()->files[0]['name']);
        $this->post(route('admin.procurement.payments.remind', $voucher), ['email' => 'sales@supplier.test'])->assertSessionHas('error');
        $this->assertCount(1, $reminders());

        $this->post(route('admin.procurement.payments.receipt', $voucher), ['receipt_number' => 'R-77'])->assertSessionHasErrors('receipt');
        $this->post(route('admin.procurement.payments.receipt', $voucher), ['receipt_number' => 'R-77', 'receipt' => [$this->pop('receipt.pdf')]])->assertSessionHas('success');
        $this->assertNotNull($voucher->fresh()->receipt_recorded_at);
        $this->assertSame($this->accountant->id, UserNotification::where('type', 'payment_receipt')->sole()->user_id);

        // Nothing left to chase.
        $this->travel(2)->days();
        $this->post(route('admin.procurement.payments.remind', $voucher), ['email' => 'sales@supplier.test'])->assertSessionHas('error');
        $this->get(route('admin.procurement.payments.index', ['receipt' => 'awaiting']))->assertOk()->assertDontSee($voucher->voucher_number);
        $this->get(route('admin.procurement.payments.index', ['receipt' => 'received']))->assertOk()->assertSee('R-77');
        $this->actingAs($this->accountant)->get(route('admin.finance.vouchers.index'))->assertOk()->assertSee('Supplier receipt: receipt.pdf');
    }

    public function test_staff_payments_need_no_proof_and_stay_private_to_finance(): void
    {
        $voucher = $this->voucher(['supplier_id' => null, 'purchase_order_id' => null, 'payee_type' => 'staff', 'payee_name' => 'Jane Staff']);
        $this->pay($voucher, ['proof' => null])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('paid', $voucher->fresh()->status);
        Mail::assertNothingSent();

        $other = $this->voucher(['supplier_id' => null, 'purchase_order_id' => null, 'payee_type' => 'staff', 'payee_name' => 'Jane Staff']);
        $this->pay($other)->assertSessionHasNoErrors();
        Mail::assertNothingSent();
        $this->get(route('admin.procurement.payments.file', [$other, 'proof', 0]))->assertOk();
        $this->actingAs($this->officer)->get(route('admin.procurement.payments.file', [$other, 'proof', 0]))->assertForbidden();
        $this->get(route('admin.procurement.payments.index'))->assertOk()->assertDontSee('Jane Staff');
        $this->post(route('admin.procurement.payments.receipt', $other), ['receipt' => [$this->pop()]])->assertNotFound();
        $this->actingAs($this->staff('hr'))->get(route('admin.procurement.payments.index'))->assertForbidden();
    }

    public function test_the_dashboard_has_tabs_for_the_persons_roles_only(): void
    {
        $routes = ['admin.operations.index', 'admin.administration.dashboard', 'admin.procurement.dashboard', 'admin.hr.dashboard', 'admin.projects.dashboard', 'admin.meal.dashboard', 'admin.learning.dashboard', 'admin.compliance.dashboard', 'admin.assets.dashboard', 'admin.executive-dashboard',
            // Made for one role; administrators open them too.
            'admin.communications.dashboard', 'admin.placement.dashboard', 'admin.safeguarding.dashboard', 'admin.office-care.index'];
        $tabs = fn (User $user) => array_slice(array_column(\App\Support\DashboardAreas::for($user), 'route'), 1);

        $this->assertSame(['admin.procurement.dashboard'], $tabs($this->officer));
        $this->assertSame(['admin.procurement.dashboard'], $tabs($this->accountant));
        Role::where('slug', 'hr')->sole()->permissions()->syncWithoutDetaching(\App\Models\Permission::whereIn('slug', ['hr.view', 'reports.view'])->pluck('id'));
        $this->assertSame(['admin.hr.dashboard'], $tabs($this->staff('hr')));
        $this->assertSame($routes, $tabs($this->staff('super-administrator')));
        $this->assertSame([], $tabs($this->staff()));

        // Every tab opens for the person who is offered it.
        foreach (['super-administrator', 'programs-lead', 'program-officer', 'meal-lead', 'operations-lead', 'finance', 'executive-director'] as $role) {
            $user = $this->staff($role);
            foreach (['admin.dashboard', ...$tabs($user)] as $route) {
                $this->actingAs($user)->get(route($route))->assertOk();
            }
        }
    }
}
