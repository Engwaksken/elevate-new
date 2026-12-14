<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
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
}
