<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExitClearance;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SignatureRequest;
use App\Models\StaffComplaint;
use App\Models\StaffExit;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ExitFormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExitRoutingFormsAndComplaintsTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;
    private User $lead;
    private User $financeHead;
    private User $itHead;
    private User $leaver;
    private Department $finance;
    private Department $it;
    private Employee $employee;
    private string $png;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->travelTo('2026-12-09 09:00:00');

        $this->hr = $this->staff('Harriet HR', 'harriet@example.org', ['hr'], ['staff_exit.manage', 'hr.view']);
        $this->lead = $this->staff('Paula Programs', 'paula@example.org', ['programs-lead']);
        $this->financeHead = $this->staff('Fred Finance', 'fred@example.org');
        $this->itHead = $this->staff('Ivy IT', 'ivy@example.org');
        $this->leaver = $this->staff('Lee Leaver', 'lee@example.org');
        $this->finance = Department::create(['name' => 'Finance Unit', 'code' => 'TFIN', 'head_user_id' => $this->financeHead->id, 'is_active' => true]);
        $this->it = Department::create(['name' => 'IT Unit', 'code' => 'TITD', 'head_user_id' => $this->itHead->id, 'is_active' => true]);
        $this->employee = Employee::create(['user_id' => $this->leaver->id, 'employee_number' => 'EMP-7', 'status' => 'active']);

        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($image);
        $this->png = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function staff(string $name, string $email, array $roles = [], array $permissions = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        foreach ($roles as $slug) {
            $role = Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
            if ($permissions) {
                $role->permissions()->syncWithoutDetaching(collect($permissions)->map(fn ($p) => Permission::firstOrCreate(['slug' => $p], ['name' => $p, 'module' => 'hr'])->id)->all());
            }
            $user->roles()->attach($role);
        }

        return $user;
    }

    private function pdf(string $name = 'exit-form.pdf', string $body = 'exit form'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% {$body}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    private function mailed(string $email, string $subject): bool
    {
        return Mail::sent(SystemMail::class, fn (SystemMail $m) => $m->hasTo($email) && $m->subjectLine === $subject)->isNotEmpty();
    }

    private function startExit(array $extra = []): StaffExit
    {
        $this->actingAs($this->hr)->post(route('admin.hr.exits.store'), [
            'employee_id' => $this->employee->id, 'exit_type' => 'resignation', 'last_working_date' => '2027-01-29',
            'destination_sector' => 'Finance & Admin',
            // IT first, then Finance: the order HR chose.
            'departments' => [$this->it->id, $this->finance->id],
            'programs_lead_user_id' => $this->lead->id,
            ...$extra,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        return StaffExit::latest('id')->firstOrFail();
    }

    public function test_start_exit_form_shows_the_route_and_destination_department(): void
    {
        $this->actingAs($this->hr)->get(route('admin.hr.exits.index'))->assertOk()
            ->assertSee('Destination Department')->assertDontSee('Destination Sector')
            ->assertSee('Clearance route')->assertSee('Programs Lead (final sign-off)')
            ->assertSee('Head: Fred Finance')->assertSee('Exit form template');
    }

    public function test_clearance_moves_department_by_department_then_to_the_programs_lead(): void
    {
        $exit = $this->startExit();
        $this->assertSame('Finance & Admin', $exit->destination_sector);
        $this->assertSame(['IT Unit', 'Finance Unit', 'Programs Lead'], $exit->clearances->pluck('clearance_area')->all());

        // Only IT's head is asked first.
        $this->assertTrue($this->mailed('ivy@example.org', 'Exit clearance to sign: Lee Leaver'));
        $this->assertFalse($this->mailed('fred@example.org', 'Exit clearance to sign: Lee Leaver'));

        // Finance cannot jump the queue.
        $financeStep = $exit->clearances->firstWhere('clearance_area', 'Finance Unit');
        $this->actingAs($this->financeHead)->post(route('staff.exit-clearances.sign', $financeStep), ['signed_name' => 'Fred Finance', 'confirm' => '1'])->assertForbidden();
        $this->get(route('staff.exit-clearances.index'))->assertOk()->assertSee('Coming to you')->assertDontSee('Sign and send to next');

        // IT signs: the leaver is emailed, Finance is asked next.
        $itStep = $exit->clearances->firstWhere('clearance_area', 'IT Unit');
        $this->actingAs($this->itHead)->get(route('staff.exit-clearances.index'))->assertOk()->assertSee('Sign and send to next');
        $this->post(route('staff.exit-clearances.sign', $itStep), ['signed_name' => 'Ivy IT'])->assertSessionHasErrors('confirm');
        $this->post(route('staff.exit-clearances.sign', $itStep), ['signed_name' => 'Ivy IT', 'remarks' => 'Laptop returned', 'confirm' => '1'])
            ->assertSessionHas('success', 'Signed. It has gone to Finance Unit next.');
        $this->assertSame('Ivy IT', $itStep->fresh()->signed_name);
        $this->assertTrue($this->mailed('lee@example.org', 'IT Unit clearance done'));
        $this->assertTrue($this->mailed('fred@example.org', 'Exit clearance to sign: Lee Leaver'));

        // Finance puts it on hold, then signs.
        $this->actingAs($this->financeHead)->post(route('staff.exit-clearances.flag', $financeStep), ['issue' => 'Advance of 200,000 not accounted for'])->assertSessionHas('success');
        $this->assertSame('blocked', $financeStep->fresh()->status);
        $this->assertTrue($this->mailed('harriet@example.org', 'Exit clearance on hold: Lee Leaver'));
        $this->assertTrue($this->mailed('lee@example.org', 'Finance Unit clearance on hold'));
        $this->post(route('staff.exit-clearances.sign', $financeStep), ['signed_name' => 'Fred Finance', 'confirm' => '1'])->assertSessionHas('success');

        // Programs Lead signs last; everyone is told it is complete.
        $this->assertTrue($this->mailed('paula@example.org', 'Exit clearance to sign: Lee Leaver'));
        $leadStep = $exit->clearances->firstWhere('clearance_area', 'Programs Lead');
        $this->actingAs($this->lead)->post(route('staff.exit-clearances.sign', $leadStep), ['signed_name' => 'Paula Programs', 'confirm' => '1'])
            ->assertSessionHas('success', 'Signed. That was the last signature: HR has been told the clearance is complete.');
        $this->assertTrue($this->mailed('lee@example.org', 'All your exit clearances are done'));
        $this->assertTrue($this->mailed('harriet@example.org', "Lee Leaver's exit clearance is complete"));

        $this->actingAs($this->hr)->post(route('admin.hr.exits.complete', $exit))->assertSessionHas('success');
        $this->assertTrue($this->mailed('lee@example.org', 'Your exit is complete'));
    }

    public function test_an_exit_with_unsigned_clearances_says_who_is_left_instead_of_failing(): void
    {
        $ops = Department::create(['name' => 'Operations Unit', 'code' => 'TOPS', 'is_active' => true]);
        $exit = $this->startExit(['departments' => [$ops->id]]);

        $this->actingAs($this->hr)->get(route('admin.hr.exits.index'))->assertOk()
            ->assertSee('This exit cannot be completed yet.')->assertSee('Operations Unit (waiting for HR)')->assertDontSee('Complete Exit</button>', false);
        $this->from(route('admin.hr.exits.index'))->post(route('admin.hr.exits.complete', $exit))
            ->assertRedirect(route('admin.hr.exits.index'))->assertSessionHas('error', fn ($m) => str_contains($m, 'Operations Unit (waiting for HR)'));
        $this->assertNotSame('completed', $exit->fresh()->status);

        foreach ($exit->clearances as $step) {
            $this->post(route('admin.hr.exits.clear', $exit), ['clearance_id' => $step->id])->assertSessionHas('success');
        }
        $this->get(route('admin.hr.exits.index'))->assertSee('Complete Exit</button>', false);
        $this->post(route('admin.hr.exits.complete', $exit))->assertSessionHas('success');
        $this->post(route('admin.hr.exits.complete', $exit))->assertSessionHas('error');

        // Other refusals show their reason on a readable page.
        $this->post(route('admin.hr.exits.exit-form', $exit))->assertStatus(422)->assertSee('This exit is already complete.')->assertSee('Go Back');
    }

    public function test_hr_signs_for_a_department_without_a_head(): void
    {
        $ops = Department::create(['name' => 'Operations Unit', 'code' => 'TOPS', 'is_active' => true]);
        $exit = $this->startExit(['departments' => [$ops->id]]);

        $this->assertTrue($this->mailed('harriet@example.org', 'Exit clearance needs a signatory: Lee Leaver'));
        $step = $exit->clearances->first();
        $this->actingAs($this->hr)->post(route('admin.hr.exits.clear', $exit), ['clearance_id' => $step->id, 'remarks' => 'Checked with ops'])
            ->assertSessionHas('success');
        $this->assertSame('cleared', $step->fresh()->status);
        $this->assertTrue($this->mailed('paula@example.org', 'Exit clearance to sign: Lee Leaver'));
    }

    public function test_exit_form_goes_to_the_leaver_to_sign_and_back_to_hr(): void
    {
        // Template saved once by HR.
        $this->actingAs($this->hr)->post(route('admin.hr.exits.template.store'), ['template' => $this->pdf('WITU exit form.pdf')])->assertSessionHas('success');
        $this->assertNotNull(app(ExitFormService::class)->template());
        $this->get(route('admin.hr.exits.template'))->assertOk();

        $exit = $this->startExit(['send_exit_form' => '1']);
        $form = SignatureRequest::findOrFail($exit->exit_form_request_id);
        $this->assertSame('Exit form: Lee Leaver', $form->title);
        $this->assertSame($this->hr->id, $form->sender_id);
        $this->assertSame([$this->leaver->id], $form->recipients->pluck('user_id')->all());
        $this->assertSame('signer', $form->recipients->first()->role);

        // The leaver hears about it in-app and by email, and sees it on the dashboard and My HR.
        $this->assertTrue(UserNotification::where('user_id', $this->leaver->id)->where('type', 'esign')->exists());
        $this->assertTrue(Mail::sent(SystemMail::class, fn (SystemMail $m) => $m->hasTo('lee@example.org') && str_contains($m->subjectLine, 'Exit form: Lee Leaver'))->isNotEmpty());
        $this->actingAs($this->leaver)->get(route('admin.dashboard'))->assertOk()->assertSeeInOrder(['Waiting for your response', '1 to respond to', 'Documents to sign']);
        $this->get(route('staff.hr.index'))->assertOk()->assertSee('Your exit form is waiting for your signature');

        // They sign it: it is complete and HR is told.
        $this->postJson(route('staff.signatures.sign', $form), [
            'signed_pdf' => $this->pdf('signed.pdf', 'signed'),
            'signature' => $this->png,
            'base_hash' => $form->fresh()->current_hash,
        ])->assertOk();
        $this->assertSame('completed', $form->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->hr->id)->where('type', 'esign')->where('title', 'like', '%fully signed%')->exists());
        $this->get(route('staff.hr.index'))->assertSee('Exit form signed and returned to HR');

        // Sending without any form is refused.
        $this->actingAs($this->hr)->delete(route('admin.hr.exits.template.destroy'))->assertSessionHas('success');
        $this->post(route('admin.hr.exits.exit-form', $exit))->assertSessionHasErrors('exit_form');
        $this->post(route('admin.hr.exits.exit-form', $exit), ['exit_form' => $this->pdf('one-off.pdf')])->assertSessionHas('success');
    }

    /* --------------------------------------------------------------- complaints */

    public function test_staff_complain_to_hr_and_hr_responds(): void
    {
        $this->actingAs($this->leaver)->get(route('staff.complaints.index'))->assertOk()->assertSee('New complaint');

        $this->post(route('staff.complaints.store'), [
            'recipient' => 'hr', 'category' => 'Working conditions', 'subject' => 'No fan in the office',
            'details' => 'The office gets very hot after midday.',
            'attachment' => $this->pdf('photo.pdf'),
        ])->assertSessionHas('success');
        $complaint = StaffComplaint::sole();
        $this->assertStringStartsWith('CMP-2026-', $complaint->reference);

        $this->assertTrue($this->mailed('harriet@example.org', 'New staff complaint: No fan in the office'));
        $this->actingAs($this->hr)->get(route('staff.complaints.inbox'))->assertOk()->assertSee('No fan in the office')->assertSee('Lee Leaver');
        $this->get(route('staff.complaints.attachment', $complaint))->assertOk();

        // Others cannot see it.
        $this->actingAs($this->itHead)->get(route('staff.complaints.inbox'))->assertForbidden();
        $this->get(route('staff.complaints.attachment', $complaint))->assertForbidden();

        $this->actingAs($this->hr)->put(route('staff.complaints.respond', $complaint), ['status' => 'resolved'])->assertSessionHasErrors('response');
        $this->put(route('staff.complaints.respond', $complaint), ['status' => 'resolved', 'response' => 'A fan has been ordered for your office.'])->assertSessionHas('success');
        $this->assertTrue($this->mailed('lee@example.org', 'Update on your complaint '.$complaint->reference));
        $this->actingAs($this->leaver)->get(route('staff.complaints.index'))->assertSee('A fan has been ordered for your office.')->assertSee('Resolved');
    }

    public function test_complaints_to_the_executive_director_stay_with_the_executive_director(): void
    {
        $ed = $this->staff('Esther Director', 'esther@example.org', ['executive-director']);

        $this->actingAs($this->leaver)->post(route('staff.complaints.store'), [
            'recipient' => 'executive_director', 'category' => 'Management or supervision', 'subject' => 'Concern about HR',
            'details' => 'I would like to raise a concern about how HR handled my case.',
        ])->assertSessionHas('success');

        $this->assertTrue($this->mailed('esther@example.org', 'New staff complaint: Concern about HR'));
        $this->assertFalse($this->mailed('harriet@example.org', 'New staff complaint: Concern about HR'));
        $this->actingAs($ed)->get(route('staff.complaints.inbox'))->assertOk()->assertSee('Concern about HR');
        $this->actingAs($this->hr)->get(route('staff.complaints.inbox'))->assertOk()->assertDontSee('Concern about HR');
    }

    public function test_administrators_receive_complaints_when_nobody_holds_the_role(): void
    {
        $admin = $this->staff('Ada Admin', 'ada@example.org', ['administrator']);

        $this->actingAs($this->leaver)->post(route('staff.complaints.store'), [
            'recipient' => 'executive_director', 'category' => 'Other', 'subject' => 'Parking', 'details' => 'Details here.',
        ])->assertSessionHas('success');

        $this->assertTrue($this->mailed('ada@example.org', 'New staff complaint: Parking'));
        $this->actingAs($admin)->get(route('staff.complaints.inbox'))->assertOk()->assertSee('Parking');
    }
}
