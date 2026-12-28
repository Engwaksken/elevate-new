<?php

namespace Tests\Feature;

use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Role;
use App\Models\StaffKpi;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\RoleGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExecutiveKpiPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private User $director;
    private User $chair;
    private User $admin;
    private User $hr;
    private User $supervisor;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->director = $this->person('Dora Director', 'executive-director');
        $this->chair = $this->person('Carol Chair', 'board-chair');
        $this->admin = $this->person('Adam Admin', 'super-administrator');
        $this->hr = $this->person('Hana Hr', 'hr');
        $this->supervisor = $this->person('Sam Supervisor');
        $this->employee = Employee::updateOrCreate(['user_id' => $this->director->id], ['employee_number' => 'ED-1', 'supervisor_user_id' => $this->supervisor->id, 'status' => 'active']);
    }

    private function person(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active']);
        if ($role) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => ucwords(str_replace('-', ' ', $role))]));
        }

        return $user;
    }

    private function kpi(string $status): StaffKpi
    {
        return StaffKpi::create(['employee_id' => $this->employee->id, 'kra' => 'Growth', 'title' => 'Secret funding goal', 'weight' => 100, 'status' => $status]);
    }

    public function test_the_kpis_go_to_the_board_chair_who_alone_approves_them(): void
    {
        $kpi = $this->kpi('draft');
        $this->actingAs($this->chair)->get(route('staff.kpis.executive'))->assertOk()->assertDontSee('Secret funding goal');

        $this->actingAs($this->director)->get(route('staff.kpis.index'))->assertOk()->assertSee('Only you and the Board Chair can see them');
        $this->actingAs($this->director)->post(route('staff.kpis.submit'))->assertSessionHas('success');
        $this->assertSame([$this->chair->id], UserNotification::where('title', 'KPIs awaiting your approval')->pluck('user_id')->all());

        $decision = ['kpi_ids' => [$kpi->id], 'decision' => 'approve'];
        foreach ([$this->admin, $this->hr, $this->supervisor, $this->director] as $other) {
            $this->actingAs($other)->post(route('staff.kpis.review', $this->employee), $decision)->assertForbidden();
            $this->actingAs($other)->get(route('staff.kpis.executive'))->assertForbidden();
        }
        $this->assertSame('submitted', $kpi->fresh()->status);

        $this->actingAs($this->chair)->get(route('staff.kpis.executive'))->assertOk()->assertSee('Secret funding goal')->assertSee('Approve selected');
        $this->actingAs($this->chair)->post(route('staff.kpis.review', $this->employee), $decision)->assertSessionHas('success');
        $this->assertSame('approved', $kpi->fresh()->status);
    }

    public function test_nobody_else_finds_the_kpis(): void
    {
        $kpi = $this->kpi('submitted');
        $fields = ['kra' => 'Growth', 'title' => 'Changed', 'weight' => 100];

        foreach ([$this->admin, $this->hr, $this->supervisor] as $other) {
            $this->actingAs($other)->get(route('staff.kpis.index'))->assertOk()->assertDontSee('Secret funding goal');
            $this->actingAs($other)->get(route('staff.kpis.staff.show', $this->employee))->assertForbidden();
            $this->actingAs($other)->put(route('staff.kpis.staff.update', $kpi), $fields)->assertForbidden();
            $this->actingAs($other)->put(route('staff.kpis.target.update', $kpi), ['target' => '1'])->assertForbidden();
            $this->actingAs($other)->delete(route('staff.kpis.staff.destroy', $kpi))->assertForbidden();
        }
        // Supervising only the Executive Director gives nobody to set KPIs for.
        $this->actingAs($this->supervisor)->get(route('staff.kpis.staff.index'))->assertForbidden();

        // A linked task is still visible to the supervisor, without the KPI's title.
        $task = Task::create(['title' => 'Meet donors', 'assigned_to' => $this->director->id, 'created_by' => $this->director->id, 'staff_kpi_id' => $kpi->id, 'priority' => 'medium', 'status' => 'pending', 'due_date' => today()]);
        $this->actingAs($this->supervisor);
        $this->assertNull($task->kpiTitle());
        $this->get(route('staff.tasks.index', ['view' => 'team']))->assertOk()->assertDontSee('Secret funding goal');
        $this->actingAs($this->director);
        $this->assertSame('Secret funding goal', $task->kpiTitle());
    }

    public function test_the_appraisal_made_from_the_kpis_is_private_too(): void
    {
        $this->kpi('approved');
        $cycle = AppraisalCycle::create(['name' => 'Q1', 'cycle_type' => 'quarterly', 'start_date' => today()->startOfQuarter(), 'end_date' => today()->endOfQuarter()]);
        $this->actingAs($this->director)->post(route('staff.kpis.quarters.start', $cycle))->assertRedirect();
        $appraisal = Appraisal::sole();
        $this->assertSame($this->chair->id, $appraisal->manager_user_id);

        $this->actingAs($this->director)->get(route('staff.performance.show', $appraisal))->assertOk()->assertSee('Secret funding goal');
        // As for any supervisor, the KPIs show once the appraisal is submitted.
        $appraisal->update(['status' => 'submitted']);
        $this->actingAs($this->chair)->get(route('staff.performance.show', $appraisal))->assertOk()->assertSee('Secret funding goal');
        foreach ([$this->admin, $this->hr, $this->supervisor] as $other) {
            $this->actingAs($other)->get(route('staff.performance.show', $appraisal))->assertForbidden();
            $this->actingAs($other)->get(route('staff.appraisals.print', $appraisal))->assertForbidden();
        }
        $this->actingAs($this->admin);
        $this->assertSame(0, Appraisal::visibleTo($this->admin)->count());
        $this->get(route('admin.hr.appraisals.kpis', $appraisal))->assertForbidden();
        $this->delete(route('admin.hr.appraisals.bulk-destroy'), ['ids' => [$appraisal->id]]);
        $this->assertModelExists($appraisal);

        $this->actingAs($this->director);
        $appraisal->update(['achievements' => 'Private words']);
        $this->assertStringNotContainsString('Private words', AuditLog::all()->toJson());
    }

    public function test_submitting_without_a_board_chair_explains_what_is_missing(): void
    {
        $this->chair->roles()->detach();
        $kpi = $this->kpi('draft');
        $this->actingAs($this->director)->from(route('staff.kpis.index'))->followingRedirects()
            ->post(route('staff.kpis.submit'))->assertSee('Nobody has the Board Chair role yet');
        $this->assertSame('draft', $kpi->fresh()->status);
    }

    public function test_role_picker_lists_roles_a_to_z(): void
    {
        $roles = Role::all()->shuffle();
        foreach (RoleGroups::group($roles) as $group) {
            $names = $group['roles']->pluck('name')->all();
            $sorted = $names;
            natcasesort($sorted);
            $this->assertSame(array_values($sorted), $names);
        }
    }

    public function test_org_chart_shows_reporting_lines_to_all_staff(): void
    {
        $officer = $this->person('Olive Officer');
        $loose = $this->person('Lola Loose');
        $a = $this->person('Circle One');
        $b = $this->person('Circle Two');
        foreach ([[$this->supervisor, $this->director], [$officer, $this->supervisor], [$loose, null], [$a, $b], [$b, $a]] as $i => [$person, $boss]) {
            Employee::updateOrCreate(['user_id' => $person->id], ['employee_number' => 'E-'.$i, 'supervisor_user_id' => $boss?->id, 'status' => 'active']);
        }
        $this->employee->update(['supervisor_user_id' => null]);

        $chart = app(\App\Services\HR\OrgChartService::class)->build();
        $this->assertSame('Dora Director', $chart['tree'][0]['name']);
        $this->assertSame(2, $chart['tree'][0]['reports']);
        $this->assertSame('Olive Officer', $chart['tree'][0]['children'][0]['children'][0]['name']);
        $unplaced = array_column($chart['unplaced'], 'name');
        foreach (['Lola Loose', 'Circle One', 'Circle Two'] as $name) {
            $this->assertContains($name, $unplaced);
        }

        \Laravel\Sanctum\Sanctum::actingAs($officer);
        $this->getJson('/api/v1/workspace/org-chart')->assertOk()
            ->assertJsonPath('tree.0.name', 'Dora Director')
            ->assertJsonPath('tree.0.children.0.children.0.name', 'Olive Officer')
            ->assertJsonMissingPath('tree.0.employee_id');
        $this->getJson('/api/v1/workspace/home')->assertOk()->assertJsonPath('access.org_chart', true);
        $this->getJson('/api/v1/workspace/kpis')->assertOk()->assertJsonPath('board_approval', false);
        \Laravel\Sanctum\Sanctum::actingAs($this->director);
        $this->getJson('/api/v1/workspace/kpis')->assertOk()->assertJsonPath('board_approval', true);

        // Print and PDF hold the chart alone, with closed teams left out.
        $this->actingAs($officer)->get(route('staff.org-chart.print'))->assertOk()
            ->assertSee('WITU Org Chart')->assertSee('Olive Officer')->assertDontSee('Lola Loose')->assertDontSee('<nav', false);
        $this->get(route('staff.org-chart.print', ['closed' => $this->supervisor->id]))->assertOk()
            ->assertDontSee('Olive Officer')->assertSee('1 person in this team');
        $pdf = $this->get(route('staff.org-chart.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(1, (new \Smalot\PdfParser\Parser())->parseContent($pdf)->getDetails()['Pages']);

        // The screen shows the same pages, with buttons to open and close teams.
        $this->get(route('staff.org-chart'))->assertOk()->assertSee('data-oc-page=""', false)->assertSee('data-oc-switch="'.$this->supervisor->id.'" aria-expanded="true"', false)->assertDontSee(route('admin.hr.employees.show', $this->employee), false);
        $this->get(route('staff.org-chart.print', ['screen' => 1, 'closed' => $this->supervisor->id]))->assertOk()
            ->assertSee('data-oc-switch="'.$this->supervisor->id.'" aria-expanded="false"', false)->assertDontSee('Olive Officer')->assertDontSee('<html', false);

        // Too many teams for one readable page: an overview, then a page for each team.
        $person = fn (int $id, array $team = []) => ['id' => $id, 'name' => "Person $id", 'title' => null, 'department' => null, 'executive' => false, 'children' => $team, 'reports' => count($team)];
        $big = [$person(1, array_map(fn (int $i) => $person($i * 100, array_map(fn (int $j) => $person($i * 100 + $j), range(1, 9))), range(1, 8)))];
        $pages = app(\App\Services\HR\OrgChartSheet::class)->pages($big);
        $this->assertCount(9, $pages);
        $this->assertCount(9, $pages[0]['cards']);
        $this->assertSame([10], array_values(array_unique(array_map(fn ($page) => count($page['cards']), array_slice($pages, 1)))));
        // On screen the cards are larger, nobody is missing and nothing is wider than the page.
        $pages = app(\App\Services\HR\OrgChartSheet::class)->screenPages($big);
        $this->assertCount(81, array_unique(array_merge(...array_map(fn ($page) => array_map(fn ($card) => $card['person']['id'], $page['cards']), $pages))));
        foreach ($pages as $page) {
            $this->assertGreaterThanOrEqual(1.15, $page['scale']);
            $this->assertLessThanOrEqual(1122, max(array_map(fn ($card) => $card['x'] + $card['w'], $page['cards'])));
            $this->assertLessThanOrEqual($page['height'], max(array_map(fn ($card) => $card['y'] + $card['h'], $page['cards'])));
        }

        $this->actingAs($officer)->get(route('staff.org-chart'))->assertOk()->assertSee('Dora Director')->assertDontSee('Change supervisors');
        $this->actingAs(User::factory()->create(['user_type' => 'participant', 'status' => 'active']))->get(route('staff.org-chart'))->assertStatus(403);
        $this->get(route('staff.org-chart.pdf'))->assertStatus(403);
        \Laravel\Sanctum\Sanctum::actingAs(User::factory()->create(['user_type' => 'participant', 'status' => 'active']));
        $this->getJson('/api/v1/workspace/org-chart')->assertStatus(403);
    }
}
