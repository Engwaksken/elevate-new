<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\Role;
use App\Models\StaffKpi;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\SettingsService;
use App\Support\LoginGuides;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The app's versions of: login guides, KPIs, dashboard tasks and marking several notifications read. */
class MobileKpiAndGuidesApiTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/workspace';

    private User $supervisor;
    private User $staff;
    private Employee $employee;
    private EmploymentContract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-01 09:00:00');
        $this->supervisor = $this->staffUser('Sam Supervisor');
        $this->staff = $this->staffUser('Olivia Officer');
        $this->employee = Employee::create(['user_id' => $this->staff->id, 'employee_number' => 'EMP-9', 'supervisor_user_id' => $this->supervisor->id]);
        $this->contract = EmploymentContract::create(['employee_id' => $this->employee->id, 'contract_type' => 'fixed_term', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'status' => 'active']);
    }

    private function staffUser(string $name, ?string $role = null): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now(), 'name' => $name]);
        if ($role) {
            $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));
        }

        return $user;
    }

    private function kpiData(array $extra = []): array
    {
        return $extra + ['kra' => 'Reporting', 'title' => 'Monthly reports', 'target' => '12', 'unit' => 'reports', 'weight' => 50];
    }

    public function test_guides_are_public_and_only_for_audiences_that_have_some(): void
    {
        $this->getJson('/api/v1/login-guides')->assertOk()->assertExactJson(['guides' => []]);

        app(SettingsService::class)->set(LoginGuides::SETTING.'.mentor', [['title' => 'Mentor guide', 'url' => 'https://example.org/m.pdf']], 'json');
        $this->getJson('/api/v1/login-guides')->assertOk()->assertExactJson(['guides' => [
            ['audience' => 'mentor', 'label' => 'Mentor', 'links' => [['title' => 'Mentor guide', 'url' => 'https://example.org/m.pdf']]],
        ]]);
    }

    public function test_staff_plan_their_kpis_and_the_supervisor_approves(): void
    {
        Sanctum::actingAs($this->staff);
        $this->postJson(self::API.'/kpis', ['title' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['kra', 'weight']);
        $id = $this->postJson(self::API.'/kpis', $this->kpiData())->assertCreated()->json('kpi.id');
        $this->getJson(self::API.'/kpis')->assertOk()
            ->assertJsonPath('kpis.0.status', 'draft')->assertJsonPath('total_weight', 50)
            ->assertJsonPath('can_submit', true)->assertJsonPath('can_manage_staff', false);
        $this->assertSame($this->contract->id, StaffKpi::sole()->employment_contract_id);
        $this->postJson(self::API.'/kpis/submit')->assertOk();
        // Staff cannot approve their own.
        $this->postJson(self::API."/kpis/review/{$this->employee->id}", ['kpi_ids' => [$id], 'decision' => 'approve'])->assertForbidden();

        Sanctum::actingAs($this->supervisor);
        $this->getJson(self::API.'/kpis')->assertOk()->assertJsonPath('has_staff_record', false)
            ->assertJsonPath('to_review.0.name', 'Olivia Officer')->assertJsonPath('to_review.0.kpis.0.id', $id);
        $this->postJson(self::API."/kpis/review/{$this->employee->id}", ['kpi_ids' => [$id], 'decision' => 'return'])->assertStatus(422);
        $this->postJson(self::API."/kpis/review/{$this->employee->id}", ['kpi_ids' => [$id], 'decision' => 'approve'])->assertOk();
        $this->putJson(self::API."/kpis/$id", $this->kpiData())->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->deleteJson(self::API."/kpis/$id")->assertForbidden();
        $this->putJson(self::API."/kpis/$id", $this->kpiData(['title' => 'Changed']))->assertOk()->assertJsonPath('kpi.status', 'approved')->assertJsonPath('kpi.title', 'Monthly reports')->assertJsonPath('kpi.change_pending', true);
        $this->deleteJson(self::API."/kpis/$id")->assertForbidden();
    }

    public function test_whoever_supervises_the_person_sets_their_kpis(): void
    {
        foreach ([$this->supervisor, $this->staffUser('Hana', 'hr'), $this->staffUser('Ada', 'administrator')] as $manager) {
            $this->employee->update(['supervisor_user_id' => $manager->id]);
            Sanctum::actingAs($manager);
            $this->getJson(self::API.'/home')->assertOk()->assertJsonPath('access.staff_kpis', true);
            $this->getJson(self::API.'/staff-kpis?search=Olivia')->assertOk()->assertJsonPath('data.0.name', 'Olivia Officer');
            $id = $this->postJson(self::API."/staff-kpis/{$this->employee->id}", $this->kpiData())->assertCreated()->assertJsonPath('kpi.status', 'approved')->json('kpi.id');
            $this->assertSame($manager->id, StaffKpi::sole()->reviewed_by);
            // Approved, so the staff member has to agree first.
            $this->putJson(self::API."/staff-kpis/kpi/$id", $this->kpiData(['weight' => 60]))->assertOk()->assertJsonPath('kpi.change_pending', true);
            $this->getJson(self::API."/staff-kpis/{$this->employee->id}")->assertOk()->assertJsonPath('total_weight', 50);
            // Not approved yet: changed and deleted at once.
            StaffKpi::whereKey($id)->update(['status' => 'submitted']);
            $this->putJson(self::API."/staff-kpis/kpi/$id", $this->kpiData(['weight' => 60]))->assertOk();
            $this->getJson(self::API."/staff-kpis/{$this->employee->id}")->assertOk()->assertJsonPath('total_weight', 60);
            StaffKpi::whereKey($id)->update(['status' => 'submitted']);
            $this->deleteJson(self::API."/staff-kpis/kpi/$id")->assertOk();
        }
    }

    public function test_nobody_else_can_set_kpis_for_staff(): void
    {
        $kpi = StaffKpi::create($this->kpiData(['employee_id' => $this->employee->id, 'employment_contract_id' => $this->contract->id, 'status' => 'draft']));
        foreach ([$this->staff, $this->staffUser('Colleague'), $this->staffUser('Hana', 'hr'), $this->staffUser('Ada', 'administrator'), $this->staffUser('Sue', 'super-administrator')] as $user) {
            Sanctum::actingAs($user);
            $this->getJson(self::API.'/home')->assertJsonPath('access.staff_kpis', false);
            $this->getJson(self::API.'/staff-kpis')->assertForbidden();
            $this->getJson(self::API."/staff-kpis/{$this->employee->id}")->assertForbidden();
            $this->postJson(self::API."/staff-kpis/{$this->employee->id}", $this->kpiData())->assertForbidden();
            $this->putJson(self::API."/staff-kpis/kpi/{$kpi->id}", $this->kpiData())->assertForbidden();
            $this->deleteJson(self::API."/staff-kpis/kpi/{$kpi->id}")->assertForbidden();
        }
        $this->assertSame('draft', $kpi->fresh()->status);

        Sanctum::actingAs(User::factory()->create(['user_type' => 'mentor', 'status' => 'active', 'email_verified_at' => now()]));
        $this->getJson(self::API.'/kpis')->assertForbidden();
    }

    public function test_home_has_todays_tasks_with_the_top_three(): void
    {
        foreach (['2026-09-28', '2026-10-01', '2026-10-01', null, '2026-11-01'] as $i => $due) {
            Task::create(['title' => "Task $i", 'assigned_to' => $this->staff->id, 'created_by' => $this->staff->id, 'due_date' => $due, 'status' => 'not_started', 'priority' => 'medium']);
        }
        Sanctum::actingAs($this->staff);
        $this->getJson(self::API.'/home')->assertOk()
            ->assertJsonPath('today.overdue', 1)->assertJsonPath('today.due_today', 2)
            ->assertJsonPath('today.to_do', 4)->assertJsonPath('today.done', 0)
            ->assertJsonCount(3, 'today.top')->assertJsonPath('today.top.0.title', 'Task 0')->assertJsonPath('today.top.0.overdue', true);
    }

    public function test_several_notifications_are_marked_read_but_only_ones_own(): void
    {
        $make = fn (User $user) => UserNotification::create(['user_id' => $user->id, 'type' => 'system', 'title' => 'Hello', 'message' => 'Hi'])->id;
        [$a, $b, $c, $other] = [$make($this->staff), $make($this->staff), $make($this->staff), $make($this->supervisor)];

        Sanctum::actingAs($this->staff);
        $this->putJson(self::API.'/notifications/read-selected', ['ids' => []])->assertStatus(422);
        $this->putJson(self::API.'/notifications/read-selected', ['ids' => [$a, $b, $other]])->assertOk()->assertJsonPath('updated', 2);
        $this->assertEqualsCanonicalizing([$c, $other], UserNotification::whereNull('read_at')->pluck('id')->all());
    }
}
