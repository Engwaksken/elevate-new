<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\FinanceRequisition;
use App\Models\PaymentVoucher;
use App\Models\Role;
use App\Models\User;
use App\Models\Workplan;
use App\Services\Finance\BudgetBalance;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Budget lines per activity, requisitions within budget, payment vouchers with maker-checker. */
class FinanceModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;
    private User $approver;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->finance = $this->staff('finance');
        $this->approver = $this->staff('executive-director');
        $workplan = Workplan::create(['title' => 'Annual plan 2027']);
        $this->activity = Activity::create(['workplan_id' => $workplan->id, 'title' => 'Mentorship bootcamp', 'activity_code' => 'A1']);
    }

    private function staff(?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function line(float $qty = 10, float $cost = 50000, float $freq = 2): BudgetLine
    {
        $this->actingAs($this->finance)->post(route('admin.finance.budget-lines.store'), [
            'activity_id' => $this->activity->id, 'code' => '1.1', 'description' => 'Participant transport', 'category' => 'Travel & transport',
            'quantity' => $qty, 'unit_cost' => $cost, 'frequency' => $freq, 'currency' => 'UGX',
        ])->assertSessionHasNoErrors();

        return BudgetLine::latest('id')->first();
    }

    private function requisition(User $by, BudgetLine $line, float $amount, bool $submit = true): FinanceRequisition
    {
        $this->actingAs($by)->post(route('staff.requisitions.store'), [
            'type' => 'cash_advance', 'budget_line_id' => $line->id, 'purpose' => 'Transport refunds',
            'items' => [['description' => 'Refunds', 'quantity' => 1, 'unit_cost' => $amount]], 'submit_now' => $submit ? 1 : 0,
        ]);

        return FinanceRequisition::latest('id')->first();
    }

    public function test_budget_lines_compute_amounts_and_roll_up_to_the_activity(): void
    {
        $line = $this->line();
        $this->assertEquals(1000000, $line->amount);
        $this->assertEquals(1000000, $this->activity->fresh()->budget);

        $this->actingAs($this->finance)->put(route('admin.finance.budget-lines.update', $line), [
            'description' => 'Participant transport', 'quantity' => 10, 'unit_cost' => 50000, 'frequency' => 3, 'currency' => 'UGX',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(1500000, $this->activity->fresh()->budget);

        $this->actingAs($this->finance)->get(route('admin.finance.budget-lines.index'))->assertOk()->assertSee('Mentorship bootcamp')->assertSee('Participant transport');
        $this->actingAs($this->staff())->get(route('admin.finance.budget-lines.index'))->assertForbidden();
        $this->actingAs($this->approver)->post(route('admin.finance.budget-lines.store'), ['activity_id' => $this->activity->id])->assertForbidden();
    }

    public function test_requisition_flow_with_budget_check_and_maker_checker(): void
    {
        $line = $this->line();
        $staff = $this->staff();

        $this->actingAs($staff)->get(route('staff.requisitions.index'))->assertOk()->assertSee('Participant transport');

        // Over budget: saved as a draft, not submitted.
        $tooBig = $this->requisition($staff, $line, 1200000);
        $this->assertSame('draft', $tooBig->status);

        $req = $this->requisition($staff, $line, 400000);
        $this->assertSame('submitted', $req->status);
        $this->assertStringStartsWith('REQ-', $req->requisition_number);
        // Finance is asked to review first; the approver is asked after the review.
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->finance->id]);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $this->approver->id]);

        // Nobody approves their own requisition; rejection needs a reason.
        $own = $this->requisition($this->approver, $line, 1000);
        $this->actingAs($this->approver)->post(route('admin.finance.requisitions.decide', $own), ['decision' => 'approved'])->assertSessionHasErrors();
        $this->actingAs($this->finance)->post(route('admin.finance.requisitions.decide', $req), ['decision' => 'rejected'])->assertSessionHasErrors('review_notes');

        // Prepared -> reviewed (finance) -> approved (an approver other than the reviewer).
        $this->actingAs($this->approver)->post(route('admin.finance.requisitions.decide', $req), ['decision' => 'approved'])->assertSessionHasErrors('decision');
        $this->actingAs($this->finance)->post(route('admin.finance.requisitions.decide', $req), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('reviewed', $req->fresh()->status);
        $this->assertSame($this->finance->id, $req->fresh()->reviewed_by);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->approver->id]);
        $this->actingAs($this->finance)->post(route('admin.finance.requisitions.decide', $req), ['decision' => 'approved'])->assertSessionHasErrors('decision');
        $this->actingAs($this->approver)->post(route('admin.finance.requisitions.decide', $req), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $req->fresh()->status);
        $this->assertSame($this->approver->id, $req->fresh()->approved_by);

        $balance = app(BudgetBalance::class)->line($line);
        $this->assertEquals(400000, $balance['committed']);
        $this->assertEquals(0, $balance['spent']);

        // Voucher: prepared by finance, approved by someone else, then paid.
        $this->actingAs($this->finance)->post(route('admin.finance.vouchers.store'), [
            'source' => 'requisition', 'finance_requisition_id' => $req->id, 'payment_method' => 'mobile_money', 'voucher_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $voucher = PaymentVoucher::sole();
        $this->assertEquals(400000, $voucher->amount);
        $this->assertSame($line->id, $voucher->budget_line_id);
        $this->assertSame($req->fresh()->gl_code, $voucher->gl_code, 'a requisition voucher takes the requisition GL code');

        $this->actingAs($this->finance)->post(route('admin.finance.vouchers.approve', $voucher))->assertSessionHas('error');
        $this->assertSame('draft', $voucher->fresh()->status);
        $this->actingAs($this->approver)->post(route('admin.finance.vouchers.approve', $voucher))->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post(route('admin.finance.vouchers.pay', $voucher), ['payment_reference' => 'MM-123'])->assertSessionHasNoErrors();

        $this->assertSame('paid', $voucher->fresh()->status);
        $this->assertSame('paid', $req->fresh()->status);
        $balance = app(BudgetBalance::class)->line($line);
        $this->assertEquals(0, $balance['committed']);
        $this->assertEquals(400000, $balance['spent']);
        $this->assertEquals(600000, $balance['available']);

        $this->actingAs($this->finance)->get(route('admin.finance.vouchers.index'))->assertOk()->assertSee($voucher->voucher_number);
        $this->actingAs($this->finance)->get(route('admin.finance.requisitions.index'))->assertOk()->assertSee($req->requisition_number);
        $pdf = $this->actingAs($this->finance)->get(route('admin.finance.vouchers.pdf', $voucher));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_staff_only_manage_their_own_draft_requisitions(): void
    {
        $line = $this->line();
        $owner = $this->staff();
        $draft = $this->requisition($owner, $line, 1000, false);

        $this->actingAs($this->staff())->delete(route('staff.requisitions.destroy', $draft))->assertForbidden();
        $this->actingAs($owner)->post(route('staff.requisitions.submit', $draft))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $draft->fresh()->status);
        $this->actingAs($owner)->delete(route('staff.requisitions.destroy', $draft))->assertStatus(422);
    }

    public function test_budget_line_with_spending_cannot_be_deleted(): void
    {
        $line = $this->line();
        $this->requisition($this->staff(), $line, 1000);

        $this->actingAs($this->finance)->delete(route('admin.finance.budget-lines.destroy', $line))->assertSessionHas('error');
        $this->assertNotNull($line->fresh());
    }
}
