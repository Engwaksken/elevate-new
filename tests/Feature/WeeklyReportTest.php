<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Activity;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\StaffKpi;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WeeklyReport;
use App\Models\Workplan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Monthly KPI targets, and weekly reports whose accepted results reach the KPI and the work plan once. */
class WeeklyReportTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = '2027-02-01';

    private User $lead;
    private User $staff;
    private Employee $employee;
    private Activity $parent;
    private Activity $child;
    private StaffKpi $kpi;
    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-04 09:00:00'); // Thursday
        Mail::fake();
        Storage::fake('local');
        $this->lead = $this->person('Lena Lead');
        $this->staff = $this->person('Stella Staff');
        $department = Department::create(['name' => 'Programs', 'code' => 'PRG', 'head_user_id' => $this->lead->id, 'is_active' => true]);
        $this->employee = $this->employ($this->staff, $this->lead);
        $plan = ['financial_year' => '2027', 'period_type' => 'annual', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'approved'];
        $item = ['status' => 'not_started', 'end_date' => '2027-11-30', 'unit' => 'Women'];
        $this->parent = Workplan::create($plan + ['level' => 'organization', 'title' => 'Org 2027'])->activities()->create($item + ['title' => 'Women placed', 'target_value' => 200]);
        $this->child = Workplan::create($plan + ['level' => 'department', 'department_id' => $department->id, 'title' => 'Programs 2027'])->activities()->create($item + ['title' => 'Kampala', 'parent_activity_id' => $this->parent->id, 'target_value' => 100, 'responsible_user_id' => $this->lead->id]);
        $this->kpi = $this->kpi($this->employee);
        $this->task = $this->task($this->staff, $this->kpi);
    }

    private function person(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));
        }

        return $user;
    }

    private function employ(User $user, User $supervisor): Employee
    {
        return Employee::updateOrCreate(['user_id' => $user->id], ['employee_number' => 'E-'.$user->id, 'supervisor_user_id' => $supervisor->id, 'status' => 'active']);
    }

    private function kpi(Employee $employee, array $extra = []): StaffKpi
    {
        return StaffKpi::create($extra + ['employee_id' => $employee->id, 'kra' => 'Placement', 'title' => 'Placements KPI', 'weight' => 100, 'status' => 'approved', 'activity_id' => $this->child->id, 'target_value' => 40, 'unit' => 'women']);
    }

    private function task(User $user, ?StaffKpi $kpi, array $extra = []): Task
    {
        return Task::create($extra + ['title' => 'Meet employers', 'assigned_to' => $user->id, 'created_by' => $user->id, 'staff_kpi_id' => $kpi?->id, 'due_date' => '2027-02-03', 'priority' => 'medium', 'status' => 'not_started']);
    }

    private function send(User $user, array $row, bool $submit = true, string $week = self::WEEK, ?Task $task = null)
    {
        return $this->actingAs($user)->put(route('staff.weekly.save'), ['week' => $week, 'submit' => $submit ? 1 : 0, 'challenges' => 'Few employers', 'items' => [($task ?? $this->task)->id => $row]]);
    }

    private const DONE = ['task_status' => 'completed', 'estimated_hours' => 6, 'deliverable' => 'Three offers', 'achievement' => 'Placed ten women', 'achieved_value' => 10, 'evidence' => 'Register'];

    public function test_an_accepted_report_counts_once_from_kpi_to_organization(): void
    {
        $this->actingAs($this->staff)->get(route('staff.weekly.index', ['week' => self::WEEK]))->assertOk()->assertSee('Meet employers')->assertSee('Submit report');
        $this->send($this->staff, ['achievement' => ''] + self::DONE)->assertSessionHasErrors('report');
        $this->send($this->staff, ['evidence' => ''] + self::DONE)->assertSessionHasErrors('report');
        $this->send($this->staff, self::DONE)->assertSessionHasNoErrors();
        $report = WeeklyReport::sole();
        $this->assertSame(['submitted', 1], [$report->status, $report->items()->count()]);
        // The task was updated from the report, so it is not done twice.
        $this->assertSame(['completed', 'Placed ten women'], [$this->task->fresh()->status, $this->task->fresh()->outcome]);
        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('title', 'Weekly report to review')->exists());
        $this->assertNull($this->kpi->fresh()->achieved_value);

        // Frozen, whatever happens to the task.
        $this->task->update(['title' => 'Renamed', 'due_date' => '2027-03-20']);
        $this->send($this->staff, self::DONE)->assertForbidden();
        $this->actingAs($this->lead)->get(route('staff.weekly.team', ['week' => self::WEEK]))->assertOk()->assertSee('Stella Staff')->assertSee('Review');
        $this->get(route('staff.weekly.show', $report))->assertOk()->assertSee('Meet employers')->assertDontSee('Renamed')->assertSee('Accept report');

        $this->post(route('staff.weekly.review', $report), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->post(route('staff.weekly.review', $report), ['decision' => 'accept'])->assertForbidden();
        $this->assertEquals([10, 10, 10], [(float) $this->kpi->fresh()->achieved_value, (float) $this->child->fresh()->progress_percent, (float) $this->parent->fresh()->achieved_value]);
        $this->assertEquals([5, 'in_progress'], [(float) $this->parent->fresh()->progress_percent, $this->child->fresh()->status]);

        // Results outside staff KPIs are added; the next accepted week adds to both.
        $this->put(route('admin.planning.deliverables.report', $this->child), ['achieved_value' => 5])->assertSessionHasNoErrors();
        $this->assertEquals([15, 15], [(float) $this->child->fresh()->achieved_value, (float) $this->parent->fresh()->achieved_value]);
        $next = $this->task($this->staff, $this->kpi, ['due_date' => '2027-02-09']);
        $this->travelTo('2027-02-12 09:00:00');
        $this->send($this->staff, ['achieved_value' => 7] + self::DONE, true, '2027-02-08', $next)->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->post(route('staff.weekly.review', WeeklyReport::latest('id')->first()), ['decision' => 'accept']);
        $this->assertEquals([17, 22], [(float) $this->kpi->fresh()->achieved_value, (float) $this->parent->fresh()->achieved_value]);

        // Returning an accepted report takes its results out again.
        $this->post(route('staff.weekly.review', $report), ['decision' => 'return'])->assertSessionHasErrors('review_comment');
        $this->post(route('staff.weekly.review', $report), ['decision' => 'return', 'review_comment' => 'Wrong number'])->assertSessionHasNoErrors();
        $this->assertEquals([7, 12], [(float) $this->kpi->fresh()->achieved_value, (float) $this->parent->fresh()->achieved_value]);
        $this->actingAs($this->staff)->get(route('staff.weekly.index', ['week' => self::WEEK]))->assertOk()->assertSee('Wrong number')->assertSee('Submit report');
    }

    public function test_only_the_person_and_the_current_supervisor_read_a_report(): void
    {
        $this->send($this->staff, self::DONE + ['file' => [UploadedFile::fake()->create('offers.pdf', 20, 'application/pdf'), UploadedFile::fake()->create('second.pdf', 5, 'application/pdf')]])->assertSessionHasNoErrors();
        $item = \App\Models\WeeklyReportItem::whereNotNull('evidence_path')->sole();
        $more = route('staff.weekly.evidence', [$item, 'more' => $item->furtherFiles()->sole()->id]);
        $this->actingAs($this->staff)->get($more)->assertOk();
        $report = WeeklyReport::sole();
        $item = $report->items()->sole();
        $new = $this->person('Nina New');
        foreach ([$this->person('Hana Hr', 'hr'), $this->person('Adam Admin', 'super-administrator'), $this->person('Sid Stranger'), $new] as $other) {
            $this->actingAs($other)->get(route('staff.weekly.show', $report))->assertForbidden();
            $this->get(route('staff.weekly.evidence', $item))->assertForbidden();
            $this->get(route('staff.weekly.pdf', $report))->assertForbidden();
            $this->post(route('staff.weekly.review', $report), ['decision' => 'accept'])->assertForbidden();
        }
        $this->actingAs($this->staff)->post(route('staff.weekly.review', $report), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->lead)->get(route('staff.weekly.evidence', $item))->assertOk()->assertDownload('offers.pdf');
        $this->get(route('staff.weekly.pdf', $report))->assertOk();

        $this->employee->update(['supervisor_user_id' => $new->id]);
        $this->get(route('staff.weekly.show', $report))->assertForbidden();
        $this->actingAs($new)->get(route('staff.weekly.show', $report))->assertOk();
        $this->actingAs($this->staff)->post(route('staff.weekly.withdraw', $report))->assertSessionHasNoErrors();
        $this->actingAs($new)->get(route('staff.weekly.show', $report))->assertForbidden();
    }

    public function test_hr_sees_only_who_has_submitted_and_never_the_director(): void
    {
        $director = $this->person('Dora Director', 'executive-director');
        $chair = $this->person('Carol Chair', 'board-chair');
        $kpi = $this->kpi($this->employ($director, $this->lead), ['title' => 'Secret KPI']);
        $this->send($director, self::DONE, true, self::WEEK, $this->task($director, $kpi, ['title' => 'Secret task']))->assertSessionHasNoErrors();
        $report = WeeklyReport::sole();
        $this->actingAs($this->lead)->get(route('staff.weekly.show', $report))->assertForbidden();
        $this->get(route('staff.weekly.team'))->assertOk()->assertDontSee('Dora Director');
        $this->get(route('staff.weekly.status'))->assertForbidden();
        $this->actingAs($this->person('Hana Hr', 'hr'))->get(route('staff.weekly.status'))->assertOk()->assertSee('Stella Staff')->assertDontSee('Dora Director')->assertDontSee('Meet employers');
        $this->get(route('staff.weekly.status', ['export' => 'csv']))->assertOk();
        $this->actingAs($chair)->get(route('staff.weekly.show', $report))->assertOk()->assertSee('Secret task');
        $this->post(route('staff.weekly.review', $report), ['decision' => 'accept'])->assertSessionHasNoErrors();
        // Counted for the Director, and kept out of the department's figures.
        $this->assertEquals([10, null], [(float) $kpi->fresh()->achieved_value, $this->child->fresh()->achieved_value]);
    }

    public function test_reports_open_in_a_dialog_over_their_list(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $open = 'id="recordModal"';
        $this->actingAs($this->staff)->get(route('staff.weekly.index'))->assertOk()->assertSee('01 Feb to 07 Feb 2027')->assertSee('This week')->assertDontSee($open, false)->assertDontSee('Meet employers');
        $week = route('staff.weekly.index', ['week' => self::WEEK]);
        $this->get($week)->assertOk()->assertSee('My weeks')->assertSee($open, false)->assertSee('Add activity');
        $this->get($week.'&modal=1', $ajax)->assertOk()->assertSee($open, false)->assertDontSee('My weeks')->assertDontSee('<html', false);
        $this->get(route('staff.weekly.index', ['week' => 'nonsense']))->assertOk();

        // Saving keeps the report open; sending it goes back to the list.
        $this->send($this->staff, self::DONE, false)->assertRedirect($week);
        $this->send($this->staff, self::DONE)->assertRedirect(route('staff.weekly.index'));
        $report = WeeklyReport::sole();
        $this->get($week)->assertSee('Take back to change')->assertDontSee('Submit report');
        // The address in the notification opens the same dialog over the person's own list.
        $this->get(route('staff.weekly.show', $report))->assertOk()->assertSee('My weeks')->assertSee('Take back to change')->assertDontSee('Accept report');

        $this->actingAs($this->lead)->get(route('staff.weekly.show', $report))->assertOk()->assertSee('Weekly reports to review')->assertSee($open, false)->assertSee('Accept report')->assertSee('Few employers');
        $this->get(route('staff.weekly.show', $report).'?modal=1', $ajax)->assertOk()->assertSee('Accept report')->assertDontSee('Weekly reports to review');
        $this->post(route('staff.weekly.review', $report), ['decision' => 'return', 'review_comment' => 'Add names'])->assertRedirect(route('staff.weekly.team', ['week' => self::WEEK]));
        $this->actingAs($this->staff)->get(route('staff.weekly.show', $report))->assertOk()->assertSee('Add names')->assertSee('Submit report');
    }

    public function test_my_weeks_show_what_is_missing_and_the_cards_count_it(): void
    {
        $this->send($this->staff, self::DONE);
        $this->actingAs($this->lead)->post(route('staff.weekly.review', WeeklyReport::sole()), ['decision' => 'accept']);
        // Two weeks pass without a report; one of them was leave.
        $this->travelTo('2027-02-24 09:00:00');
        \App\Models\LeaveRequest::create(['employee_id' => $this->employee->id, 'leave_type_id' => \App\Models\LeaveType::firstOrCreate(['name' => 'Annual Leave'], ['code' => 'ANNUAL', 'is_active' => true])->id, 'start_date' => '2027-02-15', 'end_date' => '2027-02-19', 'days_requested' => 5, 'reason' => 'Rest', 'status' => \App\Models\LeaveRequest::STATUS_HR_APPROVED]);
        $weeks = app(\App\Services\WeeklyReportService::class)->weeksOf($this->staff);
        $this->assertSame(['2027-03-01' => 'draft', '2027-02-22' => 'draft', '2027-02-15' => 'leave', '2027-02-08' => 'overdue', '2027-02-01' => 'accepted'], $weeks->mapWithKeys(fn ($w) => [$w['monday']->toDateString() => $w['state']])->all());
        $this->actingAs($this->staff)->get(route('staff.weekly.index'))->assertOk()->assertSee('1 overdue')->assertSee('1 of 1 report')->assertSee('100%')->assertSee('Due Friday 26 Feb');
        // Somebody who has never written one: last week, this week and next week.
        $this->employ($new = $this->person('Nina New'), $this->lead);
        $this->assertSame(['draft', 'draft', 'overdue'], app(\App\Services\WeeklyReportService::class)->weeksOf($new)->pluck('state')->all());
    }

    public function test_units_and_shared_results_are_not_added_up_wrongly(): void
    {
        $this->kpi->update(['unit' => 'reports']);
        $this->send($this->staff, self::DONE);
        $this->actingAs($this->lead)->post(route('staff.weekly.review', WeeklyReport::sole()), ['decision' => 'accept']);
        $this->assertNull($this->child->fresh()->achieved_value);
        $this->kpi->fresh()->update(['unit' => 'women']);
        $this->assertEquals(10, (float) $this->child->fresh()->achieved_value);
        $this->kpi->fresh()->update(['counts_in_plan' => false]);
        $this->assertEquals([10, 0, 0], [(float) $this->kpi->fresh()->achieved_value, (float) $this->child->fresh()->achieved_value, (float) $this->parent->fresh()->achieved_value]);
        // Moving the KPI moves its results.
        $this->kpi->fresh()->update(['counts_in_plan' => true]);
        $other = $this->child->replicate(['achieved_value', 'other_achieved'])->fill(['title' => 'Mbale', 'progress_percent' => 0, 'status' => 'not_started']);
        $other->save();
        $this->kpi->fresh()->update(['activity_id' => $other->id]);
        $this->assertEquals([0, 10], [(float) $this->child->fresh()->achieved_value, (float) $other->fresh()->achieved_value]);
    }

    public function test_other_peoples_tasks_and_early_reports_are_refused(): void
    {
        $foreign = $this->task($this->lead, null, ['title' => 'Not mine']);
        $this->send($this->staff, self::DONE, false, self::WEEK, $foreign)->assertSessionHasNoErrors();
        $this->assertSame([0, 'not_started'], [WeeklyReport::sole()->items()->count(), $foreign->fresh()->status]);
        $next = $this->task($this->staff, null, ['due_date' => '2027-02-10']);
        $this->send($this->staff, ['deliverable' => 'Draft plan', 'estimated_hours' => 3], false, '2027-02-08', $next)->assertSessionHasNoErrors();
        $this->get(route('staff.weekly.index', ['week' => '2027-02-08']))->assertOk()->assertSee('Draft plan')->assertSee('Save plan');
        $this->send($this->staff, self::DONE, true, '2027-02-08', $next)->assertSessionHasErrors('report');

        // Planned work stays in its week when the task is moved; without a KPI no result is taken.
        $next->update(['due_date' => '2027-02-17', 'status' => 'in_progress']);
        $this->get(route('staff.weekly.index', ['week' => '2027-02-08']))->assertSee('Three offers');
        $this->assertNull(WeeklyReport::whereDate('week_start', '2027-02-08')->sole()->items()->sole()->achieved_value);
        // A task given to somebody else, with nothing to report, does not block the report.
        $this->travelTo('2027-02-19 18:00:00');
        $given = $this->task($this->staff, null, ['due_date' => '2027-02-16']);
        $this->send($this->staff, ['deliverable' => 'x'], false, '2027-02-15', $given);
        $given->update(['assigned_to' => $this->lead->id]);
        $this->send($this->staff, self::DONE, true, '2027-02-15', $next)->assertSessionHasNoErrors();
        $this->assertSame('submitted', WeeklyReport::whereDate('week_start', '2027-02-15')->sole()->status);
    }

    public function test_monthly_targets_add_up_and_change_only_with_approval(): void
    {
        $data = ['kra' => 'Placement', 'title' => 'Placements KPI', 'weight' => 100, 'target_value' => 40, 'unit' => 'women', 'activity_id' => $this->child->id];
        $this->actingAs($this->staff)->put(route('staff.kpis.update', $this->kpi), $data + ['reason' => 'Plan', 'milestones' => ['2027-02' => 10, '2027-03' => 20, '2027-04' => '']])->assertSessionHasErrors('milestones');
        $this->put(route('staff.kpis.update', $this->kpi), $data + ['reason' => 'Plan', 'milestones' => ['2027-02' => 10, '2027-03' => 10, '2027-04' => 20]])->assertSessionHasNoErrors();
        $this->assertNull($this->kpi->fresh()->milestones);
        $this->actingAs($this->lead)->get(route('staff.kpis.index'))->assertOk()->assertSee('Feb 2027: 10');
        $this->post(route('admin.planning.changes.decide', $this->kpi->changes()->sole()), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals(['2027-02' => 10, '2027-03' => 10, '2027-04' => 20], $this->kpi->fresh()->milestones);

        // The same months again are no change, and a new target alone would no longer add up.
        $this->actingAs($this->staff)->put(route('staff.kpis.update', $this->kpi), $data + ['reason' => 'x', 'milestones' => ['2027-04' => '20', '2027-02' => '10.0', '2027-03' => '10']])->assertSessionHasErrors('reason');
        $this->actingAs($this->lead)->put(route('staff.kpis.target.update', $this->kpi), ['target' => '50', 'reason' => 'More'])->assertSessionHasErrors('milestones');

        $this->send($this->staff, self::DONE);
        $this->actingAs($this->lead)->post(route('staff.weekly.review', WeeklyReport::sole()), ['decision' => 'accept']);
        $this->actingAs($this->staff)->get(route('staff.kpis.index'))->assertOk()->assertSee('Q1 2027')->assertSee('Accepted so far: 10 of 40')
            ->assertSee('<input id="kpi-new-title" name="title" value=""', false);
        $this->get(route('staff.weekly.index', ['week' => self::WEEK]))->assertOk()->assertSee('10 of 10')->assertSee('10 of 20');
    }

    public function test_the_latest_figure_counts_for_level_targets(): void
    {
        $this->kpi->update(['target_type' => 'level']);
        $this->send($this->staff, ['achieved_value' => 30] + self::DONE);
        $this->actingAs($this->lead)->post(route('staff.weekly.review', WeeklyReport::sole()), ['decision' => 'accept']);
        $next = $this->task($this->staff, $this->kpi, ['due_date' => '2027-02-09']);
        $this->travelTo('2027-02-14 09:00:00');
        $this->send($this->staff, ['achieved_value' => 25] + self::DONE, true, '2027-02-08', $next);
        $late = WeeklyReport::latest('id')->first();
        $this->assertTrue($late->isLate());
        $this->actingAs($this->lead)->post(route('staff.weekly.review', $late), ['decision' => 'accept']);
        $this->assertEquals([25, null], [(float) $this->kpi->fresh()->achieved_value, $this->child->fresh()->achieved_value]);
    }

    public function test_the_friday_email_says_whether_the_report_came_in(): void
    {
        $this->artisan('tasks:send-weekly-reports')->assertSuccessful();
        Mail::assertSent(SystemMail::class, fn ($m) => $m->hasTo($this->lead->email) && str_contains(implode(' ', $m->lines), 'has not been submitted yet'));
        $this->send($this->staff, self::DONE);
        auth()->logout();
        $this->artisan('tasks:send-weekly-reports', ['--force' => true])->assertSuccessful();
        Mail::assertSent(SystemMail::class, fn ($m) => $m->hasTo($this->lead->email) && str_contains(implode(' ', $m->lines), 'waits for your review') && $m->actionUrl === route('staff.weekly.show', WeeklyReport::sole()));
    }

    public function test_the_app_writes_submits_and_reviews_a_report(): void
    {
        $api = '/api/v1/workspace/weekly-reports';
        $second = $this->task($this->staff, null, ['title' => 'Write the brief', 'due_date' => '2027-02-04']);
        Sanctum::actingAs($this->staff);
        $this->getJson('/api/v1/workspace/home')->assertOk()->assertJsonPath('access.weekly_reports', true)->assertJsonPath('access.team_weekly_reports', false);
        $this->getJson($api)->assertOk()->assertJsonPath('report.week', self::WEEK)->assertJsonPath('report.id', null)->assertJsonPath('report.editable', true)
            ->assertJsonCount(2, 'report.items')->assertJsonPath('report.items.0.countable', true)->assertJsonPath('reviewers', 'Lena Lead')->assertJsonPath('targets.0.title', 'Placements KPI');

        // One activity at a time, with a file.
        $this->postJson($api, ['week' => self::WEEK, 'items' => [$this->task->id => ['estimated_hours' => 500]]])->assertStatus(422)->assertJsonValidationErrors("items.{$this->task->id}.estimated_hours");
        $this->post($api, ['week' => self::WEEK, 'items' => [$this->task->id => ['evidence' => ''] + self::DONE + ['file' => UploadedFile::fake()->create('offers.pdf', 20, 'application/pdf')]]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('report.items.0.evidence_name', 'offers.pdf')->assertJsonPath('report.items.0.status', 'completed');
        $this->postJson($api, ['week' => self::WEEK, 'challenges' => 'Few employers'])->assertOk()->assertJsonPath('report.challenges', 'Few employers');

        // A task never opened in the app is not left out silently.
        $this->postJson("$api/submit", ['week' => self::WEEK])->assertStatus(422)->assertJsonPath('errors.report.0', 'Say what was achieved, or why it was not done, for: Write the brief.');
        $this->postJson($api, ['week' => self::WEEK, 'items' => [$second->id => ['achievement' => 'Half written']]])->assertOk();
        // Finished afterwards from the task list: the report follows.
        $second->update(['status' => 'completed']);
        $this->postJson("$api/submit", ['week' => self::WEEK])->assertOk()->assertJsonPath('message', 'Weekly report submitted to Lena Lead.');
        $report = WeeklyReport::sole();
        $this->assertSame(['completed', 'completed'], $report->items()->pluck('task_status')->all());
        $first = $report->items()->where('task_id', $this->task->id)->sole();
        $this->assertSame([10.0, 'offers.pdf', 'Placed ten women', 'Three offers'], [(float) $first->achieved_value, $first->evidence_name, $first->achievement, $first->deliverable]);
        $this->postJson($api, ['week' => self::WEEK, 'challenges' => 'Changed'])->assertForbidden();
        $this->postJson("$api/submit", ['week' => self::WEEK])->assertForbidden();
        $this->getJson("$api/team")->assertForbidden();
        $this->postJson("$api/{$report->id}/review", ['decision' => 'accept'])->assertForbidden();

        foreach ([$this->person('Hana Hr', 'hr'), $this->person('Adam Admin', 'super-administrator')] as $other) {
            Sanctum::actingAs($other);
            $this->getJson("$api/{$report->id}")->assertForbidden();
        }

        Sanctum::actingAs($this->lead);
        $this->getJson('/api/v1/workspace/home')->assertJsonPath('access.team_weekly_reports', true);
        $this->getJson("$api/team")->assertOk()->assertJsonPath('people.0.report_id', $report->id)->assertJsonPath('people.0.state_label', 'Awaiting review');
        $this->getJson("$api/team?week=2027-02-08")->assertOk()->assertJsonPath('people.0.report_id', null)->assertJsonPath('older.0.report_id', $report->id);
        $this->getJson("$api/{$report->id}")->assertOk()->assertJsonPath('report.mine', false)->assertJsonPath('report.can_accept', true)->assertJsonPath('report.items.0.achieved_value', 10);
        $this->postJson("$api/{$report->id}/review", ['decision' => 'return'])->assertStatus(422)->assertJsonValidationErrors('review_comment');
        $this->postJson("$api/{$report->id}/review", ['decision' => 'accept'])->assertOk();
        $this->assertSame(10.0, (float) $this->kpi->fresh()->achieved_value);

        Sanctum::actingAs($this->staff);
        $this->postJson("$api/{$report->id}/withdraw")->assertForbidden();
        $this->getJson("$api?week=2027-02-08")->assertOk()->assertJsonPath('report.future', true)->assertJsonPath('report.id', null);
    }
}
