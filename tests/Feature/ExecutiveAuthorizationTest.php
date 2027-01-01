<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\ConceptNote;
use App\Models\FinanceRequisition;
use App\Models\PaymentVoucher;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Workplan;
use App\Services\Finance\AuthorizationPolicy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Purchase requests and concept notes: nothing is committed before the Executive Director authorizes it, and old records are left alone. */
class ExecutiveAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $accountant;
    private User $head;
    private User $director;
    private User $buyer;
    private User $lead;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->seed(RolePermissionSeeder::class);
        foreach (['staff' => null, 'accountant' => 'accountant', 'head' => 'finance', 'director' => 'executive-director', 'buyer' => 'procurement-officer', 'lead' => 'programs-lead'] as $name => $role) {
            $this->{$name} = $this->person($role);
        }
    }

    private function person(?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function enforce(): void
    {
        $this->actingAs($this->director)->post(route('admin.authorizations.settings.save'), ['setting' => 'enforce', 'confirm' => 1])->assertSessionHas('success');
    }

    private function request(float $cost = 100000, bool $submit = true, array $extra = []): PurchaseRequest
    {
        $this->actingAs($this->staff)->post(route('staff.purchase-requests.store'), $extra + ['justification' => 'Laptops for trainers', 'currency' => 'UGX', 'items' => [['item_name' => 'Laptop', 'quantity' => 1, 'estimated_unit_cost' => $cost]], 'submit_now' => (int) $submit])->assertSessionHasNoErrors();

        return PurchaseRequest::latest('id')->first();
    }

    private function decide($record, User $by, string $decision = 'approve', ?string $comments = null)
    {
        return $this->actingAs($by)->post(route('admin.authorizations.decide', [$record->authorizationKind(), $record->id]), ['decision' => $decision, 'comments' => $comments, 'version' => $record->fresh()->terms_version]);
    }

    private function authorize_($record)
    {
        foreach ([$this->accountant, $this->head, $this->director] as $person) {
            $this->decide($record, $person)->assertSessionHasNoErrors();
        }

        return $record->fresh();
    }

    private function supplier(string $name = 'Tech Ltd'): Supplier
    {
        return Supplier::create(['name' => $name, 'supplier_number' => 'S-'.uniqid(), 'email' => 'sales@example.test', 'status' => 'active', 'prequalification_status' => 'approved', 'prequalified_until' => today()->addYear()]);
    }

    private function quote(PurchaseRequest $pr, Supplier $supplier, float $total): Quotation
    {
        return Quotation::create(['purchase_request_id' => $pr->id, 'supplier_id' => $supplier->id, 'subtotal' => $total, 'tax_amount' => 0, 'total_amount' => $total, 'currency' => 'UGX']);
    }

    private function award(PurchaseRequest $pr, Quotation $q)
    {
        return $this->actingAs($this->buyer)->post(route('admin.procurement.evaluations.award', $pr), ['quotation_id' => $q->id, 'award_justification' => 'Best price']);
    }

    private function order(PurchaseRequest $pr, Supplier $supplier, ?User $by = null, string $currency = 'UGX')
    {
        return $this->actingAs($by ?? $this->buyer)->post(route('admin.procurement.purchase-orders.store'), ['purchase_request_id' => $pr->id, 'supplier_id' => $supplier->id, 'order_date' => today()->toDateString(), 'currency' => $currency]);
    }

    public function test_nothing_changes_until_the_rule_is_switched_on(): void
    {
        $pr = $this->request();
        $this->assertFalse($pr->authorization_required);
        $this->actingAs($this->buyer)->post(route('admin.procurement.requests.approve', $pr), ['approval_stage' => 'final', 'decision' => 'approved'])->assertSessionHas('success');
        $this->assertSame(['approved', false], [$pr->fresh()->status, $pr->fresh()->isAuthorized()]);

        // Switching on does not touch it, and it is never called authorized.
        $this->enforce();
        $pr = $pr->fresh();
        $this->assertFalse($pr->authorization_required);
        $this->assertSame('Approved', $pr->statusLabel());
        $this->order($pr, $this->supplier())->assertSessionHas('success');
        $this->assertSame('ordered', $pr->fresh()->status);
        $this->actingAs($this->accountant)->get(route('admin.authorizations.purchase', $pr))->assertOk()->assertSee('has not authorized it');
    }

    public function test_only_the_director_or_an_administrator_switches_the_rule_on_and_nobody_switches_it_off(): void
    {
        foreach ([$this->head, $this->accountant, $this->buyer] as $person) {
            $this->actingAs($person)->get(route('admin.authorizations.settings'))->assertForbidden();
            $this->actingAs($person)->post(route('admin.authorizations.settings.save'), ['setting' => 'enforce', 'confirm' => 1])->assertForbidden();
        }
        $this->actingAs($this->director)->post(route('admin.authorizations.settings.save'), ['setting' => 'enforce'])->assertSessionHasErrors('confirm');
        $this->assertFalse(app(AuthorizationPolicy::class)->enabled());
        $this->actingAs($this->director)->get(route('admin.authorizations.settings'))->assertOk();
        $this->enforce();
        $since = app(AuthorizationPolicy::class)->since()->toIso8601String();
        $this->travel(1)->hours();
        $this->enforce();
        $this->assertSame($since, app(AuthorizationPolicy::class)->since()->toIso8601String());
    }

    public function test_a_purchase_request_cannot_be_sourced_or_ordered_before_authorization(): void
    {
        $this->enforce();
        $supplier = $this->supplier();
        $pr = $this->request();
        $this->assertTrue($pr->authorization_required);
        $admin = $this->person('super-administrator');

        // The old shortcuts, for procurement and for administrators.
        foreach ([$this->buyer, $admin] as $person) {
            foreach (['final', 'finance'] as $stage) {
                $this->actingAs($person)->post(route('admin.procurement.requests.approve', $pr), ['approval_stage' => $stage, 'decision' => 'approved'])->assertSessionHas('error');
            }
            $this->order($pr, $supplier, $person)->assertSessionHas('error');
        }
        $this->actingAs($this->buyer)->post(route('admin.procurement.requests.approve', $pr), ['approval_stage' => 'manager', 'decision' => 'approved'])->assertSessionHas('success');
        foreach ([null, $this->accountant, $this->head] as $person) {
            if ($person) {
                $this->decide($pr, $person)->assertSessionHasNoErrors();
            }
            $this->actingAs($this->buyer)->post(route('admin.procurement.quotations.store', $pr), ['supplier_id' => $supplier->id, 'subtotal' => 1, 'total_amount' => 1, 'currency' => 'UGX'])->assertSessionHas('error');
            $this->actingAs($this->buyer)->post(route('admin.procurement.quotations.request', $pr), ['supplier_ids' => [$supplier->id], 'due_date' => today()->addWeek()->toDateString()])->assertSessionHas('error');
            $this->order($pr, $supplier)->assertSessionHas('error');
        }
        $this->assertSame(0, PurchaseOrder::count());
        $this->decide($pr, $admin)->assertSessionHasErrors('decision');
        $this->decide($pr, $this->director)->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'Authorized'], [$pr->fresh()->status, $pr->fresh()->statusLabel()]);
        $this->order($pr, $supplier, null, 'USD')->assertSessionHas('error');
        $this->order($pr, $supplier)->assertSessionHas('success');
        $this->order($pr, $supplier)->assertSessionHas('error');
        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_a_price_above_the_authorized_amount_needs_a_new_authorization(): void
    {
        $this->enforce();
        $pr = $this->authorize_($this->request(100000));
        $supplier = $this->supplier();
        $quote = $this->quote($pr, $supplier, 120000);
        $this->award($pr, $quote)->assertSessionHas('error');
        $this->actingAs($this->buyer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('Above the authorized amount');
        $this->actingAs($this->buyer)->post(route('admin.procurement.evaluations.renew', $pr), ['quotation_id' => $quote->id, 'reason' => 'Prices rose'])->assertSessionHas('success');
        $pr = $pr->fresh();
        $this->assertSame(['submitted', 2, false], [$pr->status, $pr->terms_version, $pr->isAuthorized()]);
        $this->award($pr, $quote)->assertSessionHas('error');
        $pr = $this->authorize_($pr);
        $this->assertSame(['sourcing', '120000.00'], [$pr->status, $pr->authorized_amount]);
        $this->award($pr, $quote)->assertSessionHas('success');
        $this->order($pr, $supplier)->assertSessionHas('success');
        $this->assertEquals(120000, PurchaseOrder::first()->total_amount);
    }

    public function test_changing_an_authorized_request_stops_the_order_and_the_payment(): void
    {
        $this->enforce();
        $pr = $this->authorize_($this->request(100000));
        $supplier = $this->supplier();
        $this->order($pr, $supplier)->assertSessionHas('success');
        $po = PurchaseOrder::first();
        $voucher = fn () => $this->actingAs($this->accountant)->post(route('admin.finance.vouchers.store'), ['source' => 'purchase_order', 'purchase_order_id' => $po->id, 'payment_method' => 'cheque', 'voucher_date' => today()->toDateString()]);
        $voucher()->assertSessionHasNoErrors();
        $v = PaymentVoucher::first();
        $this->actingAs($this->head)->post(route('admin.finance.vouchers.approve', $v))->assertSessionHas('success');

        DB::table('purchase_request_items')->where('purchase_request_id', $pr->id)->update(['quantity' => 9]);
        $this->assertFalse($pr->fresh()->isAuthorized());
        $this->actingAs($this->accountant)->post(route('admin.finance.vouchers.pay', $v), ['payment_reference' => 'C1', 'proof' => [UploadedFile::fake()->create('p.pdf', 5, 'application/pdf')]])->assertSessionHas('error');
        $this->assertSame('approved', $v->fresh()->status);
        DB::table('purchase_request_items')->where('purchase_request_id', $pr->id)->update(['quantity' => 1]);
        $this->actingAs($this->accountant)->post(route('admin.finance.vouchers.pay', $v), ['payment_reference' => 'C1', 'proof' => [UploadedFile::fake()->create('p.pdf', 5, 'application/pdf')]]);
        $this->assertSame('paid', $v->fresh()->status);
    }

    public function test_a_returned_request_is_corrected_and_keeps_its_history(): void
    {
        $this->enforce();
        $pr = $this->request();
        $this->decide($pr, $this->accountant);
        $this->decide($pr, $this->head, 'return', 'Say which trainers')->assertSessionHasNoErrors();
        $this->assertSame('draft', $pr->fresh()->status);
        $this->actingAs($this->staff)->get(route('staff.purchase-requests.index'))->assertOk()->assertSee('Say which trainers');
        $this->actingAs($this->staff)->get(route('staff.purchase-requests.edit', $pr))->assertOk()->assertSee('Say which trainers');
        $this->actingAs($this->staff)->delete(route('staff.purchase-requests.destroy', $pr))->assertStatus(422);
        $this->actingAs($this->person())->get(route('staff.purchase-requests.edit', $pr))->assertForbidden();
        $this->actingAs($this->staff)->put(route('staff.purchase-requests.update', $pr), ['justification' => 'Laptops for Gulu trainers', 'currency' => 'UGX', 'items' => [['item_name' => 'Laptop', 'quantity' => 2, 'estimated_unit_cost' => 90000]], 'submit_now' => 1])->assertSessionHasNoErrors();
        $pr = $pr->fresh();
        $this->assertSame(['submitted', 2, '180000.00', null], [$pr->status, $pr->terms_version, $pr->estimated_total, $pr->finance_reviewed_by]);
        $this->assertSame(['submitted', 'reviewed', 'returned', 'submitted'], $pr->approvalActions->pluck('action')->all());
        $this->assertSame('180000.00', $pr->approvalActions->last()->amount);
    }

    public function test_code_cannot_approve_a_request_or_note_around_the_director(): void
    {
        $this->enforce();
        $pr = $this->request();
        $note = $this->note();
        foreach ([[$pr, ['approved', 'sourcing', 'ordered', 'received', 'finance_approved']], [$note, ['approved', 'finance_approved']]] as [$record, $statuses]) {
            foreach ($statuses as $status) {
                try {
                    $record->fresh()->update(['status' => $status]);
                    $this->fail("{$status} was accepted.");
                } catch (ValidationException) {
                    $this->assertSame('submitted', $record->fresh()->status);
                }
            }
        }
        $this->expectException(ValidationException::class);
        PurchaseRequest::create(['request_number' => 'PR-X', 'requester_user_id' => $this->staff->id, 'status' => 'approved']);
    }

    private function note(bool $submit = true): ConceptNote
    {
        $workplan = Workplan::firstOrCreate(['title' => 'Plan']);
        $activity = Activity::firstOrCreate(['title' => 'Bootcamp', 'workplan_id' => $workplan->id]);
        $this->actingAs($this->staff)->post(route('staff.concept-notes.store'), ['title' => 'Bootcamp', 'currency' => 'UGX', 'activity_id' => $activity->id, 'sections' => ['background' => 'Why', 'purpose' => 'What'], 'budget' => [['item' => 'Venue', 'days' => 1, 'rate' => 500000, 'quantity' => 1]], 'action' => $submit ? 'submit' : 'save'])->assertSessionHasNoErrors();

        return ConceptNote::latest('id')->first();
    }

    private function review(ConceptNote $note, User $by, string $decision = 'approved')
    {
        return $this->actingAs($by)->post(route('admin.finance.concept-notes.decide', $note), ['decision' => $decision, 'review_notes' => 'Noted']);
    }

    public function test_a_concept_note_goes_through_the_department_finance_and_the_director(): void
    {
        $this->enforce();
        $note = $this->note();
        $this->assertSame(['submitted', true], [$note->status, $note->authorization_required]);
        $this->review($note, $this->director)->assertSessionHasErrors('decision');
        $this->decide($note, $this->accountant)->assertSessionHasErrors('decision');
        $this->review($note, $this->lead)->assertSessionHasNoErrors();
        $this->assertSame('reviewed', $note->fresh()->status);

        $line = BudgetLine::create(['activity_id' => $note->activity_id, 'code' => '1', 'description' => 'Venue', 'quantity' => 1, 'unit_cost' => 900000, 'frequency' => 1, 'amount' => 900000, 'currency' => 'UGX', 'created_by' => $this->head->id]);
        $requisition = fn () => $this->actingAs($this->staff)->post(route('staff.requisitions.store'), ['type' => 'cash_advance', 'budget_line_id' => $line->id, 'purpose' => 'Venue', 'concept_note_id' => $note->id, 'items' => [['description' => 'Venue', 'quantity' => 1, 'unit_cost' => 500000]], 'submit_now' => 0]);
        $requisition()->assertSessionHasErrors('concept_note_id');
        $this->actingAs($this->head)->post(route('admin.finance.concept-notes.add-to-budget', $note))->assertSessionHasErrors('concept_note');

        $note = $this->authorize_($note);
        $this->assertSame(['approved', 'Authorized', true], [$note->status, $note->statusLabel(), $note->isAuthorized()]);
        $requisition()->assertSessionHasNoErrors();
        $this->assertSame(1, FinanceRequisition::count());
        foreach ([$this->accountant, $this->lead, $this->director] as $person) {
            $this->actingAs($person)->get(route('admin.finance.concept-notes.show', $note))->assertOk()->assertSee('Executive Director');
        }
        $this->actingAs($this->staff)->get(route('staff.concept-notes.index'))->assertOk()->assertSee('Authorized');
    }

    public function test_the_earlier_concept_note_flow_still_works_and_is_labelled(): void
    {
        $note = $this->note();
        $this->review($note, $this->lead)->assertSessionHasNoErrors();
        $this->enforce();
        $this->assertSame(['approved', false], [$note->fresh()->status, $note->fresh()->isAuthorized()]);
        $this->actingAs($this->director)->get(route('admin.finance.concept-notes.show', $note))->assertOk()->assertSee('Approved before the Executive Director');
    }

    public function test_the_discussion_stays_hidden_from_procurement_and_the_lead(): void
    {
        $this->enforce();
        $pr = $this->request();
        $note = $this->note();
        foreach ([$pr, $note] as $record) {
            $this->actingAs($this->head)->post(route('admin.authorizations.discuss', [$record->authorizationKind(), $record->id]), ['body' => 'Private remark'])->assertSessionHasNoErrors();
        }
        $this->decide($pr, $this->accountant, 'approve', 'Internal comment');
        $this->actingAs($this->buyer)->get(route('admin.authorizations.purchase', $pr))->assertOk()->assertDontSee('Private remark')->assertDontSee('Internal comment');
        $this->actingAs($this->lead)->get(route('admin.finance.concept-notes.show', $note))->assertOk()->assertDontSee('Private remark');
        $this->actingAs($this->director)->get(route('admin.authorizations.purchase', $pr))->assertOk()->assertSee('Private remark')->assertSee('Internal comment');
        $this->actingAs($this->director)->get(route('admin.finance.concept-notes.show', $note))->assertOk()->assertSee('Private remark');
        $this->actingAs($this->staff)->get(route('admin.authorizations.purchase', $pr))->assertForbidden();
    }

    public function test_reimbursement_requisitions_move_to_staff_refunds(): void
    {
        $this->enforce();
        $workplan = Workplan::create(['title' => 'Plan']);
        $line = BudgetLine::create(['activity_id' => Activity::create(['title' => 'A', 'workplan_id' => $workplan->id])->id, 'code' => '1', 'description' => 'Venue', 'quantity' => 1, 'unit_cost' => 9000, 'frequency' => 1, 'amount' => 9000, 'currency' => 'UGX', 'created_by' => $this->head->id]);
        $post = fn (string $type) => $this->actingAs($this->staff)->post(route('staff.requisitions.store'), ['type' => $type, 'budget_line_id' => $line->id, 'purpose' => 'Taxi', 'items' => [['description' => 'Taxi', 'quantity' => 1, 'unit_cost' => 500]], 'submit_now' => 0]);
        $post('reimbursement')->assertSessionHasErrors('type');
        $post('payment')->assertSessionHasNoErrors();
    }

    public function test_the_queue_shows_each_person_what_waits_for_them(): void
    {
        $this->enforce();
        $pr = $this->request();
        // The first page after a decision repeats the reference in its message, so look twice.
        $see = fn (User $by, bool $yes) => [$this->actingAs($by)->get(route('admin.authorizations.index')), $this->get(route('admin.authorizations.index', ['show' => 'mine']))->assertOk()][1]->{$yes ? 'assertSee' : 'assertDontSee'}($pr->request_number);
        $see($this->accountant, true);
        $see($this->director, false);
        $this->decide($pr, $this->accountant);
        $see($this->accountant, false);
        $see($this->head, true);
        $this->decide($pr, $this->head);
        $see($this->director, true);
        $this->assertGreaterThan(0, DB::table('user_notifications')->where('user_id', $this->director->id)->where('type', 'finance_authorization')->count());
        $this->actingAs($this->director)->get(route('admin.authorizations.index', ['show' => 'mine', 'export' => 'csv']))->assertOk();
    }
}
