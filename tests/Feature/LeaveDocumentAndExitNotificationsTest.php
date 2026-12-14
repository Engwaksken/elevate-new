<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffExit;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaveDocumentAndExitNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $name, string $email, array $roles = [], array $permissions = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        foreach ($roles as $slug) {
            $role = Role::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug)]);
            if ($permissions) {
                $role->permissions()->syncWithoutDetaching(collect($permissions)->map(fn ($p) => Permission::firstOrCreate(['slug' => $p], ['name' => $p, 'module' => 'hr'])->id)->all());
            }
            $user->roles()->attach($role);
        }

        return $user;
    }

    private function mailsTo(string $email, ?string $subject = null)
    {
        return Mail::sent(SystemMail::class, fn (SystemMail $m) => $m->hasTo($email) && ($subject === null || $m->subjectLine === $subject));
    }

    /* ------------------------------------------------------------ leave documents */

    public function test_hr_is_told_in_app_and_by_email_when_leave_comes_with_a_document(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->travelTo('2026-12-09 09:00:00');

        $hr = $this->staff('Harriet HR', 'harriet@example.org', ['hr']);
        $admin = $this->staff('Ada Admin', 'ada@example.org', ['administrator']);
        $me = $this->staff('Erin Employee', 'erin@example.org');
        Employee::create(['user_id' => $me->id, 'employee_number' => 'EMP-1']);
        $sick = LeaveType::updateOrCreate(['code' => 'SICK'], ['name' => 'Sick Leave', 'default_days' => 30, 'requires_attachment' => true, 'is_active' => true]);
        $annual = LeaveType::updateOrCreate(['code' => 'ANNUAL'], ['name' => 'Annual Leave', 'default_days' => 21, 'requires_attachment' => false, 'is_active' => true]);

        // No document: HR hear nothing about documents.
        $this->actingAs($me)->post(route('hr.leave.store'), ['leave_type_id' => $annual->id, 'start_date' => '2026-12-21', 'end_date' => '2026-12-21'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, UserNotification::where('type', 'leave_document')->count());

        $this->post(route('hr.leave.store'), [
            'leave_type_id' => $sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11',
            'attachment' => UploadedFile::fake()->create('note.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $leave = LeaveRequest::where('leave_type_id', $sick->id)->sole();

        $note = UserNotification::where('type', 'leave_document')->where('user_id', $hr->id)->sole();
        $this->assertSame('Leave request with supporting document', $note->title);
        $this->assertStringContainsString('Erin Employee requested Sick Leave', $note->message);
        $this->assertSame(route('hr.leave.attachment', $leave), $note->action_url);
        $this->assertTrue($this->mailsTo('harriet@example.org', 'Leave request with supporting document')->isNotEmpty());

        // HR role users are told; administrators only when there is no HR user. The employee never is.
        $this->assertFalse(UserNotification::where('type', 'leave_document')->whereIn('user_id', [$admin->id, $me->id])->exists());

        // A new document on a pending request.
        $this->put(route('hr.leave.update', $leave), [
            'leave_type_id' => $sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11',
            'attachment' => UploadedFile::fake()->create('better-note.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $hr->id)->where('title', 'Leave document updated')->exists());
    }

    public function test_administrators_are_told_when_there_is_no_hr_user(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->travelTo('2026-12-09 09:00:00');
        $admin = $this->staff('Ada Admin', 'ada@example.org', ['administrator']);
        $me = $this->staff('Erin Employee', 'erin@example.org');
        Employee::create(['user_id' => $me->id, 'employee_number' => 'EMP-1']);
        $sick = LeaveType::updateOrCreate(['code' => 'SICK'], ['name' => 'Sick Leave', 'default_days' => 30, 'requires_attachment' => true, 'is_active' => true]);

        $this->actingAs($me)->post(route('hr.leave.store'), [
            'leave_type_id' => $sick->id, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10',
            'attachment' => UploadedFile::fake()->create('note.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertTrue(UserNotification::where('type', 'leave_document')->where('user_id', $admin->id)->exists());
    }

    /* ------------------------------------------------------------------ exits */

    public function test_the_person_leaving_is_kept_informed_through_their_exit(): void
    {
        Mail::fake();
        $this->travelTo('2026-12-09 09:00:00');

        $hr = $this->staff('Harriet HR', 'harriet@example.org', ['hr'], ['staff_exit.manage', 'hr.view']);
        $boss = $this->staff('Sam Supervisor', 'sam@example.org');
        $cover = $this->staff('Hana Handover', 'hana@example.org');
        $leaver = $this->staff('Lee Leaver', 'lee@example.org');
        $employee = Employee::create(['user_id' => $leaver->id, 'employee_number' => 'EMP-7', 'supervisor_user_id' => $boss->id, 'status' => 'active']);

        $this->actingAs($hr)->post(route('admin.hr.exits.store'), [
            'employee_id' => $employee->id, 'exit_type' => 'resignation', 'last_working_date' => '2027-01-29', 'handover_user_id' => $cover->id,
        ])->assertSessionHas('success');
        $exit = StaffExit::sole();

        $start = UserNotification::where('user_id', $leaver->id)->where('type', 'staff_exit')->sole();
        $this->assertSame('Your exit process has started', $start->title);
        $this->assertStringContainsString('Friday 29 January 2027', $start->message);
        $this->assertStringContainsString('Hana Handover', $start->message);
        $this->assertSame(route('staff.hr.index'), $start->action_url);
        $this->assertTrue($this->mailsTo('lee@example.org', 'Your exit process has started')->isNotEmpty());
        $this->assertTrue($this->mailsTo('hana@example.org', 'Handover from Lee Leaver')->isNotEmpty());
        $this->assertTrue($this->mailsTo('sam@example.org', 'Lee Leaver is leaving')->isNotEmpty());

        // My HR shows the exit and its clearances.
        $this->actingAs($leaver)->get(route('staff.hr.index'))->assertOk()
            ->assertSee('Your exit')->assertSee('Friday 29 January 2027')->assertSee('0 of 7');

        // Each clearance: in-app only; the last one also emails.
        $clearances = $exit->clearances()->get();
        foreach ($clearances as $i => $clearance) {
            $this->actingAs($hr)->post(route('admin.hr.exits.clear', $exit), ['clearance_id' => $clearance->id, 'remarks' => 'OK'])->assertSessionHas('success');
            if ($i === 0) {
                $this->assertTrue(UserNotification::where('user_id', $leaver->id)->where('title', "{$clearance->clearance_area} clearance done")->exists());
                $this->assertTrue($this->mailsTo('lee@example.org', "{$clearance->clearance_area} clearance done")->isEmpty());
            }
        }
        $this->assertTrue($this->mailsTo('lee@example.org', 'All your exit clearances are done')->isNotEmpty());

        $this->post(route('admin.hr.exits.complete', $exit))->assertSessionHas('success');
        $this->assertTrue($this->mailsTo('lee@example.org', 'Your exit is complete')->isNotEmpty());
        $this->assertSame('inactive', $leaver->fresh()->status);
    }
}
