<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\ConceptNote;
use App\Models\FinanceRequisition;
use App\Models\PaymentAcknowledgement;
use App\Models\PaymentVoucher;
use App\Models\Role;
use App\Models\User;
use App\Models\Workplan;
use App\Support\AmountInWords;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Concept notes, WITU requisition and acknowledgement forms, and the budget vs actual report. */
class FinanceDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;
    private User $director;
    private User $staff;
    private Activity $activity;
    private BudgetLine $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->finance = $this->user('finance');
        $this->director = $this->user('executive-director');
        $this->staff = $this->user();
        $this->activity = Activity::create(['workplan_id' => Workplan::create(['title' => 'Plan 2027'])->id, 'title' => 'Learning visit', 'activity_code' => 'A7']);
        $this->line = BudgetLine::create(['activity_id' => $this->activity->id, 'code' => '7.1', 'description' => 'Field costs', 'quantity' => 1, 'unit_cost' => 5000000, 'frequency' => 1, 'currency' => 'UGX', 'funding_source' => 'Mastercard Foundation']);
    }

    public function test_requisition_codes_come_from_projects_programmes_and_donors(): void
    {
        $programme = \App\Models\Programme::create(['name' => 'Elevate Her', 'code' => 'PRG-EH', 'status' => 'active']);
        $project = \App\Models\Project::create(['programme_id' => $programme->id, 'name' => 'Digital Skills', 'code' => 'PRJ-DS', 'status' => 'active']);
        \App\Models\Project::create(['name' => 'Old', 'code' => 'PRJ-OLD', 'status' => 'cancelled']);
        \App\Models\FundingSource::create(['name' => 'Mastercard Foundation', 'code' => 'MCF', 'is_active' => true]);
        \App\Models\FundingSource::create(['name' => 'USAID', 'code' => 'USAID', 'is_active' => true]);

        $this->actingAs($this->staff)->get(route('staff.requisitions.index'))->assertOk()
            ->assertSee('PRG-EH - Elevate Her')->assertSee('PRJ-DS - Digital Skills')->assertDontSee('PRJ-OLD')
            ->assertSee('MCF - Mastercard Foundation')->assertSee('Other code...');

        $form = ['type' => 'payment', 'budget_line_id' => $this->line->id, 'purpose' => 'Venue', 'items' => [['description' => 'Hall', 'quantity' => 1, 'unit_cost' => 1000]]];
        $type = array_key_first(\App\Models\FinanceRequisition::TYPES);
        $form['type'] = $type;

        // Picked from the lists.
        $this->post(route('staff.requisitions.store'), $form + ['project_code' => 'PRJ-DS', 'donor_code' => 'USAID'])->assertSessionHasNoErrors();
        $req = \App\Models\FinanceRequisition::latest('id')->first();
        $this->assertSame(['PRJ-DS', 'USAID'], [$req->project_code, $req->donor_code]);

        // Typed with "Other code...".
        $this->post(route('staff.requisitions.store'), $form + ['project_code' => '__other', 'project_code_other' => ' X-99 ', 'donor_code' => '__other', 'donor_code_other' => 'MCF, USAID'])->assertSessionHasNoErrors();
        $req = \App\Models\FinanceRequisition::latest('id')->first();
        $this->assertSame(['X-99', 'MCF, USAID'], [$req->project_code, $req->donor_code]);

        // Automatic: the activity's programme code and the funding source's code (not its name).
        $this->activity->update(['programme_id' => $programme->id]);
        $this->post(route('staff.requisitions.store'), $form)->assertSessionHasNoErrors();
        $req = \App\Models\FinanceRequisition::latest('id')->first();
        $this->assertSame(['PRG-EH', 'MCF'], [$req->project_code, $req->donor_code]);

        $this->activity->update(['project_id' => $project->id]);
        $this->post(route('staff.requisitions.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame('PRJ-DS', \App\Models\FinanceRequisition::latest('id')->first()->project_code);
    }

    public function test_finance_manages_gl_codes_and_staff_pick_them_on_requisitions(): void
    {
        $this->actingAs($this->finance)->get(route('admin.gl-accounts.index'))->assertOk()->assertSee('No GL codes yet');
        $this->post(route('admin.gl-accounts.store'), ['code' => '5010', 'name' => 'Travel and transport', 'category' => 'Programme costs', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post(route('admin.gl-accounts.store'), ['code' => '5010', 'name' => 'Duplicate'])->assertSessionHasErrors('code');

        // Bulk upload: all or nothing.
        $csv = fn (string $body) => \Illuminate\Http\UploadedFile::fake()->createWithContent('gl.csv', "code,name,category\n".$body);
        $this->post(route('admin.gl-accounts.import'), ['file' => $csv("6100,Salaries,Staff costs\n5010,Again,\n")])->assertSessionHas('import_errors');
        $this->assertSame(1, \App\Models\GlAccount::count());
        $this->post(route('admin.gl-accounts.import'), ['file' => $csv("6100,Salaries,Staff costs\n6200,Old account,\n")])->assertSessionHas('success', '2 GL code(s) added.');
        \App\Models\GlAccount::where('code', '6200')->update(['is_active' => false]);

        $this->get(route('admin.gl-accounts.index'))->assertSee('Travel and transport')->assertSee('Salaries');
        $this->actingAs($this->staff)->get(route('admin.gl-accounts.index'))->assertForbidden();

        $page = $this->actingAs($this->staff)->get(route('staff.requisitions.index'))->assertOk()
            ->assertSee('<optgroup label="Programme costs">', false)->assertSee('5010 - Travel and transport')->assertSee('6100 - Salaries')->assertDontSee('Old account');

        $form = ['type' => array_key_first(\App\Models\FinanceRequisition::TYPES), 'budget_line_id' => $this->line->id, 'purpose' => 'Venue', 'items' => [['description' => 'Hall', 'quantity' => 1, 'unit_cost' => 1000]]];
        $this->post(route('staff.requisitions.store'), $form + ['gl_code' => '5010'])->assertSessionHasNoErrors();
        $this->assertSame('5010', \App\Models\FinanceRequisition::latest('id')->first()->gl_code);
        $this->post(route('staff.requisitions.store'), $form + ['gl_code' => '__other', 'gl_code_other' => '5010, 6100'])->assertSessionHasNoErrors();
        $this->assertSame('5010, 6100', \App\Models\FinanceRequisition::latest('id')->first()->gl_code);

        // A code used on a requisition cannot be deleted.
        $used = \App\Models\GlAccount::where('code', '5010')->first();
        $this->actingAs($this->finance)->delete(route('admin.gl-accounts.destroy', $used))->assertSessionHas('error');
        $this->assertModelExists($used);
    }

    public function test_budget_lines_carry_a_gl_code_used_by_requisitions(): void
    {
        \App\Models\GlAccount::create(['code' => '5010', 'name' => 'Travel', 'is_active' => true]);
        \App\Models\GlAccount::create(['code' => '5020', 'name' => 'Venue', 'is_active' => true]);
        \App\Models\GlAccount::create(['code' => '9999', 'name' => 'Retired', 'is_active' => false]);

        $this->actingAs($this->finance)->get(route('admin.finance.budget-lines.index'))->assertOk()->assertSee('5010 - Travel')->assertDontSee('9999 - Retired');

        $edit = ['description' => 'Field costs', 'quantity' => 1, 'unit_cost' => 5000000, 'frequency' => 1, 'currency' => 'UGX'];
        $this->put(route('admin.finance.budget-lines.update', $this->line), $edit + ['gl_code' => '9999'])->assertSessionHasErrors('gl_code');
        $this->put(route('admin.finance.budget-lines.update', $this->line), $edit + ['gl_code' => '5010'])->assertSessionHasNoErrors();
        $this->assertSame('5010', $this->line->fresh()->gl_code);

        // Several lines at once, each with its own GL code.
        $this->post(route('admin.finance.budget-lines.store-many'), ['activity_id' => $this->activity->id, 'currency' => 'UGX', 'lines' => [
            ['description' => 'Hall hire', 'unit_cost' => 100, 'gl_code' => '5020'],
            ['description' => 'Fuel', 'unit_cost' => 50, 'gl_code' => ''],
        ]])->assertSessionHasNoErrors();
        $this->assertSame('5020', BudgetLine::where('description', 'Hall hire')->value('gl_code'));
        $this->assertNull(BudgetLine::where('description', 'Fuel')->value('gl_code'));

        // Bulk upload checks the GL code against the list.
        $csv = fn (string $body) => \Illuminate\Http\UploadedFile::fake()->createWithContent('lines.csv', "activity,description,unit_cost,gl_code\n".$body);
        $this->post(route('admin.finance.budget-lines.import'), ['file' => $csv("A7,Snacks,10,9999\n")])->assertSessionHas('import_errors');
        $this->post(route('admin.finance.budget-lines.import'), ['file' => $csv("A7,Snacks,10,5020\n")])->assertSessionHasNoErrors();
        $this->assertSame('5020', BudgetLine::where('description', 'Snacks')->value('gl_code'));

        // A requisition left on Automatic takes the line's GL code.
        $this->actingAs($this->staff)->post(route('staff.requisitions.store'), ['type' => array_key_first(\App\Models\FinanceRequisition::TYPES), 'budget_line_id' => $this->line->id, 'purpose' => 'Trip', 'items' => [['description' => 'Fuel', 'quantity' => 1, 'unit_cost' => 100]]])->assertSessionHasNoErrors();
        $this->assertSame('5010', \App\Models\FinanceRequisition::latest('id')->first()->gl_code);

        // A code on a budget line cannot be deleted.
        $this->actingAs($this->finance)->delete(route('admin.gl-accounts.destroy', \App\Models\GlAccount::where('code', '5020')->first()))->assertSessionHas('error');
    }

    public function test_payment_vouchers_carry_a_gl_code(): void
    {
        \App\Models\GlAccount::create(['code' => '5010', 'name' => 'Travel', 'category' => 'Programme costs', 'is_active' => true]);
        $this->line->update(['gl_code' => '5010']);

        $this->actingAs($this->finance)->get(route('admin.finance.vouchers.index'))->assertOk()
            ->assertSee('Automatic (from the requisition or budget line)')->assertSee('5010 - Travel');

        $direct = ['source' => 'direct', 'budget_line_id' => $this->line->id, 'payee_name' => 'Hotel Ltd', 'amount' => 1000, 'payment_method' => array_key_first(\App\Models\PaymentVoucher::METHODS), 'voucher_date' => now()->toDateString()];

        // Automatic: the budget line's GL code.
        $this->post(route('admin.finance.vouchers.store'), $direct)->assertSessionHasNoErrors();
        $this->assertSame('5010', \App\Models\PaymentVoucher::latest('id')->first()->gl_code);

        // Typed with "Other code(s)...".
        $this->post(route('admin.finance.vouchers.store'), $direct + ['gl_code' => '__other', 'gl_code_other' => '5010, 6100'])->assertSessionHasNoErrors();
        $voucher = \App\Models\PaymentVoucher::latest('id')->first();
        $this->assertSame('5010, 6100', $voucher->gl_code);

        $this->get(route('admin.finance.vouchers.index'))->assertSee('GL 5010, 6100');

        // Used on a voucher: cannot be deleted.
        $this->line->update(['gl_code' => null]);
        \App\Models\FinanceRequisition::query()->update(['gl_code' => null]);
        \App\Models\PaymentVoucher::whereKeyNot($voucher->id)->update(['gl_code' => '5010']);
        $this->delete(route('admin.gl-accounts.destroy', \App\Models\GlAccount::where('code', '5010')->first()))->assertSessionHas('error');
    }

    public function test_requisition_and_concept_note_forms_use_tabs(): void
    {
        $this->actingAs($this->staff)->get(route('staff.requisitions.index'))->assertOk()
            ->assertSee('id="my-req-tabs"', false)->assertSee('id="my-req-tabs-items"', false)->assertSee('id="my-req-tabs-codes"', false);
        $this->actingAs($this->finance)->get(route('admin.finance.requisitions.index'))->assertOk()
            ->assertSee('id="fin-req-tabs"', false);

        $page = $this->actingAs($this->staff)->get(route('staff.concept-notes.create'))->assertOk()
            ->assertSee('id="concept-note-tabs"', false)->assertSee('Objectives &amp; Outputs', false);
        // Every WITU section is still on the form, once.
        foreach (array_keys(\App\Models\ConceptNote::SECTIONS) as $key) {
            if (! in_array($key, ['schedule'], true)) {
                $this->assertSame(1, substr_count($page->getContent(), 'name="sections['.$key.']"'), $key);
            }
        }
        $page->assertSee('name="schedule[0][activity]"', false)->assertSee('name="budget[0][item]"', false);

        // A budget error opens the Budget tab.
        $this->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['budget.0.rate' => 'Rate is wrong.']))])
            ->get(route('staff.concept-notes.create'))->assertSee('data-error-tab="budget"', false);
    }

    private function user(?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function assertPdf($response): void
    {
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_amount_in_words(): void
    {
        $this->assertSame('Four million one hundred and ninety thousand Uganda Shillings only', AmountInWords::convert(4190000, 'UGX'));
        $this->assertSame('One hundred and five US Dollars and fifty cents only', AmountInWords::convert(105.5, 'USD'));
        $this->assertSame('Twenty-one thousand and seven Uganda Shillings only', AmountInWords::convert(21007));
    }

    public function test_concept_note_write_approve_and_raise_requisition(): void
    {
        $payload = [
            'title' => 'WITU Participation in the Learning Visit', 'location' => 'Western Uganda', 'start_date' => '2027-10-13', 'end_date' => '2027-10-16',
            'activity_id' => $this->activity->id, 'currency' => 'UGX',
            'sections' => ['background' => 'Programme background.', 'purpose' => 'To support the visit.', 'objectives' => "1. Review progress\n2. Validate data"],
            'schedule' => [['date' => '2027-10-13', 'activity' => 'Travel', 'location' => 'Kampala–Fort Portal', 'focus' => 'Prepare']],
            'budget' => [
                ['item' => 'Full day per diem', 'days' => 2, 'rate' => 150000, 'quantity' => 3, 'remarks' => '14–15 October'],
                ['item' => 'Vehicle hire', 'days' => 4, 'rate' => 300000, 'quantity' => 1],
                ['item' => '', 'days' => 1, 'rate' => 0, 'quantity' => 1],
            ],
            'action' => 'submit',
        ];
        $this->actingAs($this->staff)->post(route('staff.concept-notes.store'), $payload)->assertSessionHasNoErrors();

        $note = ConceptNote::sole();
        $this->assertSame('submitted', $note->status);
        $this->assertEquals(2100000, $note->total_amount);
        $this->assertSame('Western Uganda | 13–16 October 2027', $note->subtitle());
        $this->assertSame(2, $note->budgetItems()->count());
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->director->id]);

        // Locked once submitted; only approvers decide; the author sees it in the list.
        $this->actingAs($this->staff)->get(route('staff.concept-notes.edit', $note))->assertForbidden();
        $this->actingAs($this->user())->get(route('admin.finance.concept-notes.show', $note))->assertForbidden();
        $this->actingAs($this->finance)->post(route('admin.finance.concept-notes.decide', $note), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->director)->get(route('admin.finance.concept-notes.show', $note))->assertOk()->assertSee('CONCEPT NOTE')->assertSee('Specific Objectives')->assertSee('2,100,000');
        $this->actingAs($this->director)->post(route('admin.finance.concept-notes.decide', $note), ['decision' => 'returned'])->assertSessionHasErrors('review_notes');
        $this->actingAs($this->director)->post(route('admin.finance.concept-notes.decide', $note), ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $note->fresh()->status);

        $this->assertPdf($this->actingAs($this->staff)->get(route('staff.concept-notes.pdf', $note)));
        $this->actingAs($this->user())->get(route('staff.concept-notes.pdf', $note))->assertForbidden();

        // Requisition from the approved budget: quantity = days x quantity, unit cost = rate.
        $this->actingAs($this->staff)->post(route('staff.concept-notes.requisition', $note), ['budget_line_id' => $this->line->id, 'type' => 'cash_advance', 'submit_now' => 1])->assertSessionHasNoErrors();
        $requisition = FinanceRequisition::sole();
        $this->assertSame('submitted', $requisition->status);
        $this->assertSame($note->id, $requisition->concept_note_id);
        $this->assertEquals(2100000, $requisition->amount);
        $this->assertEquals(6, $requisition->items()->first()->quantity);
        $this->assertSame('Mastercard Foundation', $requisition->donor_code);
        $this->assertSame('7.1', $requisition->gl_code);

        // Finance adds the concept note budget to the activity once.
        $this->actingAs($this->finance)->post(route('admin.finance.concept-notes.add-to-budget', $note))->assertSessionHasNoErrors();
        $this->assertSame(3, BudgetLine::where('activity_id', $this->activity->id)->count());
        $this->assertEquals(7100000, $this->activity->fresh()->budget);
        $this->actingAs($this->finance)->post(route('admin.finance.concept-notes.add-to-budget', $note))->assertSessionHasErrors();
    }

    public function test_requisition_form_pdf_and_acknowledgement_checking(): void
    {
        Storage::fake('local');
        $this->actingAs($this->staff)->post(route('staff.requisitions.store'), [
            'type' => 'cash_advance', 'budget_line_id' => $this->line->id, 'purpose' => 'Participant transport refunds', 'project_code' => 'P-10X',
            'items' => [['description' => 'Transport refunds', 'quantity' => 10, 'unit_cost' => 20000]], 'submit_now' => 1,
        ]);
        $req = FinanceRequisition::sole();
        $this->assertSame('P-10X', $req->project_code);

        // Acknowledgements only once approved.
        $this->actingAs($this->staff)->post(route('admin.finance.acknowledgements.store'), ['finance_requisition_id' => $req->id, 'event_name' => 'Bootcamp', 'description' => 'Transport', 'payees' => [['name' => 'A', 'unit_price' => 1]]])
            ->assertSessionHasErrors('finance_requisition_id');

        $this->actingAs($this->finance)->post(route('admin.finance.requisitions.decide', $req), ['decision' => 'approved']);
        $this->actingAs($this->director)->post(route('admin.finance.requisitions.decide', $req), ['decision' => 'approved']);
        $this->assertSame('approved', $req->fresh()->status);

        $this->assertPdf($this->actingAs($this->staff)->get(route('admin.finance.requisitions.pdf', $req)));
        $this->actingAs($this->user())->get(route('admin.finance.requisitions.pdf', $req))->assertForbidden();

        // The requester records one form per payee and uploads signed copies.
        $this->actingAs($this->staff)->post(route('admin.finance.acknowledgements.store'), [
            'finance_requisition_id' => $req->id, 'event_name' => 'Bootcamp', 'location' => 'Kampala', 'description' => 'Transport refund',
            'payees' => [['name' => 'Grace A', 'phone' => '0700', 'quantity' => 1, 'unit_price' => 20000], ['name' => 'Ruth B', 'unit_price' => 20000], ['name' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, PaymentAcknowledgement::count());
        $grace = PaymentAcknowledgement::where('payee_name', 'Grace A')->sole();
        $this->assertSame($this->staff->name, $grace->payer_name);

        $this->assertPdf($this->actingAs($this->staff)->get(route('admin.finance.acknowledgements.pdf', $grace)));
        $this->assertPdf($this->actingAs($this->staff)->get(route('admin.finance.acknowledgements.batch', $req)));
        $this->assertPdf($this->actingAs($this->user())->get(route('admin.finance.acknowledgements.blank')));
        $this->actingAs($this->user())->get(route('admin.finance.acknowledgements.pdf', $grace))->assertForbidden();

        // Cannot check before the signed copy is uploaded.
        $this->actingAs($this->finance)->post(route('admin.finance.acknowledgements.check', $grace), ['outcome' => 'verified'])->assertSessionHas('error');
        $this->actingAs($this->staff)->post(route('admin.finance.acknowledgements.upload', $grace), ['signed_document' => UploadedFile::fake()->create('signed.pdf', 30, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame('received', $grace->fresh()->status);

        // Staff cannot check their own; finance checks; queries need a reason.
        $this->actingAs($this->staff)->post(route('admin.finance.acknowledgements.check', $grace), ['outcome' => 'verified'])->assertForbidden();
        $this->actingAs($this->finance)->post(route('admin.finance.acknowledgements.check', $grace), ['outcome' => 'queried'])->assertSessionHas('error');
        $this->actingAs($this->finance)->post(route('admin.finance.acknowledgements.check', $grace), ['outcome' => 'verified'])->assertSessionHas('success');
        $this->assertSame('verified', $grace->fresh()->status);
        $this->assertEquals(20000, $req->fresh()->load('acknowledgements')->accountedAmount());

        $this->actingAs($this->staff)->delete(route('admin.finance.acknowledgements.destroy', $grace))->assertSessionHas('error');
        $this->actingAs($this->staff)->get(route('staff.requisitions.index'))->assertOk()->assertSee('Grace A');
        $this->actingAs($this->finance)->get(route('admin.finance.acknowledgements.index'))->assertOk()->assertSee('Grace A')->assertSee('Ruth B');
        $this->actingAs($this->staff)->get(route('admin.finance.acknowledgements.index'))->assertForbidden();
    }

    public function test_budget_vs_actual_report(): void
    {
        $other = Activity::create(['workplan_id' => $this->activity->workplan_id, 'title' => 'Bootcamp', 'activity_code' => 'A8']);
        BudgetLine::create(['activity_id' => $other->id, 'description' => 'Venue', 'quantity' => 1, 'unit_cost' => 1000000, 'frequency' => 1, 'currency' => 'UGX']);
        PaymentVoucher::create(['voucher_number' => 'PV-1', 'payee_type' => 'other', 'payee_name' => 'X', 'description' => 'Test', 'budget_line_id' => $this->line->id, 'activity_id' => $this->activity->id, 'amount' => 1500000, 'currency' => 'UGX', 'payment_method' => 'cash', 'voucher_date' => now(), 'status' => 'paid', 'paid_at' => now()]);
        PaymentVoucher::create(['voucher_number' => 'PV-2', 'payee_type' => 'other', 'payee_name' => 'Y', 'description' => 'Test', 'budget_line_id' => $this->line->id, 'activity_id' => $this->activity->id, 'amount' => 500000, 'currency' => 'UGX', 'payment_method' => 'cash', 'voucher_date' => now(), 'status' => 'approved']);
        PaymentVoucher::create(['voucher_number' => 'PV-3', 'payee_type' => 'other', 'payee_name' => 'Z', 'description' => 'Test', 'budget_line_id' => $this->line->id, 'activity_id' => $this->activity->id, 'amount' => 100000, 'currency' => 'UGX', 'payment_method' => 'cash', 'voucher_date' => now(), 'status' => 'paid', 'paid_at' => now()->subYear()]);

        $report = app(\App\Services\Finance\BudgetVsActual::class)->report([]);
        $visit = $report['activities']->firstWhere('activity.id', $this->activity->id);
        $this->assertEquals(5000000, $visit['budget']);
        $this->assertEquals(1600000, $visit['actual']);
        $this->assertEquals(500000, $visit['pending']);
        $this->assertEquals(3400000, $visit['variance']);
        $this->assertEquals(32.0, $visit['burn']);
        $this->assertEquals(2900000, $visit['available']);
        $this->assertEquals(6000000, $report['totals']['budget']);

        $period = app(\App\Services\Finance\BudgetVsActual::class)->report(['from' => now()->subMonth()->toDateString()]);
        $this->assertEquals(1500000, $period['activities']->firstWhere('activity.id', $this->activity->id)['actual']);

        $this->actingAs($this->finance)->get(route('admin.finance.reports.budget-vs-actual'))->assertOk()->assertSee('Learning visit')->assertSee('Bootcamp')->assertSee('32%');
        $csv = $this->actingAs($this->finance)->get(route('admin.finance.reports.budget-vs-actual', ['format' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('Learning visit', $csv->streamedContent());
        $this->assertPdf($this->actingAs($this->director)->get(route('admin.finance.reports.budget-vs-actual', ['format' => 'pdf'])));
        $this->actingAs($this->staff)->get(route('admin.finance.reports.budget-vs-actual'))->assertForbidden();
    }
}
