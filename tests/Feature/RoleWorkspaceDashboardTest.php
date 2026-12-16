<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoleWorkspaceDashboardTest extends TestCase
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

    public function test_hr_staff_see_the_hr_workspace_instead_of_the_generic_overview(): void
    {
        $employeeUser = User::factory()->create(['user_type' => 'staff']);
        $employeeId = DB::table('employees')->insertGetId(['user_id' => $employeeUser->id, 'employee_number' => 'E1', 'status' => 'probation', 'created_at' => now(), 'updated_at' => now()]);
        $leaveTypeId = DB::table('leave_types')->value('id') ?? DB::table('leave_types')->insertGetId(['name' => 'Annual', 'code' => 'ANNUAL_T', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('leave_requests')->insert(['employee_id' => $employeeId, 'leave_type_id' => $leaveTypeId, 'start_date' => today()->addDays(3), 'end_date' => today()->addDays(5), 'days_requested' => 3, 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->staffWith('hr'))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Human Resources Workspace')
            ->assertSee('Your priorities')
            ->assertSeeInOrder(['Leave requests awaiting a decision', '1'])
            ->assertSee('On probation')
            ->assertSee('Open HR Operations')
            ->assertSee('Upcoming interviews')
            ->assertDontSee('People &amp; Learning', false)
            ->assertDontSee('Open Purchase Requests');
    }

    public function test_other_roles_get_their_own_workspace(): void
    {
        $cases = [
            'program-officer' => ['Programmes', 'Active programmes'],
            'meal-lead' => ['Monitoring, Evaluation &amp; Learning', 'Active indicators'],
            'procurement-officer' => ['Procurement', 'Supplier receipts to follow up'],
            'finance' => ['Finance', 'Approved vouchers to pay'],
            'accountant' => ['Finance', 'Payrolls to check'],
            'asset-stores-officer' => ['Assets &amp; Stores', 'Active assets'],
            'placement-officer' => ['Jobs &amp; Placement', 'Published jobs'],
            'mentorship-coordinator' => ['Mentorship &amp; Careers', 'Approved mentors'],
            'communications-lead' => ['Communications', 'Upcoming events'],
            'library-administrator' => ['Library', 'Active resources'],
            'operations-lead' => ['Operations', 'Staff on leave today'],
            'instructor' => ['Teaching', 'My courses'],
        ];

        foreach ($cases as $role => [$title, $stat]) {
            $this->actingAs($this->staffWith($role))->get(route('admin.dashboard'))->assertOk()
                ->assertSee($title.' Workspace', false)
                ->assertSee($stat, false)
                ->assertDontSee('People &amp; Learning', false);
        }
    }

    public function test_staff_with_several_roles_get_one_tab_per_workspace(): void
    {
        $this->actingAs($this->staffWith('hr', 'finance'))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('role="tablist"', false)
            ->assertSeeInOrder(['Human Resources', 'Finance'], false);
    }

    public function test_administrators_get_approvals_first_and_keep_the_organisation_overview(): void
    {
        $this->actingAs($this->staffWith('administrator'))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Administration Overview')
            ->assertSeeInOrder(['Your priorities', 'Leave requests awaiting a decision', 'Purchase requests awaiting approval', 'Key figures', 'People &amp; Learning'], false);
    }

    public function test_dashboard_shows_my_tasks_for_today_with_actions(): void
    {
        $user = $this->staffWith('hr');
        $other = User::factory()->create(['user_type' => 'staff']);
        $row = fn (array $a) => DB::table('tasks')->insertGetId($a + ['assigned_to' => $user->id, 'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now()]);
        $late = $row(['title' => 'Send the payroll report', 'due_date' => today()->subDay()]);
        $row(['title' => 'Call the new hire', 'due_date' => today()]);
        $row(['title' => 'Next week thing', 'due_date' => today()->addWeek()]);
        $row(['title' => 'Already finished', 'due_date' => today(), 'status' => 'completed', 'completed_at' => now()]);
        $row(['title' => 'Someone else task', 'due_date' => today(), 'assigned_to' => $other->id]);

        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('My tasks today')
            // Top tasks first (overdue before due today), then the full list, collapsed.
            ->assertSeeInOrder(['Top 2 for today', 'Send the payroll report', 'Call the new hire', 'data-tt-body hidden', 'Overdue', 'Send the payroll report', 'Due today', 'Call the new hire', 'Done today'], false)
            ->assertSee('1 done today')
            ->assertSee('1 overdue')
            ->assertSee(route('staff.tasks.complete', $late), false)
            ->assertSee(route('staff.tasks.move', $late), false)
            ->assertDontSee('Next week thing')
            ->assertDontSee('Someone else task');

        // Marking a task done from the dashboard returns to the dashboard.
        $this->from(route('admin.dashboard'))->patch(route('staff.tasks.complete', $late))->assertRedirect(route('admin.dashboard'));
        $this->assertSame('completed', DB::table('tasks')->where('id', $late)->value('status'));
    }

    public function test_administrators_see_their_tasks_too(): void
    {
        $admin = $this->staffWith('administrator');
        DB::table('tasks')->insert(['title' => 'Approve budget', 'assigned_to' => $admin->id, 'status' => 'not_started', 'due_date' => today(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('My tasks today')->assertSee('Approve budget');
    }
}
