<?php

namespace Tests\Feature;

use App\Console\Commands\SendDailyStaffReminders;
use App\Models\Activity;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Department;
use App\Models\Employee;
use App\Models\OperationsRecord;
use App\Models\Role;
use App\Models\StaffKpi;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\Workplan;
use App\Services\Dashboard\StaffWorkspaceService;
use App\Services\StaffTaskService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Management actions tied to plans, appraisals filled from accepted weekly reports, and planning reminders. */
class ActionsAndQuarterlyAppraisalTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;
    private User $staff;
    private Employee $employee;
    private Department $department;
    private Workplan $plan;
    private Activity $deliverable;
    private AppraisalCycle $q1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-24 09:00:00'); // Wednesday
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        $this->lead = $this->person('Lena Lead');
        $this->staff = $this->person('Stella Staff');
        $this->department = Department::create(['name' => 'Delivery', 'code' => 'DLV', 'head_user_id' => $this->lead->id, 'is_active' => true]);
        $this->employee = Employee::updateOrCreate(['user_id' => $this->staff->id], ['employee_number' => 'E-1', 'supervisor_user_id' => $this->lead->id, 'department_id' => $this->department->id, 'status' => 'active']);
        $this->plan = Workplan::create(['level' => 'department', 'department_id' => $this->department->id, 'title' => 'Delivery 2027', 'financial_year' => '2027', 'period_type' => 'annual', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'approved']);
        $this->deliverable = $this->plan->activities()->create(['title' => 'Women placed', 'status' => 'not_started', 'end_date' => '2027-11-30', 'unit' => 'women', 'target_value' => 100, 'responsible_user_id' => $this->staff->id]);
        $this->q1 = AppraisalCycle::create(['name' => 'Q1 2027', 'cycle_type' => 'quarterly', 'start_date' => '2027-01-01', 'end_date' => '2027-03-31']);
    }

    private function person(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));
        }

        return $user;
    }

    private function kpi(array $extra = []): StaffKpi
    {
        return StaffKpi::create($extra + ['employee_id' => $this->employee->id, 'kra' => 'Placement', 'title' => 'Placements', 'weight' => 60, 'status' => 'approved', 'target_value' => 40, 'unit' => 'women', 'milestones' => ['2027-01' => 5, '2027-03' => 10, '2027-05' => 25]]);
    }

    private function report(string $week, ?StaffKpi $kpi, ?float $value, string $status = 'accepted', string $achievement = 'Placed women'): WeeklyReport
    {
        $report = WeeklyReport::create(['user_id' => $this->staff->id, 'week_start' => $week, 'status' => $status, 'submitted_at' => now()]);
        $report->items()->create(['title' => 'Work of '.$week, 'staff_kpi_id' => $kpi?->id, 'achievement' => $achievement, 'achieved_value' => $value, 'evidence' => 'Register', 'task_status' => 'completed']);

        return $report;
    }

    private function start(): Appraisal
    {
        $this->actingAs($this->staff)->post(route('staff.kpis.quarters.start', $this->q1))->assertRedirect();

        return Appraisal::sole();
    }

    private function work(User $user): array
    {
        return array_column(app(StaffWorkspaceService::class)->myWork($user), 'value', 'label');
    }

    private function act(OperationsRecord $record, string $action, array $data = [])
    {
        return $this->post(route('admin.operations.records.act', $record), ['action' => $action] + $data);
    }

    public function test_an_action_keeps_its_decision_and_deliverable(): void
    {
        $other = $this->person('Omar Other');
        $monitor = $this->person('Mona Monitor', 'pm-team-lead');
        $monitor->roles()->first()->permissions()->syncWithoutDetaching(\App\Models\Permission::where('slug', 'planning.monitor')->pluck('id'));
        $new = ['kind' => 'action', 'category' => 'Management decision', 'title' => 'Sign employers', 'priority' => 'high', 'due_date' => '2027-03-26', 'owner_user_id' => $this->staff->id, 'department_id' => $this->department->id, 'decision' => 'Focus on Kampala'];
        $this->actingAs($this->staff)->post(route('admin.operations.records.store'), $new)->assertForbidden();
        $this->get(route('admin.planning.actions.index'))->assertOk()->assertDontSee('Add action');
        $draft = Workplan::create(['level' => 'department', 'department_id' => $this->department->id, 'title' => 'Draft', 'financial_year' => '2028', 'period_type' => 'annual', 'start_date' => '2028-01-01', 'end_date' => '2028-12-31', 'status' => 'draft']);
        $hidden = $draft->activities()->create(['title' => 'Not approved', 'status' => 'not_started']);
        $this->actingAs($this->lead)->get(route('admin.planning.actions.index'))->assertOk()->assertSee('Add action')->assertSee('Women placed')->assertDontSee('Not approved');
        $this->post(route('admin.operations.records.store'), ['activity_id' => $hidden->id] + $new)->assertSessionHasErrors('activity_id');
        $this->post(route('admin.operations.records.store'), ['activity_id' => $this->deliverable->id] + $new)->assertSessionHasNoErrors();
        $this->post(route('admin.operations.records.store'), ['title' => 'Unlinked action'] + $new)->assertSessionHasNoErrors();
        $record = OperationsRecord::where('title', 'Sign employers')->sole();
        $this->assertSame(['in_progress', 'Focus on Kampala', $this->deliverable->id], [$record->status, $record->decision, $record->activity_id]);
        $this->get(route('admin.planning.workplans.show', $this->plan))->assertOk()->assertSee('1 open action');

        $this->actingAs($this->staff);
        $this->act($record, 'note', ['note' => 'Two employers met'])->assertSessionHasNoErrors();
        $this->act($record, 'link', ['decision' => 'Changed'])->assertForbidden();
        $this->get(route('admin.planning.actions.index'))->assertSee('Two employers met')->assertSee('Focus on Kampala');
        $this->get(route('admin.operations.records.show', $record))->assertOk()->assertSee('Women placed')->assertDontSee('act-link');

        // Monitors read what serves a plan and change nothing; others see nothing.
        $this->actingAs($monitor)->get(route('admin.planning.actions.index'))->assertOk()->assertSee('Sign employers')->assertDontSee('Unlinked action')->assertDontSee('Add action');
        $this->get(route('admin.operations.records.show', $record))->assertOk()->assertDontSee('Add note or file');
        $this->act($record, 'note', ['note' => 'x'])->assertForbidden();
        $this->act($record, 'complete', ['note' => 'x'])->assertForbidden();
        $this->actingAs($other)->get(route('admin.planning.actions.index'))->assertOk()->assertDontSee('Sign employers');
        $this->get(route('admin.operations.records.show', $record))->assertForbidden();

        $this->actingAs($this->lead)->get(route('admin.operations.records.show', $record))->assertOk()->assertSee('act-link');
        $this->act($record, 'link', ['decision' => 'Focus on Mbale'])->assertSessionHasNoErrors();
        $this->assertSame(['Focus on Mbale', null], [$record->fresh()->decision, $record->fresh()->activity_id]);
        $this->travelTo('2027-03-29 09:00:00');
        $this->get(route('admin.planning.actions.index', ['status' => 'overdue']))->assertOk()->assertSee('Sign employers');
        $this->get(route('admin.planning.actions.index', ['export' => 'csv', 'status' => 'all']))->assertOk();
    }

    public function test_an_appraisal_takes_targets_weights_and_results_from_the_quarter(): void
    {
        $kpi = $this->kpi();
        $level = $this->kpi(['title' => 'Satisfaction', 'weight' => 20, 'target_type' => 'level', 'target_value' => 90, 'unit' => '%', 'milestones' => ['2027-02' => 70, '2027-03' => 80, '2027-12' => 90]]);
        $this->report('2026-12-28', $kpi, 4); // Friday 1 January: the first week of the quarter
        $this->report('2027-02-01', $level, 60);
        $this->report('2027-02-08', $level, 65);
        $this->report('2027-03-01', $kpi, 5, 'accepted', 'Five women started work');
        $waiting = $this->report('2027-03-15', $kpi, 3, 'submitted');
        $this->report('2027-03-29', $kpi, 50); // Friday 2 April: next quarter

        $appraisal = $this->start();
        $kra = $appraisal->kras()->sole();
        $row = fn ($k) => $kra->kpis()->where('staff_kpi_id', $k->id)->sole();
        $this->assertEquals(['15', 15, '9', 9, 75], [$row($kpi)->target, $row($kpi)->target_value, $row($kpi)->actual_achievement, $row($kpi)->achieved_value, $row($kpi)->weight]);
        $this->assertEquals(['80', '65', 25], [$row($level)->target, $row($level)->actual_achievement, $row($level)->weight]);
        $this->assertEquals(100, $kra->weight); // the plan holds 80 so far; the proportions stay
        $this->get(route('staff.performance.show', $appraisal))->assertOk()->assertSee('Five women started work')->assertSee('From accepted weekly reports')->assertDontSee('Work of 2027-03-29');

        // What comes from the plan cannot be typed over or left out.
        $form = ['kras' => [['id' => $kra->id, 'title' => 'Easier', 'weight' => 10, 'kpis' => [['id' => $row($kpi)->id, 'title' => 'Easier', 'target' => '1', 'actual_achievement' => '99', 'weight' => 5, 'employee_score' => 4]]]]];
        $this->put(route('staff.performance.employee.save', $appraisal), $form)->assertSessionHasNoErrors();
        $this->assertSame(2, $kra->kpis()->count());
        $this->assertEquals(['Placements', '15', '9', 75, 4, 'Placement', 100], [$row($kpi)->title, $row($kpi)->target, $row($kpi)->actual_achievement, $row($kpi)->weight, $row($kpi)->employee_score, $kra->fresh()->title, $kra->fresh()->weight]);
        $form['kras'][0]['kpis'][] = ['title' => 'My own', 'weight' => 20];
        $this->put(route('staff.performance.employee.save', $appraisal), $form)->assertSessionHasErrors('kras');
        $this->put(route('staff.performance.employee.save', $appraisal), ['achievements' => 'More'])->assertSessionHasNoErrors();
        $this->assertSame(2, $kra->kpis()->count());
        $this->post(route('staff.performance.employee.submit', $appraisal))->assertSessionMissing('error');
        $this->assertSame('submitted', $appraisal->fresh()->status);

        // A report accepted during the review still counts; the target is settled.
        $kpi->update(['milestones' => ['2027-01' => 20, '2027-05' => 20]]);
        $this->actingAs($this->lead)->post(route('staff.weekly.review', $waiting), ['decision' => 'accept']);
        $this->get(route('staff.performance.show', $appraisal))->assertOk()->assertSee('Achieved: 12')->assertSee('Five women started work');
        $this->assertEquals(['12', '15'], [$row($kpi)->actual_achievement, $row($kpi)->target]);

        // After the review the appraisal keeps its own copy.
        $this->post(route('staff.performance.review.complete', $appraisal));
        $this->post(route('staff.weekly.review', $waiting), ['decision' => 'return', 'review_comment' => 'Wrong']);
        $this->get(route('staff.performance.show', $appraisal))->assertOk();
        $this->assertEquals('12', $row($kpi)->actual_achievement);
        $this->actingAs($this->person('Hana Hr', 'hr'))->get(route('staff.performance.show', $appraisal))->assertDontSee('Five women started work');
    }

    public function test_an_open_appraisal_follows_the_reports_and_keeps_typed_results(): void
    {
        $kpi = $this->kpi(['weight' => 100, 'milestones' => null]);
        $appraisal = $this->start();
        $kra = $appraisal->kras()->sole();
        $row = fn () => $kra->kpis()->sole();
        $this->assertSame(['40', null], [$row()->target, $row()->actual_achievement]);
        $form = ['kras' => [['id' => $kra->id, 'title' => 'x', 'weight' => 1, 'kpis' => [['id' => $row()->id, 'title' => 'x', 'weight' => 1, 'actual_achievement' => 'About 8']]]]];
        $this->put(route('staff.performance.employee.save', $appraisal), $form)->assertSessionHasNoErrors();
        $this->assertSame('About 8', $row()->actual_achievement);
        $report = $this->report('2027-03-01', $kpi, 8);
        $this->get(route('staff.performance.show', $appraisal))->assertOk();
        $this->assertSame('8', $row()->actual_achievement);
        $report->update(['status' => 'returned']);
        $this->get(route('staff.performance.show', $appraisal))->assertOk();
        $this->assertNull($row()->actual_achievement);
        // A KPI taken out of the plan can be taken out of the appraisal.
        $kpi->delete();
        $this->put(route('staff.performance.employee.save', $appraisal), ['achievements' => 'x']);
        $this->assertSame(0, $appraisal->kras()->count());
    }

    public function test_planning_work_shows_up_in_the_morning_reminder(): void
    {
        $this->assertSame([], array_intersect_key($this->work($this->staff), ['My weekly report late or returned' => 1, 'My appraisals to complete or confirm' => 1]));
        $kpi = $this->kpi(['weight' => 100]);
        WeeklyReport::create(['user_id' => $this->lead->id, 'week_start' => '2027-03-08', 'status' => 'draft']); // weekly reports are in use
        $this->deliverable->update(['end_date' => '2027-03-30']);
        $mine = $this->work($this->staff);
        $this->assertSame([1, 1, 1], [$mine['My weekly report late or returned'], $mine['My appraisals to complete or confirm'], $mine['Work plan deliverables late or due this week']]);
        $this->assertSame(1, $this->work($this->lead)['Team weekly reports missing']);
        $text = app(SendDailyStaffReminders::class)->reminderFor($this->staff, app(StaffTaskService::class), app(StaffWorkspaceService::class))['message'];
        $this->assertStringContainsString('1 × my weekly report late or returned', $text);

        $this->report('2027-03-15', $kpi, 3, 'submitted');
        $this->assertArrayNotHasKey('My weekly report late or returned', $this->work($this->staff));
        $kpi->update(['status' => 'submitted']);
        $lead = $this->work($this->lead);
        $this->assertArrayNotHasKey('Team weekly reports missing', $lead);
        $this->assertSame([1, 1], [$lead['Weekly reports to review'], $lead['Team KPIs to approve']]);
        $text = app(SendDailyStaffReminders::class)->reminderFor($this->lead, app(StaffTaskService::class), app(StaffWorkspaceService::class))['message'];
        $this->assertStringContainsString('team KPIs to approve', $text);

        // HR hears how many appraisals are late, not whose KPIs say what.
        Appraisal::create(['appraisal_cycle_id' => $this->q1->id, 'employee_id' => $this->employee->id, 'manager_user_id' => $this->lead->id, 'status' => 'meeting_pending']);
        $this->q1->update(['manager_review_due' => '2027-03-20']);
        $this->assertSame(1, $this->work($this->person('Hana Hr', 'hr'))['Staff appraisals past their due date']);
        $this->assertSame(1, $this->work($this->lead)['Appraisal meetings and confirmations to do']);
        $this->assertArrayNotHasKey('My appraisals to complete or confirm', $this->work($this->staff));
    }

    public function test_the_same_change_waits_for_the_person_who_decides(): void
    {
        $kpi = $this->kpi(['weight' => 100, 'milestones' => null]);
        $this->actingAs($this->staff)->put(route('staff.kpis.update', $kpi), ['kra' => 'Placement', 'title' => 'New title', 'weight' => 100, 'target_value' => 40, 'unit' => 'women', 'reason' => 'Clearer'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->work($this->lead)['KPI changes to decide']);
        $this->assertArrayNotHasKey('KPI changes to decide', $this->work($this->staff));
        $this->assertArrayNotHasKey('KPI changes to decide', $this->work($this->person('Hana Hr', 'hr')));
    }
}
