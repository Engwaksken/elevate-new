<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Indicator;
use App\Models\IndicatorResult;
use App\Models\PlanChange;
use App\Models\Role;
use App\Models\StaffKpi;
use App\Models\StrategicObjective;
use App\Models\StrategicPlan;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Workplan;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Strategic plan → organizational work plan → departmental work plan → KPI, and changes after approval. */
class PlanningFrameworkTest extends TestCase
{
    use RefreshDatabase;

    private User $director;
    private User $ops;
    private User $chair;
    private User $lead;
    private User $staff;
    private User $stranger;
    private Department $department;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 09:00:00');
        $this->seed(RolePermissionSeeder::class);
        $this->director = $this->person('Dora Director', 'executive-director');
        $this->ops = $this->person('Olga Operations', 'operations-lead');
        $this->chair = $this->person('Carol Chair', 'board-chair');
        $this->lead = $this->person('Lena Lead');
        $this->staff = $this->person('Stella Staff');
        $this->stranger = $this->person('Sid Stranger');
        $this->department = Department::create(['name' => 'Programs', 'code' => 'PRG', 'head_user_id' => $this->lead->id, 'is_active' => true]);
        $this->employ($this->lead, $this->director);
        $this->employee = $this->employ($this->staff, $this->lead);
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
        return Employee::updateOrCreate(['user_id' => $user->id], ['employee_number' => 'E-'.$user->id, 'department_id' => $this->department->id, 'supervisor_user_id' => $supervisor->id, 'status' => 'active']);
    }

    private function strategy(string $status = 'active'): StrategicObjective
    {
        $plan = StrategicPlan::create(['title' => 'WITU 2027-2029', 'start_year' => 2027, 'end_year' => 2029, 'status' => $status, 'created_by' => $this->ops->id]);

        return $plan->goals()->create(['title' => 'Decent work'])->objectives()->create(['code' => '1.1', 'title' => 'Place women in jobs', 'responsible_user_id' => $this->lead->id]);
    }

    /** @return array{0: Activity, 1: Activity} an approved organizational deliverable and the departmental one under it */
    private function chain(?StrategicObjective $objective = null): array
    {
        $objective ??= $this->strategy();
        $dates = ['financial_year' => '2027', 'period_type' => 'annual', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'approved'];
        $organization = Workplan::create($dates + ['level' => 'organization', 'title' => 'Organizational work plan 2027', 'created_by' => $this->ops->id]);
        $department = Workplan::create($dates + ['level' => 'department', 'department_id' => $this->department->id, 'title' => 'Programs work plan 2027', 'created_by' => $this->lead->id]);
        $item = ['status' => 'not_started', 'end_date' => '2027-11-30', 'responsible_user_id' => $this->lead->id, 'unit' => 'women'];
        $parent = $organization->activities()->create($item + ['title' => 'Women placed', 'strategic_objective_id' => $objective->id, 'target_value' => 200]);

        return [$parent, $department->activities()->create($item + ['title' => 'Kampala placements', 'parent_activity_id' => $parent->id, 'target_value' => 100])];
    }

    private function deliverable(array $extra): array
    {
        return $extra + ['title' => 'New deliverable', 'responsible_user_id' => $this->lead->id, 'end_date' => '2027-10-31', 'target_value' => 50, 'unit' => 'women'];
    }

    public function test_the_whole_chain_is_written_and_approved_by_different_people(): void
    {
        // Strategic plan: operations writes it, the Executive Director approves it.
        $this->actingAs($this->ops)->post(route('admin.planning.strategy.store'), ['title' => 'WITU 2027-2029', 'start_year' => 2027, 'end_year' => 2029])->assertSessionHasNoErrors();
        $plan = StrategicPlan::sole();
        $this->post(route('admin.planning.strategy.step', $plan), ['step' => 'submit'])->assertSessionHasErrors('plan');
        $this->post(route('admin.planning.strategy.goals.store', $plan), ['title' => 'Decent work'])->assertSessionHasNoErrors();
        $this->post(route('admin.planning.strategy.objectives.store', $plan->goals()->sole()), ['title' => 'Place women in jobs'])->assertSessionHasNoErrors();
        $objective = StrategicObjective::sole();
        $this->post(route('admin.planning.strategy.indicators.store', $objective), ['name' => 'Women placed', 'unit_of_measure' => 'women', 'targets' => ['2027' => 200, '2028' => 300]])->assertSessionHasNoErrors();
        $this->assertSame(2, Indicator::sole()->targets()->count());
        $this->post(route('admin.planning.strategy.step', $plan), ['step' => 'submit'])->assertSessionHasNoErrors();
        $this->post(route('admin.planning.strategy.step', $plan), ['step' => 'approve'])->assertForbidden();
        $this->actingAs($this->stranger)->get(route('admin.planning.strategy.index'))->assertOk()->assertDontSee('Decent work');
        $this->actingAs($this->director)->post(route('admin.planning.strategy.step', $plan), ['step' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('active', $plan->fresh()->status);
        $this->actingAs($this->stranger)->get(route('admin.planning.strategy.index'))->assertOk()->assertSee('Decent work')->assertDontSee('Add goal');

        // Organizational work plan.
        $this->actingAs($this->ops)->post(route('admin.planning.workplans.store'), ['level' => 'organization', 'financial_year' => 2027])->assertSessionHasNoErrors();
        $organization = Workplan::where('level', 'organization')->sole();
        $this->post(route('admin.planning.workplans.store'), ['level' => 'organization', 'financial_year' => 2027])->assertSessionHasErrors('financial_year');
        $this->post(route('admin.planning.workplans.submit', $organization))->assertSessionHasErrors('plan');
        $this->post(route('admin.planning.deliverables.store', $organization), $this->deliverable([]))->assertSessionHasErrors('strategic_objective_id');
        $this->post(route('admin.planning.deliverables.store', $organization), $this->deliverable(['strategic_objective_id' => $objective->id]))->assertSessionHasNoErrors();
        $this->post(route('admin.planning.workplans.submit', $organization))->assertSessionHasNoErrors();
        $this->post(route('admin.planning.workplans.decide', $organization), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->director)->post(route('admin.planning.workplans.decide', $organization), ['decision' => 'approve'])->assertSessionHasNoErrors();

        // Departmental work plan: the lead writes it, the lead's own supervisor approves it.
        $this->actingAs($this->stranger)->post(route('admin.planning.workplans.store'), ['level' => 'department', 'department_id' => $this->department->id, 'financial_year' => 2027])->assertSessionHasErrors('department_id');
        $this->actingAs($this->lead)->post(route('admin.planning.workplans.store'), ['level' => 'department', 'department_id' => $this->department->id, 'financial_year' => 2027])->assertSessionHasNoErrors();
        $department = Workplan::where('level', 'department')->sole();
        $parent = $organization->activities()->sole();
        $this->post(route('admin.planning.deliverables.store', $department), $this->deliverable([]))->assertSessionHasErrors('parent_activity_id');
        $this->post(route('admin.planning.deliverables.store', $department), $this->deliverable(['parent_activity_id' => $parent->id]))->assertSessionHasNoErrors();
        $this->post(route('admin.planning.workplans.submit', $department))->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $this->director->id)->where('title', 'Work plan awaiting your approval')->exists());
        foreach ([$this->lead, $this->ops, $this->stranger] as $other) {
            $this->actingAs($other)->post(route('admin.planning.workplans.decide', $department), ['decision' => 'approve'])->assertForbidden();
        }
        $this->actingAs($this->stranger)->get(route('admin.planning.workplans.show', $department))->assertForbidden();
        $this->actingAs($this->director)->post(route('admin.planning.workplans.decide', $department), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->stranger)->get(route('admin.planning.workplans.show', $department))->assertOk()->assertDontSee('Budget (');

        // KPI: only the deliverable is chosen, the objective follows.
        $child = $department->activities()->sole();
        $this->actingAs($this->staff)->get(route('staff.kpis.index'))->assertOk()->assertSee('Programs 2027');
        $this->post(route('staff.kpis.store'), ['kra' => 'Placement', 'title' => 'Women placed', 'weight' => 100, 'target_value' => 25, 'activity_id' => $child->id, 'strategic_objective_id' => $objective->id])->assertSessionHasNoErrors();
        $kpi = StaffKpi::sole();
        $this->assertSame(['25', null, 'Place women in jobs'], [$kpi->target, $kpi->strategic_objective_id, $kpi->objective()->title]);
        $this->get(route('staff.kpis.index'))->assertOk()->assertSee('New deliverable')->assertSee('Place women in jobs');
    }

    public function test_reported_results_add_up_from_departments_to_the_objective(): void
    {
        [$parent, $child] = $this->chain($objective = $this->strategy());
        $this->actingAs($this->stranger)->put(route('admin.planning.deliverables.report', $child), ['achieved_value' => 100])->assertForbidden();
        $this->actingAs($this->lead)->put(route('admin.planning.deliverables.report', $child), ['achieved_value' => 40, 'status' => 'completed'])->assertSessionHasErrors('status');
        $this->put(route('admin.planning.deliverables.report', $child), ['achieved_value' => 50, 'challenges' => 'Few employers'])->assertSessionHasNoErrors();

        $this->assertEquals([50, 'in_progress'], [(float) $child->fresh()->progress_percent, $child->fresh()->status]);
        $this->assertEquals([50, 25], [(float) $parent->fresh()->achieved_value, (float) $parent->fresh()->progress_percent]);
        $this->assertEquals(25, (float) $parent->workplan->fresh()->progress_percent);
        // The organizational figure is worked out, so typing one changes nothing.
        $this->put(route('admin.planning.deliverables.report', $parent), ['achieved_value' => 200, 'actual_output' => 'Note'])->assertSessionHasNoErrors();
        $this->assertEquals([50, 'Note'], [(float) $parent->fresh()->achieved_value, $parent->fresh()->actual_output]);
        $this->get(route('admin.planning.strategy.index', ['year' => 2027]))->assertOk()->assertSee('25%');
        $this->assertSame(1, $objective->deliverables()->count());
    }

    public function test_an_approved_plan_changes_only_through_an_approved_request(): void
    {
        [$parent, $child] = $this->chain();
        $data = $this->deliverable(['title' => $child->title, 'parent_activity_id' => $parent->id, 'end_date' => '2027-11-30', 'target_value' => 80]);
        $this->actingAs($this->stranger)->put(route('admin.planning.deliverables.update', $child), $data)->assertForbidden();
        $this->actingAs($this->lead)->put(route('admin.planning.deliverables.update', $child), $data)->assertSessionHasErrors('reason');
        $this->put(route('admin.planning.deliverables.update', $child), $data + ['reason' => 'Fewer branches'])->assertSessionHasNoErrors();
        $change = PlanChange::sole();
        $this->assertEquals([['target_value' => '100.00'], ['target_value' => 80]], [$change->old_values, $change->new_values]);
        $this->assertEquals(100, (float) $child->fresh()->target_value);
        $this->put(route('admin.planning.deliverables.update', $child), $data + ['reason' => 'Again'])->assertSessionHasErrors('reason');

        foreach ([$this->lead, $this->stranger, $this->ops] as $other) {
            $this->actingAs($other)->post(route('admin.planning.changes.decide', $change), ['decision' => 'approve'])->assertForbidden();
        }
        $this->actingAs($this->stranger)->get(route('admin.planning.changes.index'))->assertOk()->assertDontSee('Fewer branches');
        $this->actingAs($this->director)->get(route('admin.planning.changes.index'))->assertOk()->assertSee('Fewer branches')->assertSee('Approve change');
        $this->post(route('admin.planning.changes.decide', $change), ['decision' => 'decline'])->assertSessionHasErrors('decision_comment');
        $this->post(route('admin.planning.changes.decide', $change), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals([80, 'approved', $this->director->id], [(float) $child->fresh()->target_value, $change->fresh()->status, $change->fresh()->decided_by]);
        $this->post(route('admin.planning.changes.decide', $change), ['decision' => 'approve'])->assertForbidden();

        // Removing keeps the deliverable on record; one with contributions cannot go.
        $this->actingAs($this->ops)->delete(route('admin.planning.deliverables.destroy', $parent), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($this->lead)->delete(route('admin.planning.deliverables.destroy', $child), ['reason' => 'Dropped'])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post(route('admin.planning.changes.decide', PlanChange::latest('id')->first()), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $child->fresh()->status);

        // The strategic plan too, additions included.
        $objective = $parent->strategicObjective;
        $this->actingAs($this->ops)->post(route('admin.planning.strategy.indicators.store', $objective), ['name' => 'Income growth', 'targets' => ['2027' => 10], 'reason' => 'Donor asks for it'])->assertSessionHasNoErrors();
        $this->assertSame(0, Indicator::count());
        $this->actingAs($this->director)->get(route('admin.planning.changes.index'))->assertOk()->assertSee('Income growth');
        $this->post(route('admin.planning.changes.decide', PlanChange::latest('id')->first()), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame([$objective->id, 1], [Indicator::sole()->strategic_objective_id, Indicator::sole()->targets()->count()]);
    }

    public function test_kpi_changes_stay_between_the_person_and_the_supervisor(): void
    {
        [, $child] = $this->chain();
        $kpi = StaffKpi::create(['employee_id' => $this->employee->id, 'kra' => 'Placement', 'title' => 'Private KPI', 'weight' => 100, 'status' => 'approved', 'activity_id' => $child->id, 'target_value' => 20]);
        $this->actingAs($this->lead)->put(route('staff.kpis.target.update', $kpi), ['target' => '30'])->assertSessionHasErrors('reason');
        $this->put(route('staff.kpis.target.update', $kpi), ['target' => '30', 'reason' => 'More funding'])->assertSessionHasNoErrors();
        $change = $kpi->changes()->sole();
        $this->assertSame('20', $kpi->fresh()->target);

        $admin = $this->person('Adam Admin', 'super-administrator');
        $hr = $this->person('Hana Hr', 'hr');
        foreach ([$admin, $hr, $this->director, $this->ops, $this->lead] as $other) {
            $this->actingAs($other)->post(route('admin.planning.changes.decide', $change), ['decision' => 'approve'])->assertForbidden();
            $this->actingAs($other)->get(route('admin.planning.changes.index'))->assertOk()->assertDontSee('More funding');
            $this->get(route('admin.planning.workplans.show', $child->workplan))->assertOk()->assertSee('1 approved KPI linked')->assertDontSee('Private KPI')->assertDontSee('Stella Staff</td>', false);
        }
        $this->actingAs($admin)->get(route('staff.kpis.index'))->assertOk()->assertDontSee('More funding');
        $this->actingAs($this->staff)->get(route('staff.kpis.index'))->assertOk()->assertSee('More funding')->assertSee('Approve change');
        $this->post(route('admin.planning.changes.decide', $change), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals(['30', 30], [$kpi->fresh()->target, (float) $kpi->fresh()->target_value]);

        // The person asks: the current supervisor decides, or it is withdrawn.
        $this->put(route('staff.kpis.update', $kpi), ['kra' => 'Placement', 'title' => 'Private KPI', 'weight' => 90, 'target_value' => 30, 'activity_id' => $child->id, 'reason' => 'Shared work'])->assertSessionHasNoErrors();
        $second = $kpi->changes()->where('status', 'pending')->sole();
        $this->assertSame(['weight'], array_keys($second->new_values));
        $this->actingAs($this->lead)->post(route('admin.planning.changes.withdraw', $second))->assertForbidden();
        $this->employee->update(['supervisor_user_id' => $this->ops->id]);
        $this->post(route('admin.planning.changes.decide', $second), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->ops)->get(route('staff.kpis.staff.show', $this->employee))->assertOk()->assertSee('Shared work');
        $this->post(route('admin.planning.changes.decide', $second), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals(90, (float) $kpi->fresh()->weight);
    }

    public function test_the_directors_kpis_go_to_the_board_chair_and_are_not_counted(): void
    {
        [, $child] = $this->chain();
        $kpi = StaffKpi::create(['employee_id' => $this->employ($this->director, $this->ops)->id, 'kra' => 'Growth', 'title' => 'Secret goal', 'weight' => 100, 'status' => 'approved', 'activity_id' => $child->id]);
        $this->actingAs($this->director)->put(route('staff.kpis.update', $kpi), ['kra' => 'Growth', 'title' => 'Secret goal two', 'weight' => 100, 'activity_id' => $child->id, 'reason' => 'Board request'])->assertSessionHasNoErrors();
        $change = $kpi->changes()->sole();
        $this->actingAs($this->ops)->post(route('admin.planning.changes.decide', $change), ['decision' => 'approve'])->assertForbidden();
        $this->get(route('admin.planning.workplans.show', $child->workplan))->assertOk()->assertSee('0 approved KPIs linked');
        $this->actingAs($this->chair)->get(route('staff.kpis.executive'))->assertOk()->assertSee('Board request');
        $this->post(route('admin.planning.changes.decide', $change), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('Secret goal two', $kpi->fresh()->title);
    }

    public function test_the_pm_role_follows_plans_without_supervising_or_changing_them(): void
    {
        [$parent, $child] = $this->chain();
        $pm = $this->person('Pat Pm', 'pm-team-lead');
        $child->workplan->update(['status' => 'draft']);
        $kpi = StaffKpi::create(['employee_id' => $this->employee->id, 'kra' => 'Placement', 'title' => 'Private KPI', 'weight' => 100, 'status' => 'submitted']);
        $this->actingAs($pm)->get(route('admin.planning.workplans.index', ['year' => 2027]))->assertOk()->assertSee('Programs work plan 2027');
        $this->get(route('admin.planning.workplans.show', $child->workplan))->assertOk()->assertDontSee('Add deliverable');
        $this->put(route('admin.planning.deliverables.report', $parent), ['achieved_value' => 1])->assertForbidden();
        $this->post(route('admin.planning.deliverables.store', $parent->workplan), $this->deliverable([]))->assertForbidden();
        $this->post(route('admin.planning.workplans.submit', $child->workplan))->assertForbidden();
        $this->post(route('staff.kpis.review', $this->employee), ['kpi_ids' => [$kpi->id], 'decision' => 'approve'])->assertForbidden();
        $this->post(route('admin.planning.strategy.goals.store', StrategicPlan::sole()), ['title' => 'x'])->assertForbidden();
    }

    public function test_indicator_results_count_once_somebody_else_verified_them(): void
    {
        $objective = $this->strategy();
        $indicator = Indicator::create(['name' => 'Women placed', 'code' => 'I-1', 'result_level' => 'outcome', 'indicator_type' => 'number', 'status' => 'active', 'strategic_objective_id' => $objective->id]);
        $indicator->targets()->create(['period_type' => 'annual', 'period_label' => '2027', 'target_numeric' => 200, 'period_start' => '2027-01-01', 'period_end' => '2027-12-31']);
        $data = ['year' => 2027, 'actual_numeric' => 50, 'evidence_note' => 'Placement register'];
        $this->actingAs($this->stranger)->post(route('admin.planning.strategy.results.store', $indicator), $data)->assertForbidden();
        $this->actingAs($this->lead)->post(route('admin.planning.strategy.results.store', $indicator), $data)->assertSessionHasNoErrors();
        $result = IndicatorResult::sole();
        $this->get(route('admin.planning.strategy.index'))->assertOk()->assertSee('A newer result waits for verification')->assertSee('No data');
        $admin = $this->person('Adam Admin', 'super-administrator');
        $result->update(['entered_by' => $admin->id]);
        $this->actingAs($admin)->post(route('admin.indicator-results.verify', $result))->assertSessionHas('error');
        $result->update(['entered_by' => $this->lead->id]);
        $this->post(route('admin.indicator-results.verify', $result))->assertSessionHas('success');
        $this->get(route('admin.planning.strategy.index'))->assertOk()->assertSee('25%');
    }

    public function test_exports_and_the_old_workplan_pages(): void
    {
        [$parent, $child] = $this->chain();
        $admin = $this->person('Adam Admin', 'super-administrator');
        $this->actingAs($admin);
        foreach ([route('admin.planning.strategy.index'), route('admin.planning.workplans.index', ['year' => 2027]), route('admin.planning.workplans.show', $parent->workplan), route('admin.planning.changes.index')] as $url) {
            $csv = $this->get($url.(str_contains($url, '?') ? '&' : '?').'export=csv')->assertOk();
            $this->assertStringContainsString('csv', (string) $csv->headers->get('content-type'));
        }
        $this->get(route('admin.workplans.index'))->assertOk()->assertDontSee('Programs work plan 2027');
        $this->post(route('admin.workplans.complete', $child->workplan))->assertNotFound();
        $this->post(route('admin.activities.store', $child->workplan), ['title' => 'Sneaky'])->assertNotFound();

        // Project plans: no self-approval, and an approved one takes new activities through a request.
        $project = Workplan::create(['title' => 'Project X', 'period_type' => 'project', 'status' => 'submitted', 'created_by' => $admin->id]);
        $this->post(route('admin.workplans.approve', $project))->assertSessionHas('error');
        $second = $this->person('Ann Admin', 'super-administrator');
        $this->actingAs($second)->post(route('admin.workplans.approve', $project))->assertSessionHasNoErrors();
        $this->assertSame('approved', $project->fresh()->status);
        $this->post(route('admin.activities.store', $project), ['title' => 'Extra activity'])->assertSessionHasErrors('reason');
        $this->post(route('admin.activities.store', $project), ['title' => 'Extra activity', 'reason' => 'New donor'])->assertSessionHasNoErrors();
        $this->assertSame(0, $project->activities()->count());
        $this->actingAs($admin)->post(route('admin.planning.changes.decide', PlanChange::sole()), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('planned', $project->activities()->sole()->status);
    }

    public function test_participants_and_board_members_are_kept_out_of_work_plans(): void
    {
        [$parent] = $this->chain();
        $member = $this->person('Bo Board', 'board-member');
        $this->actingAs($member)->get(route('admin.planning.workplans.index'))->assertForbidden();
        $this->get(route('admin.planning.workplans.show', $parent->workplan))->assertForbidden();
        $participant = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        $this->assertNotSame(200, $this->actingAs($participant)->get(route('admin.planning.strategy.index'))->status());
    }
}
