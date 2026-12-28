<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WeeklyTaskReportEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-02 16:00:00'); // Friday
        Mail::fake();

        $this->supervisor = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'name' => 'Sam Supervisor', 'email' => 'sam@example.org']);
        $this->staff = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'name' => 'Olivia Officer', 'email' => 'olivia@example.org']);
        Employee::create(['user_id' => $this->staff->id, 'employee_number' => 'EMP-001', 'supervisor_user_id' => $this->supervisor->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reportsSent(): int
    {
        return Mail::sent(SystemMail::class, fn (SystemMail $m) => str_starts_with($m->subjectLine, 'Weekly task report'))->count();
    }

    private function copiesSent(): int
    {
        return Mail::sent(SystemMail::class, fn (SystemMail $m) => str_starts_with($m->subjectLine, 'Your weekly task report'))->count();
    }

    private function task(array $attributes): Task
    {
        return Task::create($attributes + ['assigned_to' => $this->staff->id, 'created_by' => $this->staff->id, 'priority' => 'medium', 'status' => 'not_started', 'progress_percent' => 0]);
    }

    public function test_supervisor_receives_the_pdf_once_per_week(): void
    {
        $this->task(['title' => 'Place graduates', 'due_date' => '2026-09-30', 'status' => 'completed', 'progress_percent' => 100, 'completed_at' => '2026-09-30 12:00:00']);
        $this->task(['title' => 'Call employers', 'due_date' => '2026-10-01']);

        $this->artisan('tasks:send-weekly-reports')->assertSuccessful();

        Mail::assertSent(SystemMail::class, function (SystemMail $mail) {
            $attachment = $mail->files[0] ?? null;

            return $mail->hasTo('sam@example.org')
                && str_contains($mail->subjectLine, 'Olivia Officer')
                && str_contains(implode(' ', $mail->lines), 'Completed: 1 (50%)')
                && $attachment && $attachment['mime'] === 'application/pdf'
                && $attachment['name'] === 'weekly-task-report-olivia-officer-2026-09-28.pdf'
                && str_starts_with($attachment['data'], '%PDF');
        });
        $this->assertSame(1, UserNotification::where('user_id', $this->supervisor->id)->where('type', 'weekly_task_report')->count());

        // The staff member gets their own copy with the same PDF.
        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo('olivia@example.org')
            && $mail->subjectLine === 'Your weekly task report (28 Sep – 04 Oct 2026)'
            && str_contains(implode(' ', $mail->lines), 'sent to your supervisor, Sam Supervisor')
            && $mail->actionUrl === route('staff.tasks.index', ['view' => 'week', 'week' => '2026-09-28'])
            && ($mail->files[0]['name'] ?? null) === 'weekly-task-report-olivia-officer-2026-09-28.pdf');
        Mail::assertNotSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo('olivia@example.org') && str_starts_with($mail->subjectLine, 'Weekly task report'));

        // A rerun the same week does not email again; --force does.
        $this->assertSame(1, $this->reportsSent());
        $this->artisan('tasks:send-weekly-reports')->assertSuccessful();
        $this->assertSame(1, $this->reportsSent());
        $this->assertSame(1, $this->copiesSent());
        $this->artisan('tasks:send-weekly-reports', ['--force' => true])->assertSuccessful();
        $this->assertSame(2, $this->reportsSent());
        $this->assertSame(2, $this->copiesSent());
    }

    public function test_staff_without_a_supervisor_or_without_tasks_are_skipped(): void
    {
        $loner = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        Employee::create(['user_id' => $loner->id, 'employee_number' => 'EMP-002']);
        Task::create(['title' => 'Solo', 'assigned_to' => $loner->id, 'created_by' => $loner->id, 'priority' => 'low', 'status' => 'not_started', 'progress_percent' => 0, 'due_date' => '2026-10-01']);

        // Olivia has no tasks this week and nothing outstanding.
        $this->artisan('tasks:send-weekly-reports')->assertSuccessful();
        $this->assertSame(0, $this->reportsSent());
        $this->assertSame(0, $this->copiesSent());
    }

    public function test_the_appraisal_manager_gets_nothing_when_the_hr_record_has_no_supervisor(): void
    {
        $manager = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email' => 'manager@example.org']);
        $employee = Employee::where('user_id', $this->staff->id)->first();
        $employee->update(['supervisor_user_id' => null]);
        $cycle = \App\Models\AppraisalCycle::create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        \App\Models\Appraisal::create(['appraisal_cycle_id' => $cycle->id, 'employee_id' => $employee->id, 'manager_user_id' => $manager->id, 'status' => 'in_progress']);
        $this->task(['title' => 'Old open', 'due_date' => '2026-09-10']);

        $this->artisan('tasks:send-weekly-reports')->assertSuccessful();

        Mail::assertNotSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo('manager@example.org') || $mail->hasCc('manager@example.org'));
    }

    public function test_it_is_scheduled_for_friday_afternoon(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'tasks:send-weekly-reports'));

        $this->assertNotNull($event);
        $this->assertSame('0 16 * * 5', $event->expression);
        $this->assertSame('Africa/Kampala', $event->timezone);
    }
}
