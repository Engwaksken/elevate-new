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
            ->assertSee('Needs attention')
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
            'procurement-officer' => ['Procurement &amp; Finance', 'Open purchase requests'],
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
            ->assertSeeInOrder(['Human Resources', 'Procurement &amp; Finance'], false);
    }

    public function test_administrators_keep_the_organisation_overview(): void
    {
        $this->actingAs($this->staffWith('administrator'))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Administration Overview')
            ->assertSee('People &amp; Learning', false)
            ->assertDontSee('Needs attention');
    }

    public function test_every_staff_member_sees_their_own_work(): void
    {
        $user = $this->staffWith('hr');
        DB::table('tasks')->insert(['title' => 'Late task', 'assigned_to' => $user->id, 'status' => 'in_progress', 'due_date' => today()->subDay(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('aria-label="My work"', false)
            ->assertSeeInOrder(['Open tasks', '1', 'Overdue tasks', '1']);
    }
}
