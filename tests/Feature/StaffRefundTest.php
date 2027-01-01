<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AiIntegration;
use App\Models\BudgetLine;
use App\Models\FinanceApprovalAction;
use App\Models\FinanceDiscussionComment;
use App\Models\PaymentVoucher;
use App\Models\Role;
use App\Models\StaffRefund;
use App\Models\StaffRefundReceipt;
use App\Models\User;
use App\Models\Workplan;
use App\Services\Finance\AuthorizationPolicy;
use App\Services\Finance\BudgetBalance;
use App\Services\Finance\ReceiptReader;
use App\Support\Money;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Refund claims from the first draft to the payment, and everything that must not be possible on the way. */
class StaffRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $accountant;
    private User $head;
    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);
        [$this->staff, $this->accountant, $this->head, $this->director] = [$this->person(), $this->person('accountant'), $this->person('finance'), $this->person('executive-director')];
    }

    private function person(?string $role = null, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function claimData(array $amounts = ['30000.50', '19999.50'], array $extra = []): array
    {
        return $extra + ['purpose' => 'Field visit to Gulu', 'currency' => 'UGX', 'cost_centre' => 'Programmes', 'payment_method' => 'mobile_money', 'payment_details' => '0700 123456',
            'items' => array_map(fn ($a, $i) => ['description' => 'Expense '.($i + 1), 'category' => 'Transport', 'supplier' => 'Shop', 'expense_date' => today()->subDays(3)->toDateString(), 'amount' => $a], $amounts, array_keys($amounts))];
    }

    private function draft(?User $by = null, array $amounts = ['30000.50', '19999.50'], array $extra = []): StaffRefund
    {
        $this->actingAs($by ?? $this->staff)->post(route('staff.refunds.store'), $this->claimData($amounts, $extra))->assertSessionHasNoErrors();

        return StaffRefund::latest('id')->first();
    }

    private function attach(StaffRefund $refund, ?array $items = null, string $content = '', string $name = 'receipt.png'): StaffRefundReceipt
    {
        $this->actingAs($refund->user)->post(route('staff.refunds.receipts.store', $refund), ['receipts' => [$this->png($name, $content ?: uniqid('', true))], 'item_ids' => $items ?? $refund->items->modelKeys()])->assertSessionHasNoErrors();

        return StaffRefundReceipt::latest('id')->first();
    }

    private function png(string $name, string $salt): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==').$salt);
    }

    private function submit(StaffRefund $refund): StaffRefund
    {
        $this->actingAs($refund->user)->post(route('staff.refunds.submit', $refund), ['declaration' => 1])->assertSessionHasNoErrors();

        return $refund->fresh();
    }

    private function submitted(?User $by = null, array $amounts = ['30000.50', '19999.50'], array $extra = []): StaffRefund
    {
        $refund = $this->draft($by, $amounts, $extra);
        $this->attach($refund);

        return $this->submit($refund);
    }

    private function verify(StaffRefundReceipt $receipt, string $total, array $extra = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->accountant)->post(route('admin.finance.refunds.receipts.verify', $receipt), $extra + ['merchant' => 'Shop', 'receipt_date' => today()->subDays(3)->toDateString(), 'currency' => 'UGX', 'total' => $total, 'reason' => 'Read the receipt']);
    }

    private function decide(StaffRefund $refund, User $by, string $decision = 'approve', ?string $comments = null, ?int $version = null)
    {
        return $this->actingAs($by)->post(route('admin.authorizations.decide', ['refund', $refund->id]), ['decision' => $decision, 'comments' => $comments, 'version' => $version ?? $refund->fresh()->terms_version]);
    }

    private function authorized(array $amounts = ['30000.50', '19999.50'], array $extra = []): StaffRefund
    {
        $refund = $this->submitted(null, $amounts, $extra);
        $this->verify($refund->receipts->first(), Money::decimal(array_sum(array_map(Money::minor(...), $amounts))))->assertSessionHasNoErrors();
        foreach ([$this->accountant, $this->head, $this->director] as $person) {
            $this->decide($refund, $person)->assertSessionHasNoErrors();
        }

        return $refund->fresh();
    }

    private function pay(StaffRefund $refund, string $amount, string $reference, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->accountant)->post(route('admin.finance.refunds.pay', $refund), ['amount' => $amount, 'payment_method' => 'mobile_money', 'payment_reference' => $reference, 'paid_on' => today()->toDateString()]);
    }

    public function test_a_claim_goes_from_draft_to_paid_in_order(): void
    {
        $refund = $this->authorized();
        $this->assertSame('authorized', $refund->status);
        $this->assertSame('50000.00', $refund->authorized_amount);
        $this->assertTrue($refund->isAuthorized());

        $this->pay($refund, '20000', 'MM-1')->assertSessionHasNoErrors();
        $this->assertSame(['authorized', '20000.00'], [$refund->fresh()->status, $refund->fresh()->paid_amount]);
        $this->pay($refund, '30000.01', 'MM-2')->assertSessionHasErrors('amount');
        $this->pay($refund, '30000', 'MM-2')->assertSessionHasNoErrors();
        $this->assertSame('paid', $refund->fresh()->status);
        $this->pay($refund, '1', 'MM-3')->assertSessionHasErrors('amount');

        $this->assertSame(['submitted', 'reviewed', 'approved', 'authorized', 'paid', 'paid'], FinanceApprovalAction::orderBy('id')->pluck('action')->all());
        $this->assertSame(2, PaymentVoucher::where('staff_refund_id', $refund->id)->where('status', 'paid')->count());
        foreach ([route('staff.refunds.show', $refund), route('staff.refunds.index')] as $url) {
            $this->actingAs($this->staff)->get($url)->assertOk()->assertSee($refund->reference);
        }
        foreach ([$this->accountant, $this->head, $this->director] as $person) {
            $this->actingAs($person)->get(route('admin.finance.refunds.show', $refund))->assertOk()->assertSee('0700 123456');
            $this->actingAs($person)->get(route('admin.authorizations.index', ['show' => 'authorized']))->assertOk()->assertSee($refund->reference);
        }
    }

    public function test_the_server_works_out_totals_and_ignores_the_ones_sent(): void
    {
        $refund = $this->draft(null, ['0.10', '0.20'], ['total_spent' => '999999', 'status' => 'authorized', 'user_id' => $this->head->id]);
        $this->assertSame(['0.30', '0.30', 'draft', $this->staff->id], [$refund->total_spent, $refund->amount_requested, $refund->status, $refund->user_id]);

        $post = fn (array $extra) => $this->actingAs($this->staff)->post(route('staff.refunds.store'), $this->claimData(['100'], $extra));
        $post(['amount_requested' => '100.01'])->assertSessionHasErrors('amount_requested');
        $post(['amount_requested' => '60'])->assertSessionHasErrors('partial_reason');
        $post(['amount_requested' => '60', 'partial_reason' => 'Paid part myself'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post(route('staff.refunds.store'), $this->claimData(['-5']))->assertSessionHasErrors('items.0.amount');
        $this->actingAs($this->staff)->post(route('staff.refunds.store'), $this->claimData(['1.005']))->assertSessionHasErrors('items.0.amount');
    }

    public function test_every_expense_needs_a_receipt_and_the_declaration(): void
    {
        $refund = $this->draft();
        $submit = fn (array $data = ['declaration' => 1]) => $this->actingAs($this->staff)->post(route('staff.refunds.submit', $refund), $data);
        $submit()->assertSessionHasErrors('receipts');
        $this->attach($refund, [$refund->items[0]->id]);
        $submit()->assertSessionHasErrors('receipts');
        $this->attach($refund, [$refund->items[1]->id]);
        $submit([])->assertSessionHasErrors('declaration');
        $submit()->assertSessionHasNoErrors();
        $submit()->assertSessionHasErrors('refund');
        $this->assertSame('submitted', $refund->fresh()->status);
    }

    public function test_only_real_receipts_can_be_attached(): void
    {
        $refund = $this->draft();
        file_put_contents($script = tempnam(sys_get_temp_dir(), 'rf'), '<?php echo 1;');
        foreach ([new UploadedFile($script, 'receipt.png', 'image/png', null, true), UploadedFile::fake()->create('receipt.svg', 5, 'image/svg+xml'), UploadedFile::fake()->create('receipt.pdf', 11000, 'application/pdf')] as $file) {
            $this->actingAs($this->staff)->post(route('staff.refunds.receipts.store', $refund), ['receipts' => [$file], 'item_ids' => $refund->items->modelKeys()])->assertSessionHasErrors('receipts.0');
        }
        $this->assertSame(0, StaffRefundReceipt::count());
        $this->attach($refund, null, 'same');
        $this->actingAs($this->staff)->post(route('staff.refunds.receipts.store', $refund), ['receipts' => [$this->png('again.png', 'same')], 'item_ids' => $refund->items->modelKeys()])->assertSessionHasErrors('receipts');
    }

    public function test_nobody_outside_finance_reads_another_persons_claim(): void
    {
        $refund = $this->submitted();
        $receipt = $refund->receipts->first();
        $other = $this->person();
        $hr = $this->person('hr');
        foreach ([$other, $hr] as $person) {
            $this->actingAs($person)->get(route('staff.refunds.show', $refund))->assertForbidden();
            $this->actingAs($person)->get(route('staff.refunds.receipts.file', $receipt))->assertForbidden();
            $this->actingAs($person)->get(route('admin.finance.refunds.show', $refund))->assertForbidden();
            $this->actingAs($person)->get(route('admin.finance.refunds.index'))->assertForbidden();
            $this->actingAs($person)->get(route('admin.authorizations.index'))->assertForbidden();
            $this->actingAs($person)->get(route('staff.refunds.index'))->assertOk()->assertDontSee($refund->reference);
            $this->actingAs($person)->post(route('staff.refunds.submit', $refund), ['declaration' => 1])->assertForbidden();
        }
        $csv = $this->actingAs($other)->get(route('staff.refunds.index', ['export' => 'csv']))->assertOk();
        $this->assertStringNotContainsString($refund->reference, $csv->streamedContent() ?: $csv->getContent());
        $this->actingAs($this->staff)->get(route('staff.refunds.receipts.file', $receipt))->assertOk();
        $this->actingAs($this->director)->get(route('staff.refunds.receipts.file', $receipt))->assertOk();
        auth()->logout();
        $this->get(route('staff.refunds.receipts.file', $receipt))->assertRedirect();
    }

    public function test_steps_cannot_be_skipped_or_taken_by_the_wrong_person(): void
    {
        $refund = $this->submitted();
        $admin = $this->person('super-administrator');
        foreach ([$this->staff, $this->director, $admin] as $person) {
            $this->decide($refund, $person)->assertSessionHasErrors('decision');
        }
        $this->decide($refund, $this->accountant)->assertSessionHasErrors('decision'); // receipt not checked
        $this->verify($refund->receipts->first(), '50000')->assertSessionHasNoErrors();
        $this->decide($refund, $this->accountant)->assertSessionHasNoErrors();
        $this->assertSame('finance_reviewed', $refund->fresh()->status);

        foreach ([$this->accountant, $this->director, $admin] as $person) {
            $this->decide($refund, $person)->assertSessionHasErrors('decision');
        }
        $this->pay($refund, '50000', 'X')->assertSessionHasErrors('amount');
        $this->decide($refund, $this->head)->assertSessionHasNoErrors();
        foreach ([$this->accountant, $this->head, $admin] as $person) {
            $this->decide($refund, $person)->assertSessionHasErrors('decision');
        }
        $this->pay($refund, '50000', 'X')->assertSessionHasErrors('amount');
        $this->assertSame('finance_approved', $refund->fresh()->status);
        $this->decide($refund, $this->director)->assertSessionHasNoErrors();
        $this->decide($refund, $this->director)->assertSessionHasErrors('decision');
        $this->assertSame('authorized', $refund->fresh()->status);
    }

    public function test_one_person_with_two_finance_roles_still_cannot_take_two_steps(): void
    {
        $refund = $this->submitted();
        $this->verify($refund->receipts->first(), '50000', [], $this->head)->assertSessionHasNoErrors();
        $this->decide($refund, $this->head)->assertSessionHasNoErrors();
        $this->decide($refund, $this->head)->assertSessionHasErrors('decision');
        $this->decide($refund, $this->person('finance'))->assertSessionHasNoErrors();
    }

    public function test_finance_staff_cannot_handle_their_own_claim(): void
    {
        $refund = $this->submitted($this->accountant);
        $receipt = $refund->receipts->first();
        $this->decide($refund, $this->accountant)->assertSessionHasErrors('decision');
        $this->verify($receipt, '50000')->assertSessionHasErrors('decision');
        $this->actingAs($this->accountant)->get(route('admin.finance.refunds.show', $refund))->assertRedirect(route('staff.refunds.show', $refund));
        $this->actingAs($this->accountant)->post(route('admin.authorizations.discuss', ['refund', $refund->id]), ['body' => 'Mine'])->assertForbidden();
    }

    public function test_the_executive_directors_own_claim_waits_for_someone_else_with_the_role(): void
    {
        $refund = $this->draft($this->director);
        $this->attach($refund);
        $this->actingAs($this->director)->post(route('staff.refunds.submit', $refund), ['declaration' => 1])->assertSessionHasErrors('status');
        $this->assertSame('draft', $refund->fresh()->status);
        $this->person('executive-director');
        $this->submit($refund);
        $this->assertSame('submitted', $refund->fresh()->status);
    }

    public function test_a_returned_claim_starts_again_with_no_earlier_approval(): void
    {
        $refund = $this->submitted();
        $this->verify($refund->receipts->first(), '50000');
        $this->decide($refund, $this->accountant);
        $this->decide($refund, $this->head, 'return')->assertSessionHasErrors('comments');
        $this->decide($refund, $this->head, 'return', 'Use the right budget line')->assertSessionHasNoErrors();
        $this->assertSame(['returned', null], [$refund->fresh()->status, $refund->fresh()->finance_reviewed_by]);
        $this->actingAs($this->staff)->get(route('staff.refunds.show', $refund))->assertSee('Use the right budget line');

        $data = $this->claimData(['30000.50', '9999.50']);
        foreach ($refund->items as $i => $item) {
            $data['items'][$i]['id'] = $item->id;
        }
        $this->actingAs($this->staff)->put(route('staff.refunds.update', $refund), $data)->assertSessionHasNoErrors();
        $refund = $this->submit($refund);
        $this->assertSame([2, '40000.00'], [$refund->terms_version, $refund->amount_requested]);
        $this->decide($refund, $this->accountant, 'approve', null, 1)->assertSessionHasErrors('decision'); // an old page
        // Checked receipts now show more than is claimed, which is fine; the Accountant looks again.
        $this->decide($refund, $this->accountant)->assertSessionHasNoErrors();
        $this->assertSame('finance_reviewed', $refund->fresh()->status);
    }

    public function test_a_submitted_claim_cannot_be_changed_by_any_route(): void
    {
        $refund = $this->authorized();
        $this->actingAs($this->staff)->put(route('staff.refunds.update', $refund), $this->claimData(['90000']))->assertSessionHasErrors('refund');
        $this->actingAs($this->staff)->delete(route('staff.refunds.receipts.destroy', $refund->receipts->first()))->assertSessionHasErrors('refund');
        foreach ([fn () => $refund->update(['amount_requested' => 90000]), fn () => $refund->items->first()->update(['amount' => 1]), fn () => $refund->receipts->first()->delete(), fn () => $refund->delete()] as $change) {
            try {
                $change();
                $this->fail('The change was accepted.');
            } catch (\LogicException) {
                $refund = $refund->fresh();
            }
        }
        // Even a change made directly in the database stops the payment.
        DB::table('staff_refunds')->where('id', $refund->id)->update(['amount_requested' => 90000]);
        $this->assertFalse($refund->fresh()->isAuthorized());
        $this->pay($refund, '50000', 'MM-9')->assertSessionHasErrors('amount');
    }

    public function test_no_code_can_mark_a_claim_authorized_without_the_executive_director(): void
    {
        $refund = $this->submitted();
        foreach (['authorized', 'paid', 'finance_approved'] as $status) {
            try {
                $refund->fresh()->update(['status' => $status]);
                $this->fail("{$status} was accepted.");
            } catch (ValidationException) {
                $this->assertSame('submitted', $refund->fresh()->status);
            }
        }
    }

    public function test_approval_history_cannot_be_changed(): void
    {
        $this->submitted();
        $action = FinanceApprovalAction::first();
        $this->expectException(\LogicException::class);
        $action->update(['comments' => 'Changed']);
    }

    public function test_the_same_payment_is_not_recorded_twice(): void
    {
        $first = $this->authorized();
        $second = $this->authorized(['1000']);
        $this->pay($first, '25000', 'MM-7')->assertSessionHasNoErrors();
        $this->pay($first, '25000', 'mm-7')->assertSessionHasErrors('payment_reference');
        $this->pay($second, '1000', 'MM-7')->assertSessionHasErrors('payment_reference');
        $this->assertSame('25000.00', $first->fresh()->paid_amount);
        $this->pay($first, '1000', 'MM-8', $this->staff)->assertForbidden();
        $this->pay($first, '1000', 'MM-8', $this->director)->assertForbidden();
    }

    public function test_a_reversed_payment_can_be_paid_again_and_leaves_a_trace(): void
    {
        $refund = $this->authorized();
        $this->pay($refund, '50000', 'MM-1');
        $voucher = PaymentVoucher::where('staff_refund_id', $refund->id)->first();
        $reverse = fn (User $by) => $this->actingAs($by)->post(route('admin.finance.refunds.reverse', $voucher), ['reason' => 'Wrong number']);
        $reverse($this->accountant)->assertSessionHasErrors('reason');
        $reverse($this->head)->assertSessionHasNoErrors();
        $reverse($this->head)->assertSessionHasErrors('reason');
        $this->assertSame(['authorized', '0.00', 'cancelled'], [$refund->fresh()->status, $refund->fresh()->paid_amount, $voucher->fresh()->status]);
        $this->pay($refund, '50000', 'MM-1')->assertSessionHasNoErrors();
        $this->assertSame('paid', $refund->fresh()->status);
    }

    public function test_receipts_that_do_not_agree_need_an_explanation(): void
    {
        $refund = $this->submitted();
        $this->verify($refund->receipts->first(), '45000');
        $this->decide($refund, $this->accountant)->assertSessionHasErrors('decision');
        $this->actingAs($this->accountant)->post(route('admin.finance.refunds.justify', $refund), ['discrepancy_note' => 'Boda has no receipt'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->get(route('staff.refunds.show', $refund))->assertDontSee('Boda has no receipt');
        $this->decide($refund, $this->accountant)->assertSessionHasNoErrors();

        $check = $refund->receipts->first()->checks()->first();
        $this->assertSame([null, '45000.00', 'Read the receipt', $this->accountant->id], [$check->old_values['total'], $check->new_values['total'], $check->reason, $check->user_id]);
    }

    public function test_the_same_receipt_on_two_claims_is_flagged_without_accusing_the_claimant(): void
    {
        $first = $this->draft();
        $this->attach($first, null, 'copy');
        $this->submit($first);
        $second = $this->draft($other = $this->person());
        $receipt = $this->attach($second, null, 'copy', 'other-name.png');
        $second = $this->submit($second);
        $this->assertSame('duplicate_suspected', $receipt->fresh()->status);
        $this->actingAs($other)->get(route('staff.refunds.show', $second))->assertOk()->assertDontSee('Duplicate suspected')->assertDontSee('duplicate_suspected')->assertDontSee($first->reference);
        $this->actingAs($this->accountant)->get(route('admin.finance.refunds.show', $second))->assertSee('Duplicate suspected')->assertSee($first->reference);
        $this->decide($second, $this->accountant)->assertSessionHasErrors('decision');
        $this->verify($receipt, '50000');
        $this->decide($second, $this->accountant)->assertSessionHasNoErrors();
    }

    public function test_the_discussion_is_private_to_finance_and_the_executive_director(): void
    {
        $refund = $this->submitted();
        $this->actingAs($this->head)->post(route('admin.authorizations.discuss', ['refund', $refund->id]), ['body' => 'Is this trip in the plan?', 'needs_clarification' => 1, 'mentions' => [$this->director->id, $this->staff->id], 'files' => [$this->png('note.png', 'n')]])->assertSessionHasNoErrors();
        $comment = FinanceDiscussionComment::first();
        $this->assertSame([$this->director->id], array_column($comment->mentions, 'id'));
        $this->assertStringNotContainsString('trip', DB::table('finance_discussion_comments')->value('body'));
        $this->assertStringNotContainsString('trip', DB::table('user_notifications')->get()->toJson().DB::table('audit_logs')->get()->toJson());

        foreach ([$this->accountant, $this->head, $this->director] as $person) {
            $this->actingAs($person)->get(route('admin.finance.refunds.show', $refund))->assertSee('Is this trip in the plan?');
        }
        $admin = $this->person('super-administrator');
        $this->actingAs($admin)->get(route('admin.finance.refunds.show', $refund))->assertOk()->assertDontSee('Is this trip in the plan?')->assertDontSee('0700 123456');
        foreach ([$this->staff, $admin, $this->person('hr'), $this->person('procurement-officer')] as $person) {
            $this->actingAs($person)->get(route('admin.authorizations.discussion.file', [$comment, 0]))->assertForbidden();
            $this->actingAs($person)->post(route('admin.authorizations.discuss', ['refund', $refund->id]), ['body' => 'Hello'])->assertForbidden();
        }
        $this->actingAs($this->staff)->get(route('staff.refunds.show', $refund))->assertDontSee('Is this trip in the plan?');
    }

    public function test_authorized_refunds_are_committed_and_then_spent_on_the_budget_line(): void
    {
        $workplan = Workplan::create(['title' => 'Plan']);
        $activity = Activity::create(['workplan_id' => $workplan->id, 'title' => 'Bootcamp']);
        $line = BudgetLine::create(['activity_id' => $activity->id, 'code' => '1.1', 'description' => 'Transport', 'quantity' => 1, 'unit_cost' => 60000, 'frequency' => 1, 'amount' => 60000, 'currency' => 'UGX', 'created_by' => $this->head->id]);
        $available = fn () => app(BudgetBalance::class)->line($line->fresh())['available'];
        $refund = $this->authorized(['50000'], ['budget_line_id' => $line->id]);
        $this->assertEquals(10000, $available());
        $this->pay($refund, '20000', 'A');
        $this->assertEquals(10000, $available());
        $this->pay($refund, '30000', 'B');
        $this->assertEquals(10000, $available());

        $tooMuch = $this->submitted(null, ['10001'], ['budget_line_id' => $line->id]);
        $this->verify($tooMuch->receipts->first(), '10001');
        $this->decide($tooMuch, $this->accountant);
        $this->decide($tooMuch, $this->head)->assertSessionHasErrors('decision');
    }

    public function test_exports_hold_only_what_the_person_may_see(): void
    {
        $refund = $this->submitted();
        $response = $this->actingAs($this->accountant)->get(route('admin.finance.refunds.index', ['export' => 'csv']))->assertOk();
        $csv = $response->streamedContent() ?: $response->getContent();
        $this->assertStringContainsString($refund->reference, $csv);
        $this->assertStringNotContainsString('0700 123456', $csv);
        $this->actingAs($this->staff)->get(route('admin.finance.refunds.index', ['export' => 'csv']))->assertForbidden();
    }

    // -- Dialogs over the list, and what the money was for ---------------------------------

    public function test_claims_open_over_their_list_and_keep_their_own_address(): void
    {
        $refund = $this->draft();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'];
        foreach ([route('staff.refunds.create') => 'New refund claim', route('staff.refunds.edit', $refund) => 'Edit '.$refund->reference, route('staff.refunds.show', $refund) => 'Delete draft'] as $url => $text) {
            $this->actingAs($this->staff)->get($url)->assertOk()->assertSee('<h1>My Refunds</h1>', false)->assertSee('data-record-modal ', false)->assertSee($text);
            $this->get($url.'?modal=1', $ajax)->assertOk()->assertDontSee('<h1>', false)->assertSee('data-record-modal ', false)->assertSee($text);
        }
        // The list itself opens nothing, and its page links stay on the list.
        $this->get(route('staff.refunds.index'))->assertDontSee('id="recordModal"', false)->assertSee('data-record-modal-link', false);

        $refund = $this->submitted();
        $url = route('admin.finance.refunds.show', $refund);
        $this->actingAs($this->accountant)->get($url)->assertOk()->assertSee('<h1>Staff refunds</h1>', false)->assertSee('id="recordModal"', false);
        $this->get($url.'?modal=1', $ajax)->assertOk()->assertDontSee('<h1>', false)->assertSee('Confidential discussion');
        // Nobody reads a claim through the dialog who could not read it before.
        $this->actingAs($this->person())->get(route('staff.refunds.show', $refund).'?modal=1', $ajax)->assertForbidden();
        $this->get($url.'?modal=1', $ajax)->assertForbidden();
    }

    public function test_the_dialog_opens_on_the_tab_that_needs_attention(): void
    {
        $tab = fn (string $name) => 'data-start-tab="'.$name.'"';
        $refund = $this->draft();
        // Just saved: receipts come next. Opened again later: the claim itself.
        $this->actingAs($this->staff)->get(route('staff.refunds.show', $refund))->assertSee($tab('receipts'), false);
        $this->get(route('staff.refunds.show', $refund))->assertDontSee('data-start-tab', false);

        $this->followingRedirects()->post(route('staff.refunds.receipts.store', $refund), ['receipts' => [$this->png('a.png', 'a')], 'item_ids' => [$refund->items->first()->id]])->assertSee($tab('receipts'), false)->assertSee('Receipt attached.');
        $this->followingRedirects()->post(route('staff.refunds.receipts.store', $refund), ['receipts' => [$this->png('b.png', 'b')], 'item_ids' => [$refund->items->last()->id]])->assertSee($tab('submit'), false);

        // A mistake on the second tab opens the form there, with everything typed still in it.
        $data = $this->claimData(['100']);
        $data['items'][0]['amount'] = 'ten';
        $this->followingRedirects()->from(route('staff.refunds.create'))->post(route('staff.refunds.store'), $data)
            ->assertSee('data-error-tab="expenses"', false)->assertSee('Field visit to Gulu')->assertSee('value="ten"', false);
        $data['items'][0]['amount'] = '';
        $this->followingRedirects()->from(route('staff.refunds.create'))->post(route('staff.refunds.store'), $data)->assertSee('The expense amount field is required.')->assertDontSee('items.0.amount');

        $refund = $this->submitted();
        $receipt = $refund->receipts->first();
        $this->actingAs($this->accountant)->followingRedirects()->from(route('admin.finance.refunds.show', $refund))
            ->post(route('admin.finance.refunds.receipts.verify', $receipt), ['_receipt' => $receipt->id, '_tab' => 'receipts'])->assertSee($tab('receipts'), false);
    }

    public function test_a_claim_names_its_programme_and_project(): void
    {
        $digital = \App\Models\Programme::create(['name' => 'Digital Skills', 'status' => 'active']);
        $health = \App\Models\Programme::create(['name' => 'Health', 'status' => 'active']);
        $project = \App\Models\Project::create(['name' => 'Gulu Hub', 'programme_id' => $digital->id, 'status' => 'active']);

        $alone = $this->draft(null, ['100'], ['programme_id' => $health->id]);
        $this->assertSame([$health->id, null], [$alone->programme_id, $alone->project_id]);
        // The project decides, so the two can never disagree.
        $refund = $this->submitted(null, ['100'], ['programme_id' => $health->id, 'project_id' => $project->id]);
        $this->assertSame([$digital->id, $project->id], [$refund->programme_id, $refund->project_id]);

        $this->actingAs($this->staff)->get(route('staff.refunds.show', $refund))->assertSee('Gulu Hub, Digital Skills');
        $this->actingAs($this->accountant)->get(route('admin.finance.refunds.show', $refund))->assertSee('Gulu Hub, Digital Skills');
        $response = $this->get(route('admin.finance.refunds.index', ['export' => 'csv']));
        $this->assertStringContainsString('Digital Skills', $response->streamedContent() ?: $response->getContent());
        $this->actingAs($this->staff)->post(route('staff.refunds.store'), $this->claimData(['100'], ['programme_id' => 999]))->assertSessionHasErrors('programme_id');

        $this->expectException(\LogicException::class);
        $refund->update(['programme_id' => $health->id]);
    }

    // -- Reading receipts ----------------------------------------------------------------

    private function ai(string $provider = 'anthropic', bool $approve = true): void
    {
        $integration = AiIntegration::create(['provider' => $provider, 'model' => 'test-model', 'feature' => AiIntegration::SYSTEM_FEATURE, 'enabled' => true, 'encrypted_api_key' => \Illuminate\Support\Facades\Crypt::encryptString('key')]);
        if ($approve) {
            app(AuthorizationPolicy::class)->approveReceiptDestination($integration->destination());
        }
    }

    private function answer(array $fields): array
    {
        return ['content' => [['type' => 'text', 'text' => json_encode($fields + ['merchant' => 'Shop', 'receipt_number' => 'R1', 'receipt_date' => today()->subDays(3)->toDateString(), 'currency' => 'UGX', 'tax' => null, 'confidence' => 95, 'problem' => null])]], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1], 'stop_reason' => 'end_turn'];
    }

    public function test_a_read_receipt_is_matched_but_never_moves_the_claim(): void
    {
        $this->ai();
        Http::fake(['*' => Http::response($this->answer(['total' => 50000]))]);
        $refund = $this->submitted();
        $receipt = $refund->receipts->first()->fresh();
        $this->assertSame(['matched', '50000.00', 'submitted'], [$receipt->status, $receipt->total, $refund->status]);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => data_get($r->data(), 'messages.0.content.0.type') === 'image');
        $this->assertFalse(app(ReceiptReader::class)->read($receipt->id));
        $this->decide($refund, $this->accountant)->assertSessionHasNoErrors();
    }

    public function test_a_wrong_or_unclear_reading_goes_to_the_accountant(): void
    {
        $this->ai();
        Http::fake(['*' => Http::sequence()->push($this->answer(['total' => 49000]))->push($this->answer(['total' => 50000, 'confidence' => 40]))->push($this->answer(['total' => null, 'problem' => 'Blurred']))]);
        $status = fn () => $this->submitted()->receipts->first()->fresh()->status;
        $this->assertSame('discrepancy', $status());
        $this->assertSame('unreadable', $status());
        $this->assertSame('unreadable', $status());
    }

    public function test_two_receipts_with_the_same_number_and_total_are_flagged(): void
    {
        $this->ai();
        Http::fake(['*' => Http::response($this->answer(['total' => 50000]))]);
        $this->submitted();
        $this->assertSame('duplicate_suspected', $this->submitted($this->person())->receipts->first()->fresh()->status);
    }

    public function test_when_the_ai_is_down_the_claim_is_still_submitted_and_checked_by_hand(): void
    {
        $this->ai();
        Http::fake(['*' => Http::response(['error' => 'no'], 400)]);
        $refund = $this->submitted();
        $receipt = $refund->receipts->first();
        $this->assertSame(['submitted', 'pending'], [$refund->status, $receipt->fresh()->status]);
        $this->travel(3)->minutes();
        $this->artisan('refunds:read-receipts');
        $this->artisan('refunds:read-receipts');
        $this->travel(3)->minutes();
        $this->artisan('refunds:read-receipts');
        $this->assertSame('failed', $receipt->fresh()->status);
        $this->verify($receipt, '50000')->assertSessionHasNoErrors();
        $this->decide($refund, $this->accountant)->assertSessionHasNoErrors();
    }

    public function test_receipts_go_nowhere_until_the_provider_is_approved(): void
    {
        $this->ai('anthropic', false);
        Http::fake();
        $this->submitted();
        AiIntegration::query()->update(['endpoint' => 'https://elsewhere.example/v1']);
        app(AuthorizationPolicy::class)->approveReceiptDestination('anthropic|');
        $this->submitted();
        Http::assertNothingSent();
    }
}
