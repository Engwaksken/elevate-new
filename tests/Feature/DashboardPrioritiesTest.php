<?php

namespace Tests\Feature;

use App\Console\Commands\SendDailyStaffReminders;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\StaffTaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DashboardPrioritiesTest extends TestCase
{
    use RefreshDatabase;

    private function staffWith(string ...$roles): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        foreach ($roles as $slug) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]));
        }

        return $user;
    }

    private function task(User $user, array $attributes): int
    {
        return DB::table('tasks')->insertGetId($attributes + ['assigned_to' => $user->id, 'status' => 'not_started', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_top_three_puts_overdue_first_then_due_today_by_priority(): void
    {
        $user = $this->staffWith('hr');
        $this->task($user, ['title' => 'Undated urgent', 'priority' => 'urgent']);
        $this->task($user, ['title' => 'Due today low', 'priority' => 'low', 'due_date' => today()]);
        $this->task($user, ['title' => 'Due today high', 'priority' => 'high', 'due_date' => today()]);
        $this->task($user, ['title' => 'Late medium', 'priority' => 'medium', 'due_date' => today()->subDays(2)]);
        $this->task($user, ['title' => 'Late urgent', 'priority' => 'urgent', 'due_date' => today()->subDay()]);

        $service = app(StaffTaskService::class);
        $top = $service->topToday($service->today(collect([$user->id])));

        $this->assertSame(['Late urgent', 'Late medium', 'Due today high'], $top->pluck('title')->all());
    }

    public function test_dashboard_shows_top_three_and_keeps_the_full_list_collapsed(): void
    {
        $user = $this->staffWith('hr');
        foreach (['One', 'Two', 'Three', 'Four', 'Five'] as $i => $title) {
            $this->task($user, ['title' => "Task $title", 'due_date' => today(), 'priority' => $i === 4 ? 'urgent' : 'medium']);
        }

        $html = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Top 3 for today')
            ->assertSee('+ 2 more tasks today.')
            ->assertSee('aria-expanded="false" aria-controls="my-tasks-all"', false)
            ->assertSee('data-tt-body hidden', false)
            // Both panels sit in one row and start collapsed (no "open" attribute).
            ->assertSeeInOrder(['class="dash-folds"', '<details class="admin-panel dash-fold tt-panel" id="my-tasks-today" data-tt-panel>', '<details class="admin-panel dash-fold" id="waiting-for-you">', 'Nothing is waiting for your response.'], false)
            ->getContent();

        // The urgent task is ranked first.
        $top = substr($html, strpos($html, 'Top 3 for today'), strpos($html, 'data-tt-body') - strpos($html, 'Top 3 for today'));
        $this->assertStringContainsString('<span class="tt-rank" aria-hidden="true">1</span>', $top);
        $this->assertMatchesRegularExpression('/tt-rank[^>]*>1<.*?Task Five/s', $top);
    }

    public function test_roles_lead_with_their_own_priorities(): void
    {
        $officer = $this->staffWith('program-officer');
        $workplan = \App\Models\Workplan::create(['title' => 'Q1 plan', 'period_type' => 'quarterly', 'status' => 'approved']);
        DB::table('activities')->insert([
            ['workplan_id' => $workplan->id, 'title' => 'My late training', 'responsible_user_id' => $officer->id, 'status' => 'in_progress', 'start_date' => today()->subWeek(), 'end_date' => today()->subDay(), 'created_at' => now(), 'updated_at' => now()],
            ['workplan_id' => $workplan->id, 'title' => 'Someone else late', 'responsible_user_id' => null, 'status' => 'in_progress', 'start_date' => today()->subWeek(), 'end_date' => today()->subDay(), 'created_at' => now(), 'updated_at' => now()],
        ]);
        $html = $this->actingAs($officer)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Programmes Workspace')
            ->assertSeeInOrder(['Your priorities', 'My overdue activities', 'My activities due in 7 days', 'Course applications to review', 'Classes today', 'Key figures', 'My open activities'])
            ->getContent();
        $this->assertMatchesRegularExpression('/My overdue activities<\/small>\s*<strong>1<\/strong>/', $html);

        $it = $this->staffWith('it-lead');
        DB::table('it_support_tickets')->insert([
            ['subject' => 'Printer', 'description' => 'Broken', 'category' => 'hardware', 'priority' => 'urgent', 'status' => 'open', 'requester_id' => $officer->id, 'assignee_id' => null, 'created_at' => now(), 'updated_at' => now()],
            ['subject' => 'Email', 'description' => 'Slow', 'category' => 'software', 'priority' => 'low', 'status' => 'in_progress', 'requester_id' => $officer->id, 'assignee_id' => $it->id, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->actingAs($it)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('IT Support Workspace')
            ->assertSeeInOrder(['Your priorities', 'Unassigned tickets', 'Urgent or high priority', 'Assigned to me', 'Key figures', 'Open tickets'])
            ->assertSee('Act on this first');

        // A programmes lead sees the portfolio workspace, not the officer one as well.
        $this->actingAs($this->staffWith('programs-lead', 'program-officer'))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Workplans awaiting approval')->assertDontSee('My overdue activities');
    }

    public function test_zero_priorities_show_as_all_clear(): void
    {
        $this->actingAs($this->staffWith('communications-lead'))->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder(['Your priorities', 'Unpublished upcoming events', 'Stories cleared for public use'])
            ->assertSee('admin-stat--success', false)
            ->assertSee('All clear');
    }

    public function test_daily_reminder_lists_top_tasks_and_requests_once_a_day(): void
    {
        Mail::fake();
        $user = $this->staffWith('hr');
        $this->task($user, ['title' => 'Send payroll', 'due_date' => today()->subDay()]);
        $this->task($user, ['title' => 'Call the bank', 'due_date' => today()]);
        $idle = $this->staffWith('viewer');

        $this->artisan('staff:daily-reminders')->assertSuccessful();

        $note = UserNotification::where('user_id', $user->id)->where('type', SendDailyStaffReminders::TYPE)->sole();
        $this->assertSame('Today: 2 tasks (1 overdue) waiting', $note->title);
        $this->assertStringContainsString('Top tasks today: 1. Send payroll (overdue); 2. Call the bank (due today).', $note->message);
        $this->assertFalse(UserNotification::where('user_id', $idle->id)->where('type', SendDailyStaffReminders::TYPE)->exists());

        // Only once a day.
        $this->artisan('staff:daily-reminders')->assertSuccessful();
        $this->assertSame(1, UserNotification::where('user_id', $user->id)->where('type', SendDailyStaffReminders::TYPE)->count());
    }

    public function test_daily_reminder_includes_requests_waiting_on_the_person(): void
    {
        Mail::fake();
        $supervisor = $this->staffWith('viewer');
        $staffUser = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $employeeId = DB::table('employees')->insertGetId(['user_id' => $staffUser->id, 'employee_number' => 'E9', 'status' => 'active', 'supervisor_user_id' => $supervisor->id, 'created_at' => now(), 'updated_at' => now()]);
        $leaveTypeId = DB::table('leave_types')->value('id') ?? DB::table('leave_types')->insertGetId(['name' => 'Annual', 'code' => 'ANNUAL_R', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('leave_requests')->insert(['employee_id' => $employeeId, 'leave_type_id' => $leaveTypeId, 'start_date' => today()->addDays(3), 'end_date' => today()->addDays(4), 'days_requested' => 2, 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('staff:daily-reminders', ['--user' => $supervisor->id, '--no-email' => true])->assertSuccessful();

        $note = UserNotification::where('user_id', $supervisor->id)->where('type', SendDailyStaffReminders::TYPE)->sole();
        $this->assertSame('Today: 1 request waiting', $note->title);
        $this->assertStringContainsString("Waiting on you: 1 × my team's leave to approve.", $note->message);
        Mail::assertNothingSent();
    }

    public function test_mentors_and_employers_see_their_priorities_first(): void
    {
        $mentor = User::factory()->create(['user_type' => 'mentor', 'status' => 'active', 'email_verified_at' => now()]);
        $mentor->roles()->attach(Role::firstOrCreate(['slug' => 'mentor'], ['name' => 'Mentor']));
        $mentee = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        \App\Models\MentorMatch::create(['mentor_user_id' => $mentor->id, 'mentee_user_id' => $mentee->id, 'status' => 'pending']);

        $this->actingAs($mentor)->get(route('mentorship.dashboard'))->assertOk()
            ->assertSeeInOrder(['Your priorities as a mentor', 'Mentee requests to answer', 'Sessions in the next 7 days', 'Session reports to write', 'Mentee goals to review'])
            ->assertSee('Waiting on you');

        $owner = User::factory()->create(['user_type' => 'employer', 'status' => 'active', 'email_verified_at' => now()]);
        $owner->roles()->attach(Role::firstOrCreate(['slug' => 'employer'], ['name' => 'Employer']));
        $employer = \App\Models\Employer::create(['owner_user_id' => $owner->id, 'company_name' => 'Acme', 'status' => 'approved']);
        $job = \App\Models\Job::create(['employer_id' => $employer->id, 'title' => 'Developer', 'status' => 'published', 'application_deadline' => today()->addDays(3)]);
        \App\Models\JobApplication::create(['job_id' => $job->id, 'user_id' => $mentee->id, 'status' => 'submitted']);

        $html = $this->actingAs($owner)->get(route('employer.jobs.index'))->assertOk()
            ->assertSeeInOrder(['Your priorities', 'New applicants to review', 'Shortlisted or interviewing', 'Jobs closing in 7 days', 'Jobs awaiting approval'])
            ->getContent();
        $this->assertMatchesRegularExpression('/New applicants to review<\/small>\s*<strong>1<\/strong>/', $html);
        $this->assertMatchesRegularExpression('/Jobs closing in 7 days<\/small>\s*<strong>1<\/strong>/', $html);
    }
}
