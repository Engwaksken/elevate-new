<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\ExitClearance;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\MentorMatch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffComplaint;
use App\Models\StaffExit;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileWorkspaceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2026-12-09 09:00:00');

        // The project has no personal_access_tokens migration of its own; use Sanctum's.
        if (! \Illuminate\Support\Facades\Schema::hasTable('personal_access_tokens')) {
            (include base_path('vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        }
    }

    private function user(string $type, array $attributes = [], array $roles = []): User
    {
        $user = User::factory()->create(['user_type' => $type, 'status' => 'active', 'email_verified_at' => now(), 'password' => bcrypt('secret-pass-1'), ...$attributes]);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]));
        }

        return $user;
    }

    private function login(User $user)
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret-pass-1']);
    }

    /* --------------------------------------------------------------- sign in */

    public function test_every_kind_of_account_signs_in_and_is_told_which_app_to_show(): void
    {
        $this->login($this->user('participant'))->assertOk()->assertJsonPath('audience', 'participant');
        $this->login($this->user('staff'))->assertOk()->assertJsonPath('audience', 'staff')->assertJsonPath('user.audiences', ['staff']);
        $this->login($this->user('mentor'))->assertOk()->assertJsonPath('audience', 'mentor');
        $this->login($this->user('employer'))->assertOk()->assertJsonPath('audience', 'employer');
        // A staff member who also mentors gets both.
        $this->login($this->user('staff', [], ['mentor']))->assertOk()->assertJsonPath('audiences', ['staff', 'mentor']);

        $this->login($this->user('mentor', ['status' => 'pending']))->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Your account is still awaiting approval.');
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.org', 'password' => 'x'])->assertStatus(422);

        // The old participant sign-in still only admits participants.
        $staff = $this->user('staff');
        $this->postJson('/api/v1/participant/login', ['email' => $staff->email, 'password' => 'secret-pass-1'])->assertStatus(422);
    }

    public function test_workspace_is_closed_to_participants_and_each_area_to_other_audiences(): void
    {
        Sanctum::actingAs($this->user('participant'));
        $this->getJson('/api/v1/workspace/home')->assertForbidden();

        Sanctum::actingAs($this->user('mentor'));
        $this->getJson('/api/v1/workspace/home')->assertOk();
        $this->getJson('/api/v1/workspace/tasks')->assertForbidden();
        $this->getJson('/api/v1/workspace/employer/jobs')->assertForbidden();
        $this->getJson('/api/v1/workspace/mentoring')->assertOk();

        Sanctum::actingAs($this->user('staff', ['email_verified_at' => null]));
        $this->getJson('/api/v1/workspace/tasks')->assertForbidden();
    }

    /* ------------------------------------------------------------------ staff */

    public function test_staff_home_tasks_and_notifications(): void
    {
        $staff = $this->user('staff');
        Sanctum::actingAs($staff);

        $this->postJson('/api/v1/workspace/tasks', ['title' => 'Write the monthly report', 'due_date' => '2026-12-09', 'priority' => 'high'])
            ->assertCreated()->assertJsonPath('task.title', 'Write the monthly report');
        $task = Task::sole();

        $this->getJson('/api/v1/workspace/home')->assertOk()
            ->assertJsonPath('user.audience', 'staff')
            ->assertJsonPath('counts.tasks_open', 1);
        $this->getJson('/api/v1/workspace/tasks?view=today')->assertOk()
            ->assertJsonPath('groups.1.key', 'due_today')
            ->assertJsonPath('groups.1.tasks.0.id', $task->id);

        $this->putJson("/api/v1/workspace/tasks/{$task->id}", ['status' => 'completed', 'outcome' => 'Sent to the board'])
            ->assertOk()->assertJsonPath('task.status', 'completed');
        $this->assertSame('Sent to the board', $task->fresh()->outcome);

        // Someone else's task cannot be changed.
        $someone = $this->user('staff');
        $other = Task::create(['title' => 'Not mine', 'assigned_to' => $someone->id, 'created_by' => $someone->id, 'status' => 'not_started', 'priority' => 'low', 'progress_percent' => 0]);
        $this->putJson("/api/v1/workspace/tasks/{$other->id}", ['status' => 'completed'])->assertForbidden();

        app(\App\Services\NotificationDispatcher::class)->notify($staff, 'test', 'Hello', 'A message', route('staff.tasks.index'), [], false);
        $list = $this->getJson('/api/v1/workspace/notifications')->assertOk()->assertJsonPath('data.0.title', 'Hello');
        $this->assertSame('/staff/tasks', $list->json('data.0.path'));
        $this->putJson('/api/v1/workspace/notifications/read-all')->assertOk()->assertJsonPath('updated', 1);
    }

    public function test_staff_home_lists_safeguarding_cleaning_placement_and_communications_work(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $role = fn (string $slug) => $this->user('staff', [], [$slug]);
        $officer = $role('safeguarding-officer');
        $cleaner = $role('office-assistant');
        $placement = $role('placement-officer');
        $comms = $role('communications-lead');
        $plain = $this->user('staff');

        \App\Models\SafeguardingCase::create(['reference' => 'SG-2026-0001', 'reported_by' => $plain->id, 'category' => 'Physical abuse', 'about' => 'participant',
            'details' => 'A concern.', 'status' => 'reported', 'occurred_on' => '2026-12-08']);
        \App\Models\CleaningTask::create(['area' => 'Hall', 'task' => 'Mop the hall', 'days' => '1,2,3,4,5', 'is_active' => true]);
        $employer = \Illuminate\Support\Facades\DB::table('employers')->insertGetId(['owner_user_id' => $this->user('employer')->id, 'company_name' => 'Acme', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $job = \Illuminate\Support\Facades\DB::table('jobs')->insertGetId(['employer_id' => $employer, 'title' => 'Clerk', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\DB::table('job_applications')->insert(['job_id' => $job, 'user_id' => $this->user('participant')->id, 'status' => 'submitted', 'applied_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\DB::table('events')->insert(['title' => 'Open day', 'starts_at' => '2026-12-20 10:00:00', 'is_published' => false, 'created_at' => now(), 'updated_at' => now()]);

        $work = function (User $user): array {
            Sanctum::actingAs($user);

            return collect($this->getJson('/api/v1/workspace/home')->assertOk()->json('my_work'))->pluck('value', 'label')->all();
        };
        $this->assertSame(1, $work($officer)['New safeguarding concerns']);
        $this->assertSame(1, $work($cleaner)['Cleaning checks left today']);
        $this->assertSame(1, $work($placement)['New job applications']);
        $this->assertSame(1, $work($comms)['Upcoming events not yet published']);
        // Yesterday's areas: IT tickets, stock and the office registers.
        $it = $role('it-lead');
        $stores = $role('operations-lead');
        $DB = \Illuminate\Support\Facades\DB::class;
        $DB::table('it_support_tickets')->insert([
            ['subject' => 'Printer down', 'description' => 'x', 'status' => 'open', 'requester_id' => $plain->id, 'assignee_id' => null, 'created_at' => now(), 'updated_at' => now()],
            ['subject' => 'Laptop slow', 'description' => 'x', 'status' => 'in_progress', 'requester_id' => $plain->id, 'assignee_id' => $it->id, 'created_at' => now(), 'updated_at' => now()],
            ['subject' => 'Waiting', 'description' => 'x', 'status' => 'awaiting_requester', 'requester_id' => $plain->id, 'assignee_id' => $it->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $paper = $DB::table('stock_items')->insertGetId(['code' => 'ST-001', 'name' => 'Printing paper', 'category' => 'Stationery', 'unit' => 'ream', 'reorder_level' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $DB::table('stock_items')->insert(['code' => 'ST-002', 'name' => 'Pens', 'category' => 'Stationery', 'unit' => 'box', 'reorder_level' => 2, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $DB::table('stock_movements')->insert(['stock_item_id' => $paper, 'type' => 'received', 'quantity' => 3, 'moved_on' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        $DB::table('administration_entries')->insert(['register' => 'internet', 'title' => 'Office fibre', 'status' => 'Active', 'responsible_user_id' => $plain->id, 'due_date' => '2026-12-12', 'created_at' => now(), 'updated_at' => now()]);

        $itWork = $work($it);
        $this->assertSame(1, $itWork['IT tickets assigned to me']);
        $this->assertSame(1, $itWork['Unassigned IT tickets']);
        $this->assertSame(2, $work($stores)['Stock items at or below reorder level']);
        $this->assertSame(1, $work($plain)['Office register items due this week']);
        $mine = $work($plain);
        foreach (['New safeguarding concerns', 'Cleaning checks left today', 'New job applications', 'Upcoming events not yet published'] as $label) {
            $this->assertArrayNotHasKey($label, $mine);
        }
    }

    public function test_staff_apply_for_leave_and_supervisor_and_hr_approve(): void
    {
        $supervisor = $this->user('staff');
        $hr = $this->user('staff', [], ['hr']);
        $staff = $this->user('staff');
        Employee::create(['user_id' => $staff->id, 'employee_number' => 'EMP-1', 'status' => 'active', 'supervisor_user_id' => $supervisor->id]);
        $annual = LeaveType::create(['name' => 'Test Annual', 'code' => 'TAL', 'default_days' => 21, 'is_active' => true]);
        $sick = LeaveType::create(['name' => 'Test Sick', 'code' => 'TSL', 'default_days' => 10, 'is_active' => true, 'requires_attachment' => true]);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/workspace/leave')->assertOk()->assertJsonPath('has_staff_record', true)
            ->assertJsonFragment(['name' => 'Test Sick', 'requires_attachment' => true]);
        $this->postJson('/api/v1/workspace/leave', ['leave_type_id' => $sick->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-15'])
            ->assertStatus(422)->assertJsonValidationErrors('attachment');
        $this->postJson('/api/v1/workspace/leave', ['leave_type_id' => $annual->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-15', 'reason' => 'Family'])
            ->assertCreated()->assertJsonPath('request.status_label', 'Waiting for supervisor');
        $leave = LeaveRequest::sole();
        $this->getJson('/api/v1/workspace/leave')->assertOk()
            ->assertJsonPath('stats.pending', 1)->assertJsonPath('stats.pending_days', 2)
            ->assertJsonPath('stats.approved', 0)->assertJsonPath('stats.next', null);

        Sanctum::actingAs($supervisor);
        $this->getJson('/api/v1/workspace/home')->assertJsonPath('counts.leave_to_approve', 1);
        $this->getJson('/api/v1/workspace/approvals/leave')->assertOk()->assertJsonPath('requests.0.id', $leave->id)->assertJsonPath('requests.0.approve_label', 'Approve');
        $this->postJson("/api/v1/workspace/approvals/leave/{$leave->id}/approve")->assertOk();
        $this->assertSame('supervisor_approved', $leave->fresh()->status);
        $this->postJson("/api/v1/workspace/approvals/leave/{$leave->id}/approve")->assertForbidden();

        Sanctum::actingAs($hr);
        $this->getJson('/api/v1/workspace/approvals/leave')->assertJsonPath('requests.0.approve_label', 'Give final approval');
        $this->postJson("/api/v1/workspace/approvals/leave/{$leave->id}/approve")->assertOk()->assertJsonPath('message', 'Leave approved.');
        $this->assertSame('hr_approved', $leave->fresh()->status);

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/workspace/leave')->assertOk()
            ->assertJsonPath('stats.pending', 0)->assertJsonPath('stats.approved', 1)
            ->assertJsonPath('stats.days', 2)->assertJsonPath('stats.days_used', 0)
            ->assertJsonPath('stats.next.type', 'Test Annual')->assertJsonPath('stats.next.on_leave', false)
            ->assertJsonPath('stats.next.start_date', '2026-12-14');

        // Withdrawing is only for requests still waiting.
        $this->postJson("/api/v1/workspace/leave/{$leave->id}/withdraw")->assertStatus(422);
    }

    public function test_staff_sign_exit_clearances_and_raise_complaints(): void
    {
        $head = $this->user('staff');
        $leaver = $this->user('staff');
        $hr = $this->user('staff', [], ['hr']);
        $employee = Employee::create(['user_id' => $leaver->id, 'employee_number' => 'EMP-2', 'status' => 'exiting']);
        $dept = Department::create(['name' => 'Test Unit', 'code' => 'TUNIT', 'head_user_id' => $head->id, 'is_active' => true]);
        $exit = StaffExit::create(['employee_id' => $employee->id, 'exit_type' => 'resignation', 'last_working_date' => '2027-01-29', 'status' => 'in_progress']);
        app(\App\Services\ExitClearanceService::class)->createRoute($exit, [$dept->id], $this->user('staff')->id);
        $step = ExitClearance::where('clearance_area', 'Test Unit')->sole();

        Sanctum::actingAs($head);
        $this->getJson('/api/v1/workspace/exit-clearances')->assertOk()->assertJsonPath('to_sign.0.id', $step->id);
        $this->postJson("/api/v1/workspace/exit-clearances/{$step->id}/sign", ['signed_name' => $head->name])->assertStatus(422)->assertJsonValidationErrors('confirm');
        $this->postJson("/api/v1/workspace/exit-clearances/{$step->id}/sign", ['signed_name' => $head->name, 'confirm' => true])
            ->assertOk()->assertJsonPath('message', 'Signed. It has gone to Programs Lead next.');

        $this->getJson('/api/v1/workspace/complaints')->assertOk()->assertJsonPath('recipients.0.key', 'hr');
        $this->postJson('/api/v1/workspace/complaints', ['recipient' => 'hr', 'category' => 'Other', 'subject' => 'Parking', 'details' => 'No space.'])
            ->assertCreated();
        $this->assertSame($head->id, StaffComplaint::sole()->user_id);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $hr->id, 'type' => 'staff_complaint']);
    }

    /* ----------------------------------------------------------------- mentor */

    public function test_mentors_see_mentees_and_schedule_and_complete_sessions(): void
    {
        $mentor = $this->user('mentor');
        $mentee = $this->user('participant', ['name' => 'Mary Mentee']);
        $match = MentorMatch::create(['mentor_user_id' => $mentor->id, 'mentee_user_id' => $mentee->id, 'status' => 'active']);
        $otherMatch = MentorMatch::create(['mentor_user_id' => $this->user('mentor')->id, 'mentee_user_id' => $mentee->id, 'status' => 'active']);

        Sanctum::actingAs($mentor);
        $this->getJson('/api/v1/workspace/mentoring')->assertOk()->assertJsonPath('mentees.0.name', 'Mary Mentee')->assertJsonCount(1, 'mentees');
        $session = $this->postJson("/api/v1/workspace/mentoring/matches/{$match->id}/sessions", ['title' => 'CV review', 'scheduled_at' => '2026-12-12 10:00:00', 'duration_minutes' => 60])
            ->assertCreated()->json('session.id');
        $this->postJson("/api/v1/workspace/mentoring/matches/{$otherMatch->id}/sessions", ['title' => 'x', 'scheduled_at' => '2026-12-12 10:00:00'])->assertForbidden();
        $this->getJson('/api/v1/workspace/home')->assertJsonPath('counts.sessions_upcoming', 1);
        $this->postJson("/api/v1/workspace/mentoring/sessions/{$session}/complete", ['session_notes' => 'Good progress', 'mentee_attended' => true])
            ->assertOk()->assertJsonPath('session.status', 'completed');
    }

    /* --------------------------------------------------------------- employer */

    public function test_employers_see_their_jobs_and_move_applicants_on(): void
    {
        $owner = $this->user('employer');
        $employer = Employer::create(['owner_user_id' => $owner->id, 'company_name' => 'Acme Ltd', 'status' => 'approved']);
        $job = Job::create(['employer_id' => $employer->id, 'title' => 'Data Clerk', 'positions' => 1, 'status' => 'published']);
        $applicant = $this->user('participant', ['name' => 'Ann Applicant']);
        $application = JobApplication::create(['job_id' => $job->id, 'user_id' => $applicant->id, 'status' => 'submitted', 'applied_at' => now()]);

        $otherEmployer = Employer::create(['owner_user_id' => $this->user('employer')->id, 'company_name' => 'Other', 'status' => 'approved']);
        $otherJob = Job::create(['employer_id' => $otherEmployer->id, 'title' => 'Driver', 'positions' => 1, 'status' => 'published']);
        $otherApplication = JobApplication::create(['job_id' => $otherJob->id, 'user_id' => $applicant->id, 'status' => 'submitted']);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/workspace/employer/jobs')->assertOk()->assertJsonPath('jobs.0.title', 'Data Clerk')->assertJsonPath('jobs.0.applications', 1);
        $this->getJson('/api/v1/workspace/employer/applications')->assertOk()->assertJsonCount(1, 'applications')->assertJsonPath('applications.0.name', 'Ann Applicant');
        $this->putJson("/api/v1/workspace/employer/applications/{$application->id}/status", ['status' => 'shortlisted'])->assertOk();
        $this->assertSame('shortlisted', $application->fresh()->status);
        $this->putJson("/api/v1/workspace/employer/applications/{$otherApplication->id}/status", ['status' => 'hired'])->assertForbidden();
    }

    /* ---------------------------------------------------------- web hand-off */

    public function test_web_link_signs_in_on_the_website_once(): void
    {
        $staff = $this->user('staff');
        Sanctum::actingAs($staff);

        $this->postJson('/api/v1/workspace/web-link', ['path' => 'https://evil.example/phish'])->assertOk();
        $url = $this->postJson('/api/v1/workspace/web-link', ['path' => '/staff/signatures'])->assertOk()->json('url');
        $this->assertStringContainsString('/mobile/handoff', $url);

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect('/staff/signatures');
        $this->assertAuthenticatedAs($staff, 'web');

        // Used once only.
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertForbidden();

        // A tampered link fails.
        $this->get(str_replace('signatures', 'documents', $url))->assertForbidden();
    }

    public function test_external_paths_are_never_used_for_the_hand_off(): void
    {
        $this->assertNull(\App\Http\Controllers\Api\V1\Workspace\HomeController::safePath('//evil.example'));
        $this->assertNull(\App\Http\Controllers\Api\V1\Workspace\HomeController::safePath('https://evil.example'));
        $this->assertNull(\App\Http\Controllers\Api\V1\Workspace\HomeController::safePath('/\\evil.example'));
        $this->assertSame('/staff/tasks?view=week', \App\Http\Controllers\Api\V1\Workspace\HomeController::safePath('/staff/tasks?view=week'));
    }
}
