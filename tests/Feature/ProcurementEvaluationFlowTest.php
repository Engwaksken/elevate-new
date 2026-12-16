<?php

namespace Tests\Feature;

use App\Models\ProcurementEvaluation;
use App\Models\ProcurementEvaluator;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Quotations from pre-qualified suppliers, staff evaluation committee, award, purchase order and report. */
class ProcurementEvaluationFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->officer = $this->staff('procurement-officer');
    }

    private function staff(?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->firstOrFail());
        }

        return $user;
    }

    private function supplier(string $name, string $status = 'approved', ?string $expires = null): Supplier
    {
        return Supplier::create(['name' => $name, 'status' => $status, 'prequalified_at' => $status === 'approved' ? now() : null, 'prequalification_expires_on' => $expires]);
    }

    private function request(string $number = 'PR-TEST-0001'): PurchaseRequest
    {
        $pr = PurchaseRequest::create([
            'request_number' => $number, 'requester_user_id' => $this->staff()->id, 'status' => 'approved',
            'estimated_total' => 1000000, 'currency' => 'UGX', 'justification' => 'Laptops for field officers',
        ]);
        $pr->items()->create(['item_name' => 'Laptop', 'quantity' => 2, 'unit' => 'pcs', 'estimated_unit_cost' => 500000, 'estimated_total' => 1000000]);

        return $pr;
    }

    private function quote(PurchaseRequest $pr, Supplier $supplier, float $total): Quotation
    {
        return Quotation::create(['purchase_request_id' => $pr->id, 'supplier_id' => $supplier->id, 'subtotal' => $total, 'total_amount' => $total, 'currency' => 'UGX', 'status' => 'received']);
    }

    private function signature(): array
    {
        $image = imagecreatetruecolor(120, 40);
        imageline($image, 5, 30, 115, 8, imagecolorallocate($image, 11, 31, 77));
        ob_start();
        imagepng($image);

        return ['signature' => 'data:image/png;base64,'.base64_encode((string) ob_get_clean()), 'signature_source' => 'new', 'signature_consent' => 1];
    }

    private function criteria(): array
    {
        return [
            ['name' => 'Technical compliance', 'weight' => 60],
            ['name' => 'Price', 'weight' => 40],
        ];
    }

    public function test_only_prequalified_suppliers_can_quote(): void
    {
        Storage::fake('local');
        $pr = $this->request();
        $pending = $this->supplier('Pending Ltd', 'pending');
        $expired = $this->supplier('Expired Ltd', 'approved', now()->subDay()->toDateString());
        $good = $this->supplier('Good Ltd');

        foreach ([$pending, $expired] as $supplier) {
            $this->actingAs($this->officer)->post(route('admin.procurement.quotations.store', $pr), [
                'supplier_id' => $supplier->id, 'subtotal' => 100, 'total_amount' => 100, 'currency' => 'UGX',
            ])->assertSessionHasErrors('supplier_id');
        }

        $this->actingAs($this->officer)->post(route('admin.procurement.quotations.store', $pr), [
            'supplier_id' => $good->id, 'subtotal' => 100, 'total_amount' => 100, 'currency' => 'UGX',
            'documents' => [UploadedFile::fake()->create('quote.pdf', 20, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $quotation = $pr->quotations()->sole();
        $this->assertNotEmpty($quotation->documents);
        $this->assertSame('sourcing', $pr->fresh()->status);
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.document', $quotation))->assertOk();
        $this->actingAs($this->staff())->get(route('admin.procurement.quotations.document', $quotation))->assertForbidden();
    }

    public function test_form_weights_must_total_100(): void
    {
        $pr = $this->request();

        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.save', $pr), [
            'title' => 'Evaluation', 'criteria' => [['name' => 'A', 'weight' => 50], ['name' => 'B', 'weight' => 30]],
        ])->assertSessionHasErrors();
        $this->assertNull($pr->evaluation()->first());

        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.save', $pr), [
            'title' => 'Evaluation', 'criteria' => $this->criteria(),
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $pr->evaluation()->first()->criteria()->count());
    }

    public function test_evaluators_sign_and_the_report_is_ready_once_all_have_signed(): void
    {
        Storage::fake('local');
        $pr = $this->request();
        $quote = $this->quote($pr, $this->supplier('Cheap Ltd'), 900000);
        [$a, $b] = [$this->staff(), $this->staff()];
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.save', $pr), ['title' => 'Laptops', 'criteria' => $this->criteria()]);
        $this->post(route('admin.procurement.evaluations.invite', $pr), ['user_ids' => [$a->id, $b->id]]);
        $evaluation = $pr->fresh()->evaluation;
        [$sheetA, $sheetB] = [$evaluation->evaluators()->where('user_id', $a->id)->sole(), $evaluation->evaluators()->where('user_id', $b->id)->sole()];
        $answers = ['action' => 'submit', 'scores' => [$quote->id => $evaluation->criteria->mapWithKeys(fn ($c) => [$c->id => 80])->all()], 'recommended_quotation_id' => $quote->id, 'no_conflict_declared' => 1];
        $ready = fn (User $u) => UserNotification::where('user_id', $u->id)->where('type', 'procurement_evaluation_report')->count();

        // No signature, no saved signature to fall back on, no consent: nothing is submitted.
        $this->actingAs($a)->get(route('staff.evaluations.show', $sheetA))->assertOk()->assertSee('data-sig-form', false);
        $this->post(route('staff.evaluations.save', $sheetA), $answers + ['signature_consent' => 1])->assertSessionHasErrors('signature');
        $this->post(route('staff.evaluations.save', $sheetA), $answers + ['signature_consent' => 1, 'signature_source' => 'saved'])->assertSessionHasErrors('signature');
        $this->post(route('staff.evaluations.save', $sheetA), $answers + ['signature_consent' => null] + $this->signature())->assertSessionHasErrors('signature_consent');
        $this->assertNull($sheetA->fresh()->submitted_at);

        $this->post(route('staff.evaluations.save', $sheetA), $answers + $this->signature() + ['remember_signature' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($sheetA->fresh()->hasSigned());
        $this->assertNull($evaluation->fresh()->report_ready_at);
        $this->get(route('staff.evaluations.report', $sheetA))->assertForbidden();
        $this->get(route('staff.evaluations.show', $sheetA))->assertOk()->assertSee($sheetA->fresh()->signatureImage(), false);

        // The signature was kept on the profile; changing it later does not change this evaluation.
        $signatures = app(\App\Services\SignatureRequestService::class);
        $this->assertNotNull($signatures->savedSignature($a));
        $before = $sheetA->fresh()->signatureImage();
        $image = imagecreatetruecolor(60, 30);
        ob_start();
        imagepng($image);
        $other = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
        $signatures->storeSavedSignature($a, $other);
        $this->assertSame($before, $sheetA->fresh()->signatureImage());

        // The second evaluator signs with a saved signature; that completes the report.
        $signatures->storeSavedSignature($b, $other);
        $this->actingAs($b)->post(route('staff.evaluations.save', $sheetB), $answers + ['signature_source' => 'saved', 'signature_consent' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($evaluation->fresh()->report_ready_at);
        $this->assertSame([1, 1, 1], [$ready($this->officer), $ready($a), $ready($b)]);

        $html = view('admin.procurement.evaluation-report-pdf', app(\App\Services\Procurement\EvaluationReport::class)->data($pr->fresh()))->render();
        $this->assertStringContainsString($before, $html);
        $this->assertStringContainsString($sheetB->fresh()->signatureImage(), $html);
        $this->assertStringStartsWith('%PDF', $this->get(route('staff.evaluations.report', $sheetB))->assertOk()->getContent());
        $this->get(route('staff.evaluations.report', $sheetA))->assertForbidden();

        // Closing afterwards does not announce it again.
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.close', $pr));
        $this->assertSame(1, $ready($this->officer));
    }

    public function test_scores_submitted_before_signatures_existed_can_be_signed(): void
    {
        Storage::fake('local');
        $pr = $this->request();
        $this->quote($pr, $this->supplier('Cheap Ltd'), 900000);
        $evaluation = ProcurementEvaluation::create(['purchase_request_id' => $pr->id, 'title' => 'Old', 'status' => 'closed', 'created_by' => $this->officer->id]);
        $sheet = $evaluation->evaluators()->create(['user_id' => $this->staff()->id, 'invited_at' => now(), 'submitted_at' => now()]);

        $this->actingAs($this->staff())->post(route('staff.evaluations.sign', $sheet), $this->signature())->assertForbidden();
        $this->actingAs($sheet->user)->get(route('staff.evaluations.show', $sheet))->assertOk()->assertSee('Sign your score sheet');
        $this->post(route('staff.evaluations.sign', $sheet), $this->signature())->assertSessionHas('success');
        $this->assertTrue($sheet->fresh()->hasSigned());
        $this->assertNotNull($evaluation->fresh()->report_ready_at);
        $this->post(route('staff.evaluations.sign', $sheet), $this->signature())->assertSessionHas('error');
    }

    public function test_full_flow_from_invitation_to_report(): void
    {
        Storage::fake('local');
        $pr = $this->request();
        $cheap = $this->quote($pr, $this->supplier('Cheap Ltd'), 900000);
        $strong = $this->quote($pr, $this->supplier('Strong Ltd'), 1100000);
        $evaluatorA = $this->staff();
        $evaluatorB = $this->staff();
        $outsider = $this->staff();

        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.save', $pr), ['title' => 'Laptop evaluation', 'criteria' => $this->criteria()]);
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.invite', $pr), ['user_ids' => [$evaluatorA->id, $evaluatorB->id]])
            ->assertSessionHasNoErrors();

        $evaluation = ProcurementEvaluation::where('purchase_request_id', $pr->id)->sole();
        $this->assertSame('open', $evaluation->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $evaluatorA->id]);

        // Form and quotations are locked once evaluators are invited.
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.save', $pr), ['title' => 'x', 'criteria' => $this->criteria()])->assertSessionHas('error');
        $this->actingAs($this->officer)->delete(route('admin.procurement.quotations.destroy', $cheap))->assertSessionHas('error');
        $this->assertNotNull($cheap->fresh());

        [$technical, $price] = $evaluation->criteria->sortBy('position')->values()->all();
        $sheetA = ProcurementEvaluator::where('user_id', $evaluatorA->id)->sole();
        $sheetB = ProcurementEvaluator::where('user_id', $evaluatorB->id)->sole();

        // Only the invited evaluator can open a score sheet; they see it in My Evaluations.
        $this->actingAs($outsider)->get(route('staff.evaluations.show', $sheetA))->assertForbidden();
        $this->actingAs($evaluatorA)->get(route('staff.evaluations.index'))->assertOk()->assertSee('Laptop evaluation');
        $this->actingAs($evaluatorA)->get(route('staff.evaluations.show', $sheetA))->assertOk()->assertSee('Cheap Ltd')->assertSee('Technical compliance');

        $scores = fn ($techCheap, $priceCheap, $techStrong, $priceStrong) => [
            $cheap->id => [$technical->id => $techCheap, $price->id => $priceCheap],
            $strong->id => [$technical->id => $techStrong, $price->id => $priceStrong],
        ];

        // Submitting needs every score, a recommendation and the conflict declaration.
        $this->actingAs($evaluatorA)->post(route('staff.evaluations.save', $sheetA), ['action' => 'submit', 'scores' => $scores(50, 90, null, 60), 'recommended_quotation_id' => $strong->id, 'no_conflict_declared' => 1] + $this->signature())
            ->assertSessionHasErrors();
        $this->actingAs($evaluatorA)->post(route('staff.evaluations.save', $sheetA), ['action' => 'submit', 'scores' => $scores(50, 90, 90, 60), 'recommended_quotation_id' => $strong->id])
            ->assertSessionHasErrors();
        $this->assertNull($sheetA->fresh()->submitted_at);

        // Drafts save partial work.
        $this->actingAs($evaluatorB)->post(route('staff.evaluations.save', $sheetB), ['action' => 'draft', 'scores' => $scores(70, null, null, null)])->assertSessionHasNoErrors();
        $this->assertNull($sheetB->fresh()->submitted_at);

        $this->actingAs($evaluatorA)->post(route('staff.evaluations.save', $sheetA), ['action' => 'submit', 'scores' => $scores(50, 90, 90, 60), 'recommended_quotation_id' => $strong->id, 'no_conflict_declared' => 1] + $this->signature())
            ->assertSessionHasNoErrors();
        $this->assertNotNull($sheetA->fresh()->submitted_at);

        // Submitted sheets are locked.
        $this->actingAs($evaluatorA)->post(route('staff.evaluations.save', $sheetA), ['action' => 'submit', 'scores' => $scores(100, 100, 0, 0), 'recommended_quotation_id' => $cheap->id, 'no_conflict_declared' => 1] + $this->signature());
        $this->assertEquals(90, $sheetA->scores()->where('quotation_id', $strong->id)->where('procurement_evaluation_criterion_id', $technical->id)->value('score'));

        // A purchase order cannot be raised before the award.
        $this->actingAs($this->officer)->post(route('admin.procurement.purchase-orders.store'), ['purchase_request_id' => $pr->id, 'supplier_id' => $strong->supplier_id, 'order_date' => now()->toDateString(), 'currency' => 'UGX']);
        $this->assertSame(0, PurchaseOrder::count());

        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.close', $pr))->assertSessionHasNoErrors();
        $this->assertSame('closed', $evaluation->fresh()->status);

        // Late submissions are refused once closed.
        $this->actingAs($evaluatorB)->post(route('staff.evaluations.save', $sheetB), ['action' => 'submit', 'scores' => $scores(70, 70, 70, 70), 'recommended_quotation_id' => $cheap->id, 'no_conflict_declared' => 1] + $this->signature());
        $this->assertNull($sheetB->fresh()->submitted_at);

        // Strong: 90*0.6 + 60*0.4 = 78 beats Cheap: 50*0.6 + 90*0.4 = 66.
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSeeInOrder(['Strong Ltd', '78', 'Cheap Ltd', '66']);

        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), ['quotation_id' => $strong->id])->assertSessionHasErrors('award_justification');
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), ['quotation_id' => $strong->id, 'award_justification' => 'Highest weighted score.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('awarded', $evaluation->fresh()->status);
        $this->assertSame('selected', $strong->fresh()->status);
        $this->assertSame('not_selected', $cheap->fresh()->status);

        // The order must go to the awarded supplier, at the quoted price.
        $this->actingAs($this->officer)->post(route('admin.procurement.purchase-orders.store'), ['purchase_request_id' => $pr->id, 'supplier_id' => $cheap->supplier_id, 'order_date' => now()->toDateString(), 'currency' => 'UGX']);
        $this->assertSame(0, PurchaseOrder::count());
        $this->actingAs($this->officer)->post(route('admin.procurement.purchase-orders.store'), ['purchase_request_id' => $pr->id, 'supplier_id' => $strong->supplier_id, 'order_date' => now()->toDateString(), 'currency' => 'UGX']);
        $this->assertEquals(1100000, PurchaseOrder::sole()->total_amount);

        $this->actingAs($this->officer)->get(route('admin.procurement.report', $pr))->assertOk()
            ->assertSee('Procurement process report')->assertSee('Highest weighted score.')->assertSee(PurchaseOrder::sole()->po_number);
        $pdf = $this->actingAs($this->officer)->get(route('admin.procurement.report', [$pr, 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_an_administrator_can_approve_a_request_at_any_open_stage(): void
    {
        $admin = $this->staff('administrator');
        $final = ['approval_stage' => 'final', 'decision' => 'approved'];
        $pr = $this->request();

        // A draft needs submitting first, except for an administrator.
        $pr->update(['status' => 'draft']);
        $this->actingAs($this->officer)->post(route('admin.procurement.requests.approve', $pr), $final)->assertSessionHas('error');
        $this->actingAs($this->officer)->get(route('admin.procurement.requests.index'))->assertOk()->assertDontSee('approvePR'.$pr->id);
        $this->actingAs($admin)->get(route('admin.procurement.requests.index'))->assertOk()->assertSee('approvePR'.$pr->id);
        $this->actingAs($admin)->post(route('admin.procurement.requests.approve', $pr), $final)->assertSessionHas('success');
        $this->assertSame('approved', $pr->fresh()->status);
        $this->assertDatabaseHas('purchase_request_approvals', ['purchase_request_id' => $pr->id, 'user_id' => $admin->id, 'approval_stage' => 'final']);

        // Sourcing that began without a final approval: recorded once, without moving the request back.
        $pr->approvals()->delete();
        $pr->update(['status' => 'sourcing']);
        $this->actingAs($admin)->post(route('admin.procurement.requests.approve', $pr), $final)->assertSessionHas('success');
        $this->assertSame('sourcing', $pr->fresh()->status);
        $this->actingAs($admin)->post(route('admin.procurement.requests.approve', $pr), $final)->assertSessionHas('error');

        // An ordered request can no longer be rejected.
        $pr->update(['status' => 'ordered']);
        $this->actingAs($admin)->post(route('admin.procurement.requests.approve', $pr), ['approval_stage' => 'final', 'decision' => 'rejected'])->assertSessionHas('error');
        $this->assertSame('ordered', $pr->fresh()->status);
    }

    public function test_an_administrator_can_award_while_the_committee_is_scoring(): void
    {
        $admin = $this->staff('administrator');
        $pr = $this->request();
        $quote = $this->quote($pr, $this->supplier('Solo Ltd'), 900000);
        ProcurementEvaluation::create(['purchase_request_id' => $pr->id, 'title' => 'Evaluation', 'status' => 'open', 'created_by' => $this->officer->id])->evaluators()->create(['user_id' => $this->staff()->id, 'invited_at' => now()]);
        $award = ['quotation_id' => $quote->id, 'award_justification' => 'Urgent need.'];

        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertDontSee('award-quotation')->assertSee('Close the evaluation in step 4');
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), $award)->assertSessionHas('error');
        $this->actingAs($admin)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('award-quotation');
        $this->actingAs($admin)->post(route('admin.procurement.evaluations.award', $pr), $award)->assertSessionHas('success');
        $this->assertSame('awarded', $pr->evaluation()->sole()->status);
        $this->assertDatabaseHas('audit_logs', ['module' => 'procurement_evaluations', 'action' => 'awarded_before_evaluation_closed', 'user_id' => $admin->id]);
    }

    public function test_the_officer_can_award_without_committee_scoring(): void
    {
        // No evaluation at all, a form nobody was invited to, and a committee that never scored.
        foreach ([null, 'draft', 'open'] as $n => $status) {
            $pr = $this->request('PR-SKIP-'.$n);
            $quote = $this->quote($pr, $this->supplier('Supplier '.$n), 900000);
            if ($status) {
                $evaluation = ProcurementEvaluation::create(['purchase_request_id' => $pr->id, 'title' => 'Evaluation', 'status' => $status, 'created_by' => $this->officer->id]);
            }
            if ($status === 'open') {
                $evaluation->evaluators()->create(['user_id' => $this->staff()->id, 'invited_at' => now()]);
                $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.close', $pr))->assertSessionHas('success');
            }
            $award = ['quotation_id' => $quote->id, 'award_justification' => 'Only supplier in stock.'];

            $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('5. Award / contract')->assertSee('award-quotation');
            $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), ['quotation_id' => $quote->id])->assertSessionHasErrors('award_justification');
            $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), $award)->assertSessionHas('success');
            $this->assertSame('awarded', $pr->evaluation()->sole()->status);

            $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('Raise purchase order')->assertSee('Only supplier in stock.');
            $this->actingAs($this->officer)->get(route('admin.procurement.report', $pr))->assertOk()->assertSee('Only supplier in stock.');
            $this->assertStringStartsWith('%PDF', $this->actingAs($this->officer)->get(route('admin.procurement.evaluations.report', $pr))->assertOk()->getContent());

            $this->actingAs($this->officer)->post(route('admin.procurement.purchase-orders.store'), ['purchase_request_id' => $pr->id, 'supplier_id' => $quote->supplier_id, 'order_date' => now()->toDateString(), 'currency' => 'UGX']);
            $this->assertEquals(900000, $pr->purchaseOrders()->sole()->total_amount);
            $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), $award)->assertSessionHas('error');
        }
        $this->assertSame(3, \App\Models\AuditLog::where('action', 'awarded_without_scoring')->count());
    }

    public function test_the_officer_requests_quotations_from_suppliers_by_email(): void
    {
        $pr = $this->request();
        $one = $this->supplier('One Ltd');
        $one->update(['email' => 'one@supplier.test']);
        $two = $this->supplier('Two Ltd');
        $url = route('admin.procurement.quotations.request', $pr);
        $data = ['supplier_ids' => [$one->id, $two->id], 'due_date' => now()->addWeek()->toDateString(), 'message' => 'Deliver to Bukoto.'];

        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('requestQuotationsModal');
        $this->actingAs($this->officer)->post($url, ['supplier_ids' => [$this->supplier('Pending Ltd', 'pending')->id]] + $data)->assertSessionHasErrors();
        $this->actingAs($this->officer)->post($url, $data)->assertSessionHasErrors(['emails' => 'Enter an email address for Two Ltd.']);
        $this->assertSame(0, $pr->quotationRequests()->count());

        $this->actingAs($this->officer)->post($url, $data + ['emails' => [$two->id => 'two@supplier.test']])->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertSame(['one@supplier.test', 'two@supplier.test'], $pr->quotationRequests()->orderBy('sent_to')->pluck('sent_to')->all());
        $this->assertSame('sourcing', $pr->fresh()->status);

        // One separate email each, with the PDF, replies to the officer, and no estimate.
        $sent = collect(\Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages())->map->getOriginalMessage()
            ->filter(fn ($m) => str_contains($m->getSubject(), 'Request for quotation'))->values();
        $this->assertCount(2, $sent);
        foreach ($sent as $message) {
            $this->assertCount(1, $message->getTo());
            $this->assertSame($this->officer->email, $message->getReplyTo()[0]->getAddress());
            $this->assertStringStartsWith('%PDF', $message->getAttachments()[0]->getBody());
            $this->assertStringContainsString('Deliver to Bukoto.', $message->getHtmlBody());
        }
        $rfq = view('admin.procurement.quotations.rfq-pdf', ['request' => $pr, 'supplier' => $one, 'due' => now(), 'message' => null, 'by' => $this->officer])->render();
        $this->assertStringContainsString('Laptop', $rfq);
        $this->assertStringNotContainsString('500,000', $rfq);
        $this->assertStringNotContainsString('1,000,000', $rfq);

        // Asking again updates the same row; the page and reports show who replied.
        $this->actingAs($this->officer)->post($url, ['supplier_ids' => [$one->id]] + $data)->assertSessionHas('success');
        $this->assertSame(2, $pr->quotationRequests()->count());
        $this->quote($pr, $one, 900000);
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSeeInOrder(['One Ltd', 'Quotation recorded', 'Two Ltd', 'Waiting']);
        $this->actingAs($this->officer)->get(route('admin.procurement.report', $pr))->assertOk()->assertSee('Suppliers asked to quote');
    }

    public function test_quotation_requests_can_be_cancelled_and_deleted(): void
    {
        $pr = $this->request();
        $ask = function (Supplier $s) use ($pr) {
            $this->actingAs($this->officer)->post(route('admin.procurement.quotations.request', $pr), ['supplier_ids' => [$s->id], 'emails' => [$s->id => 'sales@supplier.test'], 'due_date' => now()->addWeek()->toDateString()])->assertSessionHas('success');

            return $pr->quotationRequests()->where('supplier_id', $s->id)->sole();
        };
        $cancel = fn ($rfq, $data = []) => $this->actingAs($this->officer)->post(route('admin.procurement.quotations.request.cancel', $rfq), $data);
        $page = fn () => $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk();
        $good = $this->supplier('Good Ltd');
        $rfq = $ask($good);

        foreach (['accountant', 'finance'] as $role) {
            $user = $this->staff($role);
            $this->actingAs($user)->post(route('admin.procurement.quotations.request.cancel', $rfq))->assertForbidden();
            $this->actingAs($user)->delete(route('admin.procurement.quotations.request.destroy', $rfq))->assertForbidden();
        }

        $sent = fn () => app('mailer')->getSymfonyTransport()->messages()->count();
        $before = $sent();
        $page()->assertSee('cancelRfq'.$rfq->id);
        $cancel($rfq, ['cancel_reason' => 'Budget was cut', 'notify' => 1])->assertSessionHas('success');
        $this->assertSame($before + 1, $sent());
        $this->assertSame('Cancelled: request for quotation PR-TEST-0001 from '.config('organisation.name'), app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getSubject());
        $this->assertSame($this->officer->id, (int) $rfq->fresh()->cancelled_by);
        $page()->assertSee('Budget was cut')->assertDontSee('cancelRfq'.$rfq->id);
        $this->actingAs($this->officer)->get(route('admin.procurement.report', $pr))->assertOk()->assertSee('Request cancelled');
        $cancel($rfq)->assertSessionHas('error');

        // Asking again reopens it; cancelling without the box ticked sends nothing.
        $this->assertFalse($ask($good)->isCancelled());
        $before = $sent();
        $cancel($rfq)->assertSessionHas('success');
        $this->assertSame($before, $sent());

        // Administrators can delete, whatever their role grants.
        $this->actingAs($this->staff('administrator'))->delete(route('admin.procurement.quotations.request.destroy', $rfq))->assertSessionHas('success');
        $this->assertModelMissing($rfq);

        // A supplier that has quoted keeps its request, and so does everyone once awarded.
        $answered = $ask($good);
        $silent = $ask($this->supplier('Silent Ltd'));
        $quote = $this->quote($pr, $good, 900000);
        $cancel($answered)->assertSessionHas('error');
        $this->actingAs($this->officer)->delete(route('admin.procurement.quotations.request.destroy', $answered))->assertSessionHas('error');
        $this->award($pr, $quote);
        $this->actingAs($this->officer)->delete(route('admin.procurement.quotations.request.destroy', $silent))->assertSessionHas('error');
        $this->assertModelExists($silent);
    }

    public function test_our_own_rfq_can_be_attached_to_the_request(): void
    {
        Storage::fake('local');
        $pr = $this->request();
        [$a, $b] = [$this->supplier('A Ltd'), $this->supplier('B Ltd')];
        $pdf = fn ($name, $kb = 20) => UploadedFile::fake()->create($name, $kb, 'application/pdf');
        $ask = fn (array $suppliers, array $extra = []) => $this->actingAs($this->officer)->post(route('admin.procurement.quotations.request', $pr), $extra + ['supplier_ids' => array_column($suppliers, 'id'), 'emails' => collect($suppliers)->mapWithKeys(fn ($s) => [$s->id => 'sales@supplier.test'])->all(), 'due_date' => now()->addWeek()->toDateString(), 'with_form' => '1']);
        $attached = fn () => array_map(fn ($part) => $part->getFilename(), app('mailer')->getSymfonyTransport()->messages()->filter(fn ($m) => str_starts_with($m->getOriginalMessage()->getSubject(), "Request for quotation"))->last()->getOriginalMessage()->getAttachments());
        $stored = fn () => count(Storage::disk('local')->allFiles('procurement/rfqs'));

        $ask([$a], ['rfq_files' => [UploadedFile::fake()->create('bad.exe', 5)]])->assertSessionHasErrors('rfq_files.0');
        $ask([$a], ['rfq_files' => [$pdf('1.pdf', 9000), $pdf('2.pdf', 9000)]])->assertSessionHasErrors('rfq_files');
        $this->assertSame(0, $stored());

        // Both suppliers get the files, which are stored once.
        $ask([$a, $b], ['rfq_files' => [$pdf('Our RFQ.pdf'), $pdf('Drawings.pdf')]])->assertSessionHas('success');
        $this->assertSame(['RFQ-PR-TEST-0001.pdf', 'Our RFQ.pdf', 'Drawings.pdf'], $attached());
        $this->assertSame(2, $stored());
        [$toA, $toB] = $pr->quotationRequests()->orderBy('supplier_id')->get()->all();
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('Drawings.pdf');
        $url = route('admin.procurement.quotations.request.document', [$toB, 0]);
        $this->actingAs($this->officer)->get($url)->assertOk()->assertDownload('Our RFQ.pdf');
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.request.document', [$toB, 5]))->assertNotFound();
        $this->actingAs($this->staff())->get($url)->assertForbidden();

        // Deleting one request keeps the files the other still uses.
        $this->actingAs($this->officer)->delete(route('admin.procurement.quotations.request.destroy', $toA))->assertSessionHas('success');
        $this->assertSame(2, $stored());

        // Our RFQ alone replaces the earlier files; with no file the form always goes.
        $ask([$b], ['rfq_files' => [$pdf('New.pdf')], 'with_form' => '0'])->assertSessionHas('success');
        $this->assertSame(['New.pdf'], $attached());
        $this->assertSame(1, $stored());
        $ask([$b], ['with_form' => '0'])->assertSessionHas('success');
        $this->assertSame(['RFQ-PR-TEST-0001.pdf'], $attached());
        $this->assertSame(0, $stored());

        // Nothing is kept when no email goes out.
        config(['mail.default' => 'log']);
        $ask([$a], ['rfq_files' => [$pdf('Lost.pdf')]])->assertSessionHas('error');
        $this->assertSame(0, $stored());
    }

    public function test_a_quotation_carries_several_documents(): void
    {
        Storage::fake('local');
        $pr = $this->request();
        $supplier = $this->supplier('Files Ltd');
        $store = fn (array $files) => $this->actingAs($this->officer)->post(route('admin.procurement.quotations.store', $pr), ['supplier_id' => $supplier->id, 'subtotal' => 10, 'total_amount' => 10, 'currency' => 'UGX', 'documents' => $files]);
        $pdf = fn ($name) => UploadedFile::fake()->create($name, 20, 'application/pdf');

        $store([$pdf('ok.pdf'), UploadedFile::fake()->create('bad.exe', 5)])->assertSessionHasErrors('documents.1');
        $store(array_map(fn ($i) => $pdf("$i.pdf"), range(1, 11)))->assertSessionHasErrors('documents');
        $store([$pdf('Prices.pdf'), $pdf('Warranty.pdf')])->assertSessionHasNoErrors();

        $quote = $pr->quotations()->sole();
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('Prices.pdf')->assertSee('Warranty.pdf');
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.document', [$quote, 1]))->assertOk()->assertDownload('files-ltd-Warranty.pdf');
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.document', [$quote, 2]))->assertNotFound();

        // Quotations saved before this change have one document_path.
        Storage::disk('local')->put('old.pdf', 'x');
        $old = $this->quote($pr, $this->supplier('Old Ltd'), 5);
        $old->update(['document_path' => 'old.pdf']);
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.document', $old))->assertOk()->assertDownload('old-ltd-Quotation.pdf');

        $this->actingAs($this->officer)->delete(route('admin.procurement.quotations.destroy', $quote))->assertSessionHas('success');
        foreach ($quote->files() as $file) {
            Storage::disk('local')->assertMissing($file['path']);
        }
    }

    public function test_the_quotation_windows_open_and_say_what_is_missing(): void
    {
        $pr = $this->request();
        $page = fn () => $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk();
        $this->supplier('Pending Ltd', 'pending');

        // No pre-qualified supplier: the buttons still work and the windows explain what to do.
        $html = $page()->assertSeeInOrder(['1. Request quotations', '2. Quotations received', '3. Evaluation form', '4. Committee scoring'])
            ->assertSee('No supplier is pre-qualified yet')->assertDontSee('Send requests')->getContent();
        foreach (['requestQuotationsModal', 'addQuotationModal'] as $modal) {
            $this->assertMatchesRegularExpression('/<button[^>]*data-modal-open="'.$modal.'"[^>]*>/', $html);
            $this->assertDoesNotMatchRegularExpression('/<button[^>]*data-modal-open="'.$modal.'"[^>]*disabled/', $html);
            $this->assertStringContainsString('id="'.$modal.'"', $html);
        }

        $good = $this->supplier('Good Ltd');
        $good->update(['email' => 'good@supplier.test']);
        $bad = $this->supplier('Bad Email Ltd');
        $bad->update(['email' => 'not-an-email']);
        $page()->assertSee('Send requests')->assertDontSee('No supplier is pre-qualified yet');

        // Mistakes bring the same window back with the message and what was typed.
        $url = route('admin.procurement.quotations.request', $pr);
        $sourcing = route('admin.procurement.quotations.index', $pr);
        $data = ['_form' => 'request', 'due_date' => now()->addWeek()->toDateString(), 'emails' => [$good->id => 'good@supplier.test', $bad->id => 'not-an-email']];
        $this->actingAs($this->officer)->from($sourcing)->followingRedirects()->post($url, $data)->assertSee('Choose at least one supplier.')->assertSee('id="requestQuotationsModal" aria-hidden="true"  data-modal-autoopen', false);
        $this->actingAs($this->officer)->from($sourcing)->followingRedirects()->post(route('admin.procurement.quotations.store', $pr), ['_form' => 'quotation', 'supplier_id' => $good->id, 'quotation_number' => 'Q-55', 'subtotal' => 5, 'currency' => 'UGX'])
            ->assertSee('id="addQuotationModal" aria-hidden="true"  data-modal-autoopen', false)->assertSee('Q-55');

        // A bad address saved for a supplier that was not chosen does not block the others.
        $this->actingAs($this->officer)->post($url, $data + ['supplier_ids' => [$good->id]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($this->officer)->post($url, $data + ['supplier_ids' => [$bad->id]])->assertSessionHasErrors();

        $pr->update(['status' => 'submitted']);
        $page()->assertSee('This purchase request is not approved yet')->assertDontSee('Send requests');
    }

    public function test_quotation_requests_need_approval_permission_and_a_working_mailer(): void
    {
        $pr = $this->request();
        $supplier = $this->supplier('One Ltd');
        $url = route('admin.procurement.quotations.request', $pr);
        $data = ['supplier_ids' => [$supplier->id], 'emails' => [$supplier->id => 'one@supplier.test'], 'due_date' => now()->addWeek()->toDateString()];

        $this->actingAs($this->staff('finance'))->post($url, $data)->assertForbidden();
        $this->actingAs($this->staff())->get(route('admin.procurement.evaluations.report', $pr))->assertForbidden();

        $pr->update(['status' => 'submitted']);
        $this->actingAs($this->officer)->post($url, $data)->assertSessionHas('error');

        $pr->update(['status' => 'approved']);
        config(['mail.default' => 'log']);
        $this->actingAs($this->officer)->post($url, $data)->assertSessionHas('error')->assertSessionMissing('success');
        $this->assertSame(0, $pr->quotationRequests()->count());
        $this->assertSame('approved', $pr->fresh()->status);

        // No quotations yet, so there is nothing to report on.
        $this->actingAs($this->officer)->get(route('admin.procurement.evaluations.report', $pr))->assertSessionHas('error');
    }

    private function award(PurchaseRequest $pr, Quotation $quote): void
    {
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), ['quotation_id' => $quote->id, 'award_justification' => 'Best price.'])->assertSessionHas('success');
    }

    public function test_a_contract_is_prepared_sent_signed_and_locked(): void
    {
        Storage::fake('local');
        $pr = $this->request();
        $quote = $this->quote($pr, $this->supplier('Strong Ltd'), 900000);
        $other = $this->quote($pr, $this->supplier('Other Ltd'), 950000);
        $save = route('admin.procurement.contracts.save', $pr);
        $data = ['contract_date' => now()->toDateString(), 'delivery_date' => now()->addWeeks(2)->toDateString(), 'delivery_place' => 'Bukoto office', 'payment_terms' => 'Within 30 days.', 'terms' => "First clause.\n\nSecond clause.", 'signatory_name' => 'Dora Director', 'signatory_title' => 'Executive Director'];

        $this->actingAs($this->officer)->post($save, $data)->assertSessionHas('error');
        $this->award($pr, $quote);
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('Prepare contract')->assertSee('laws of Uganda');
        $this->actingAs($this->staff('accountant'))->post($save, $data)->assertForbidden();
        $this->actingAs($this->officer)->post($save, ['delivery_date' => now()->subDay()->toDateString()] + $data)->assertSessionHasErrors('delivery_date');
        $this->actingAs($this->officer)->post($save, $data)->assertSessionHas('success');

        $contract = $pr->contract()->sole();
        $this->assertStringStartsWith('CON-', $contract->contract_number);
        $this->assertSame(['First clause.', 'Second clause.'], $contract->clauses());
        $html = view('admin.procurement.contract-pdf', compact('contract'))->render();
        foreach (['Strong Ltd', 'Laptop', 'UGX 900,000.00', 'Bukoto office', 'Second clause.', 'Dora Director'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('500,000', $html);
        $this->assertStringStartsWith('%PDF', $this->actingAs($this->officer)->get(route('admin.procurement.contracts.pdf', $contract))->assertOk()->getContent());

        // Emailed for signing; changing the text afterwards means sending it again.
        $send = route('admin.procurement.contracts.send', $contract);
        $this->actingAs($this->officer)->post($send, ['supplier_email' => 'sales@strong.test'])->assertSessionHas('success');
        $this->assertSame('sales@strong.test', $contract->fresh()->sent_to);
        $this->actingAs($this->officer)->post($save, $data)->assertSessionHas('success');
        $this->assertNull($contract->fresh()->sent_at);
        config(['mail.default' => 'log']);
        $this->actingAs($this->officer)->post($send, ['supplier_email' => 'sales@strong.test'])->assertSessionHas('error');
        $this->assertNull($contract->fresh()->sent_at);

        // Moving the award withdraws an unsigned contract.
        $this->award($pr, $other);
        $this->assertNull($pr->contract()->first());
        $this->actingAs($this->officer)->post($save, $data);
        $contract = $pr->contract()->sole();
        $this->assertSame($other->id, (int) $contract->quotation_id);

        // The signed copy locks the contract and the award.
        $this->actingAs($this->officer)->post(route('admin.procurement.contracts.signed', $contract), ['signed_on' => now()->toDateString(), 'signed_document' => UploadedFile::fake()->create('signed.pdf', 20, 'application/pdf')])->assertSessionHas('success');
        $this->assertTrue($contract->fresh()->isSigned());
        $this->actingAs($this->officer)->get(route('admin.procurement.contracts.signed-copy', $contract))->assertOk();
        $this->actingAs($this->staff())->get(route('admin.procurement.contracts.signed-copy', $contract))->assertForbidden();
        $this->actingAs($this->officer)->post($save, $data)->assertSessionHas('error');
        $this->actingAs($this->officer)->post(route('admin.procurement.evaluations.award', $pr), ['quotation_id' => $quote->id, 'award_justification' => 'x'])->assertSessionHas('error');
        $this->actingAs($this->officer)->get(route('admin.procurement.quotations.index', $pr))->assertOk()->assertSee('Signed copy')->assertDontSee('Save contract');
        $this->actingAs($this->officer)->get(route('admin.procurement.report', $pr))->assertOk()->assertSee($contract->contract_number);
    }

    private function order(string $number, array $attributes = []): PurchaseOrder
    {
        $pr = $this->request('PR-'.$number);
        $pr->update(['status' => 'ordered']);
        $order = PurchaseOrder::create($attributes + ['po_number' => $number, 'purchase_request_id' => $pr->id, 'supplier_id' => $this->supplier('Supplier '.$number)->id, 'order_date' => now(), 'subtotal' => 1000, 'total_amount' => 1000, 'currency' => 'UGX', 'status' => 'issued']);
        $order->items()->create(['item_name' => 'Laptop', 'quantity' => 2, 'unit_price' => 500, 'line_total' => 1000]);

        return $order;
    }

    public function test_an_order_is_delivered_only_when_everything_is_accepted(): void
    {
        $order = $this->order('PO-A');
        $item = $order->items()->sole();
        $receive = fn ($quantity) => $this->actingAs($this->officer)->post(route('admin.procurement.receipts.store', $order), ['received_date' => now()->toDateString(), 'items' => [['purchase_order_item_id' => $item->id, 'quantity_received' => $quantity, 'quantity_accepted' => $quantity]]]);

        $receive(1)->assertSessionHas('success');
        $this->assertSame('partially_received', $order->fresh()->status);
        $this->assertSame('partial', $order->fresh()->deliveryStatus());
        $this->assertSame('ordered', $order->purchaseRequest->fresh()->status);
        $this->actingAs($this->officer)->get(route('admin.procurement.purchase-orders.index'))->assertOk()->assertSee('1 accepted before')->assertSee('receivePO'.$order->id);

        $this->travel(5)->seconds();
        $receive(1)->assertSessionHas('success');
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame('received', $order->purchaseRequest->fresh()->status);
        $receive(1)->assertSessionHas('error');
    }

    public function test_the_procurement_dashboard_shows_orders_delivery_payment_and_concept_notes(): void
    {
        $paid = $this->order('PO-PAID', ['status' => 'received']);
        $late = $this->order('PO-LATE', ['expected_delivery_date' => now()->subDays(3)]);
        $part = $this->order('PO-PART', ['status' => 'partially_received']);
        $this->order('PO-GONE', ['status' => 'cancelled']);
        $this->order('PO-USD', ['currency' => 'USD', 'total_amount' => 300]);
        $voucher = fn ($order, $status, $amount) => \App\Models\PaymentVoucher::create(['voucher_number' => 'PV-'.$order->po_number.$status, 'payee_name' => 'x', 'description' => 'x', 'amount' => $amount, 'currency' => 'UGX', 'voucher_date' => now(), 'status' => $status, 'purchase_order_id' => $order->id, 'prepared_by' => $this->officer->id]);
        $voucher($paid, 'paid', 1000);
        $voucher($late, 'cancelled', 1000);
        $voucher($late, 'approved', 1000);
        $voucher($part, 'paid', 400);
        foreach (['approved' => 'Western field visit', 'submitted' => 'Unapproved idea'] as $status => $title) {
            \App\Models\ConceptNote::create(['reference_number' => 'CN-'.$status, 'title' => $title, 'author_user_id' => $this->officer->id, 'status' => $status, 'total_amount' => 5000, 'reviewed_at' => now(), 'sections' => []]);
        }

        $page = $this->actingAs($this->officer)->get(route('admin.procurement.dashboard'))->assertOk()
            ->assertSee('Western field visit')->assertDontSee('Unapproved idea')
            ->assertSeeInOrder(['Purchase orders', 'Purchase order value', 'Delivery status', '1 of 4 delivered', 'Payment status', '1 of 4 paid'])->assertDontSee('Still to pay');
        $this->assertSame(4, $page->viewData('orderCount'));
        $this->assertEquals(['UGX' => 3000, 'USD' => 300], $page->viewData('orderValue'));
        $this->assertEquals(['delivered' => 1, 'overdue' => 1, 'partial' => 1, 'awaiting' => 1], $page->viewData('deliveryCounts')->all());
        $this->assertEquals(['paid' => 1, 'approved' => 1, 'part_paid' => 1, 'none' => 1], $page->viewData('paymentCounts')->all());

        $this->actingAs($this->officer)->get(route('admin.procurement.dashboard', ['delivery' => 'overdue']))->assertOk()->assertSee('PO-LATE')->assertDontSee('PO-PAID');
        $this->actingAs($this->officer)->get(route('admin.procurement.dashboard', ['payment' => 'paid']))->assertOk()->assertSee('PO-PAID')->assertDontSee('PO-LATE');
        $this->actingAs($this->officer)->get(route('admin.procurement.dashboard', ['year' => now()->year - 1]))->assertOk()->assertDontSee('PO-PAID');
        $this->actingAs($this->staff('hr'))->get(route('admin.procurement.dashboard'))->assertForbidden();
    }

    public function test_plain_staff_cannot_run_evaluations_or_award(): void
    {
        $pr = $this->request();
        $staff = $this->staff();

        $this->actingAs($staff)->post(route('admin.procurement.evaluations.save', $pr), ['title' => 'x', 'criteria' => $this->criteria()])->assertForbidden();
        $this->actingAs($staff)->get(route('admin.procurement.report', $pr))->assertForbidden();
        $this->actingAs($this->staff('finance'))->post(route('admin.procurement.evaluations.invite', $pr), ['user_ids' => [$staff->id]])->assertForbidden();
    }

    public function test_procurement_officer_adds_and_prequalifies_suppliers(): void
    {
        $this->actingAs($this->officer)->post(route('admin.procurement.suppliers.store'), ['name' => 'New Supplies Ltd', 'bank_account_number' => '0123456789'])
            ->assertSessionHasNoErrors();
        $supplier = Supplier::where('name', 'New Supplies Ltd')->sole();
        $this->assertSame('pending', $supplier->status);
        $this->assertFalse($supplier->isPrequalified());

        $this->actingAs($this->officer)->post(route('admin.procurement.suppliers.store'), ['name' => 'New Supplies Ltd'])->assertSessionHasErrors('name');

        $this->actingAs($this->officer)->put(route('admin.procurement.suppliers.update', $supplier), ['name' => 'New Supplies Ltd', 'phone' => '0700000000', 'bank_account_number' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('0123456789', $supplier->fresh()->bank_account_number_encrypted);

        $this->actingAs($this->officer)->post(route('admin.procurement.suppliers.approve', $supplier), ['prequalification_expires_on' => now()->addYear()->toDateString(), 'prequalification_notes' => 'Documents checked'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($supplier->fresh()->isPrequalified());

        $this->actingAs($this->officer)->post(route('admin.procurement.suppliers.status', $supplier), ['status' => 'suspended']);
        $this->assertFalse($supplier->fresh()->isPrequalified());

        $this->actingAs($this->staff())->post(route('admin.procurement.suppliers.store'), ['name' => 'Other'])->assertForbidden();
        $this->actingAs($this->officer)->get(route('admin.procurement.suppliers.index'))->assertOk()->assertSee('New Supplies Ltd');
    }
}
