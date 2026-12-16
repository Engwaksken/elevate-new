<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\EmployeeNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmployeeDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function user(string $type = 'staff', ?string $roleSlug = null, array $permissions = []): User
    {
        $user = User::factory()->create(['user_type' => $type, 'status' => 'active', 'email_verified_at' => now()]);
        if ($roleSlug) {
            $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => ucwords(str_replace('-', ' ', $roleSlug))]);
            $role->permissions()->syncWithoutDetaching(collect($permissions)->map(fn ($slug) => Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => explode('.', $slug)[0]])->id)->all());
            $user->roles()->attach($role);
        }

        return $user;
    }

    private function lead(string $slug): User
    {
        return $this->user('staff', $slug, ['employees.view', 'employees.manage']);
    }

    private function employee(User $user, array $attributes = []): Employee
    {
        return Employee::create($attributes + ['user_id' => $user->id, 'employee_number' => EmployeeNumber::next(), 'status' => 'active']);
    }

    public function test_directory_lists_staff_only_by_default(): void
    {
        $staff = $this->user();
        $participant = $this->user('participant');
        $this->employee($staff);
        $this->employee($participant);

        $this->actingAs($this->lead('executive-director'))->get(route('admin.hr.employees.index'))
            ->assertOk()->assertSee($staff->email)->assertDontSee($participant->email);

        $this->get(route('admin.hr.employees.index', ['people' => 'all']))
            ->assertOk()->assertSee($participant->email)->assertSee('Not a staff account');
    }

    public function test_leads_can_edit_and_delete_employees(): void
    {
        foreach (['hr', 'executive-director', 'operations-lead', 'programs-lead'] as $slug) {
            $lead = $this->lead($slug);
            $employee = $this->employee($this->user());
            EmploymentContract::create(['employee_id' => $employee->id, 'status' => 'active', 'start_date' => now()->toDateString()]);

            $this->actingAs($lead)->put(route('admin.hr.employees.update', $employee), [
                'user_id' => $employee->user_id, 'employee_number' => 'EMP-9'.$lead->id, 'status' => 'probation',
            ])->assertSessionHasNoErrors();
            $this->assertSame('probation', $employee->fresh()->status, $slug);

            // MySQL refuses the deletion if the KPI's contract shares an index with its employee (2026_12_31_000011).
            \App\Models\StaffKpi::create(['employee_id' => $employee->id, 'employment_contract_id' => $employee->contracts()->value('id'), 'kra' => 'Delivery', 'title' => 'Reports']);
            foreach (\Illuminate\Support\Facades\Schema::getIndexes('staff_kpis') as $index) {
                $this->assertFalse(in_array('employee_id', $index['columns'], true) && in_array('employment_contract_id', $index['columns'], true));
            }

            $this->delete(route('admin.hr.employees.destroy', $employee))->assertRedirect(route('admin.hr.employees.index'));
            $this->assertModelMissing($employee);
            $this->assertDatabaseHas('users', ['id' => $employee->user_id]);
        }
    }

    public function test_blank_job_title_is_filled_from_the_role(): void
    {
        $hr = $this->lead('hr');
        $finance = $this->user('staff', 'finance');
        $both = $this->user('staff', 'program-officer');
        $both->roles()->attach(Role::firstOrCreate(['slug' => 'executive-director'], ['name' => 'Executive Director']));
        $plain = $this->user('staff', 'viewer');
        $chosen = \App\Models\Position::create(['title' => 'Driver', 'is_active' => true]);

        // Adding an employee with no job title uses the role; a chosen title is kept.
        $this->actingAs($hr)->post(route('admin.hr.employees.store'), ['user_id' => $finance->id, 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('Finance Officer', $finance->employee->fresh()->position?->title);

        $employee = $this->employee($both);
        $this->put(route('admin.hr.employees.update', $employee), ['user_id' => $both->id, 'employee_number' => $employee->employee_number, 'status' => 'active', 'position_id' => $chosen->id]);
        $this->assertSame($chosen->id, $employee->fresh()->position_id);

        // Existing blanks: the most senior matching role wins; roles that are not posts are skipped.
        $employee->update(['position_id' => null]);
        $plainEmployee = $this->employee($plain);
        $hrEmployee = $this->employee($hr);
        \App\Models\Position::create(['title' => 'HR Officer', 'is_active' => false]);

        $this->get(route('admin.hr.job-titles.index'))->assertSee('Fill blanks from roles');
        $this->post(route('admin.hr.job-titles.fill-from-roles'))->assertSessionHas('success', '1 staff member(s) given the job title of their role.');
        $this->assertSame('Executive Director', $employee->fresh()->position?->title);
        $this->assertNull($plainEmployee->fresh()->position_id);
        $this->assertNull($hrEmployee->fresh()->position_id, 'a deactivated title is not given out');
    }

    public function test_hr_manages_job_titles(): void
    {
        $hr = $this->lead('hr');
        $this->actingAs($hr)->get(route('admin.hr.job-titles.index'))->assertOk()->assertSee('No job titles found');

        $this->post(route('admin.hr.job-titles.store'), ['title' => '  Programme   Officer ', 'grade' => 'G5'])->assertSessionHasNoErrors();
        $keep = \App\Models\Position::where('title', 'Programme Officer')->firstOrFail();
        $this->post(route('admin.hr.job-titles.store'), ['title' => 'programme officer'])->assertSessionHasErrors('title');

        $this->post(route('admin.hr.job-titles.store'), ['title' => 'Prog. Officer']);
        $dup = \App\Models\Position::where('title', 'Prog. Officer')->firstOrFail();
        $employee = $this->employee($this->user(), ['position_id' => $dup->id]);

        $this->get(route('admin.hr.job-titles.index'))->assertOk()->assertSee('Programme Officer')->assertSee('Prog. Officer');

        // Held titles cannot be deleted; deactivating keeps them on the record.
        $this->delete(route('admin.hr.job-titles.destroy', $dup))->assertSessionHas('error');
        $this->patch(route('admin.hr.job-titles.toggle', $dup));
        $this->assertFalse($dup->fresh()->is_active);
        $this->get(route('admin.hr.employees.index'))->assertSee('Prog. Officer (inactive)');

        $this->put(route('admin.hr.job-titles.update', $keep), ['title' => 'Programme Officer', 'grade' => 'G6', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('G6', $keep->fresh()->grade);

        $this->post(route('admin.hr.job-titles.merge', $dup), ['target_id' => $keep->id])->assertSessionHas('success');
        $this->assertSame($keep->id, $employee->fresh()->position_id);
        $this->assertModelMissing($dup);

        $this->post(route('admin.hr.job-titles.store'), ['title' => 'Unused']);
        $this->delete(route('admin.hr.job-titles.destroy', \App\Models\Position::where('title', 'Unused')->first()))->assertSessionHas('success');

        $this->actingAs($this->user())->get(route('admin.hr.job-titles.index'))->assertForbidden();
    }

    public function test_edit_form_offers_employment_types_and_new_job_titles(): void
    {
        $lead = $this->lead('hr');
        $employee = $this->employee($this->user(), ['employment_type' => 'Permanent']);

        $this->actingAs($lead)->get(route('admin.hr.employees.index'))->assertOk()
            ->assertSee('<option value="Full-time"', false)->assertSee('Permanent (current)')
            ->assertSee('Job title')->assertSee('+ New job title...');

        $form = ['user_id' => $employee->user_id, 'employee_number' => $employee->employee_number, 'status' => 'active'];

        // A type outside the list is refused, but the old value can be kept.
        $this->put(route('admin.hr.employees.update', $employee), $form + ['employment_type' => 'Whatever'])->assertSessionHasErrors('employment_type');
        $this->put(route('admin.hr.employees.update', $employee), $form + ['employment_type' => 'Permanent'])->assertSessionHasNoErrors();

        // "New job title" adds the title once and reuses it after that.
        $this->put(route('admin.hr.employees.update', $employee), $form + ['employment_type' => 'Contract', 'position_id' => 'new'])->assertSessionHasErrors('new_position_title');
        $this->put(route('admin.hr.employees.update', $employee), $form + ['employment_type' => 'Contract', 'position_id' => 'new', 'new_position_title' => 'M&E Officer'])->assertSessionHasNoErrors();
        $employee->refresh();
        $this->assertSame('Contract', $employee->employment_type);
        $this->assertSame('M&E Officer', \App\Models\Position::find($employee->position_id)->title);

        $other = $this->employee($this->user());
        $this->put(route('admin.hr.employees.update', $other), ['user_id' => $other->user_id, 'employee_number' => $other->employee_number, 'status' => 'active', 'position_id' => 'new', 'new_position_title' => 'm&e officer'])->assertSessionHasNoErrors();
        $this->assertSame($employee->position_id, $other->fresh()->position_id);
        $this->assertSame(1, \App\Models\Position::count());
    }

    public function test_staff_without_directory_access_cannot_change_employees(): void
    {
        $employee = $this->employee($this->user());
        $viewer = $this->user('staff', 'viewer', ['employees.view']);

        $this->actingAs($viewer)->get(route('admin.hr.employees.index'))->assertOk()->assertDontSee('data-modal-open="deleteEmployee', false);
        $this->delete(route('admin.hr.employees.destroy', $employee))->assertForbidden();
        $this->actingAs($this->user())->get(route('admin.hr.employees.index'))->assertForbidden();
        $this->assertModelExists($employee);
    }

    public function test_new_employee_gets_the_next_automatic_number(): void
    {
        $this->employee($this->user(), ['employee_number' => 'EMP-0007']);
        $this->employee($this->user(), ['employee_number' => 'HR/OLD/1']);
        $staff = $this->user();

        $this->actingAs($this->lead('hr'))->post(route('admin.hr.employees.store'), ['user_id' => $staff->id, 'status' => 'active'])
            ->assertSessionHasNoErrors();

        $this->assertSame('EMP-0008', Employee::where('user_id', $staff->id)->value('employee_number'));
    }

    public function test_new_employee_must_be_a_staff_account(): void
    {
        $participant = $this->user('participant');

        $this->actingAs($this->lead('hr'))->post(route('admin.hr.employees.store'), ['user_id' => $participant->id, 'status' => 'active'])
            ->assertSessionHasErrors('user_id');
    }

    public function test_sync_adds_missing_staff(): void
    {
        $this->user();
        $this->user();
        $this->user('participant');

        $this->actingAs($this->lead('operations-lead'))->post(route('admin.hr.employees.sync-staff'))->assertSessionHasNoErrors();

        // Two staff plus the lead themself; never the participant.
        $this->assertSame(3, Employee::count());
        $this->assertSame(['EMP-0001', 'EMP-0002', 'EMP-0003'], Employee::orderBy('employee_number')->pluck('employee_number')->all());
    }

    public function test_admin_assigns_department_on_user_account(): void
    {
        $admin = $this->user('staff', 'super-administrator');
        $department = Department::create(['name' => 'Test Finance Unit', 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'New Staffer', 'email' => 'new.staffer@example.org', 'user_type' => 'staff', 'status' => 'active',
            'sync_assignments' => 1, 'department_id' => $department->id,
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'new.staffer@example.org')->firstOrFail();
        $this->assertSame($department->id, $user->employee->department_id);
        $this->assertStringStartsWith('EMP-', $user->employee->employee_number);

        $this->put(route('admin.users.update', $user), [
            'name' => 'New Staffer', 'email' => 'new.staffer@example.org', 'user_type' => 'staff', 'status' => 'active',
            'sync_assignments' => 1, 'department_id' => '',
        ])->assertSessionHasNoErrors();
        $this->assertNull($user->employee->fresh()->department_id);
    }

    public function test_department_roles_and_permissions_apply_to_its_staff(): void
    {
        $admin = $this->user('staff', 'super-administrator');
        $role = Role::firstOrCreate(['slug' => 'finance'], ['name' => 'Finance']);
        $role->permissions()->sync([Permission::firstOrCreate(['slug' => 'procurement.view'], ['name' => 'Procurement View', 'module' => 'procurement'])->id]);
        $extra = Permission::firstOrCreate(['slug' => 'assets.view'], ['name' => 'Assets View', 'module' => 'assets']);
        $department = Department::create(['name' => 'Test Finance Unit', 'is_active' => true]);

        $this->actingAs($admin)->put(route('admin.departments.update', $department), [
            'name' => 'Test Finance Unit', 'is_active' => 1, 'sync_access' => 1, 'role_ids' => [$role->id], 'permission_ids' => [$extra->id],
        ])->assertSessionHasNoErrors();

        $member = $this->user();
        $this->employee($member, ['department_id' => $department->id]);
        $outsider = $this->user();

        $this->assertTrue($member->hasRole('finance'));
        $this->assertTrue($member->hasPermission('procurement.view'));
        $this->assertTrue($member->hasPermission('assets.view'));
        $this->assertFalse($outsider->hasPermission('procurement.view'));

        $department->update(['is_active' => false]);
        $this->assertFalse($member->hasPermission('procurement.view'));
    }

    public function test_departments_cannot_grant_administrator_access(): void
    {
        $admin = $this->user('staff', 'super-administrator');
        $adminRole = Role::where('slug', 'super-administrator')->first();
        $department = Department::create(['name' => 'Test IT Unit', 'is_active' => true]);

        $this->actingAs($admin)->put(route('admin.departments.update', $department), [
            'name' => 'Test IT Unit', 'is_active' => 1, 'sync_access' => 1, 'role_ids' => [$adminRole->id],
        ])->assertSessionHasErrors('role_ids.0');
    }

    public function test_hr_without_role_management_cannot_change_department_access(): void
    {
        $hr = $this->user('staff', 'hr', ['hr.manage']);
        $role = Role::firstOrCreate(['slug' => 'finance'], ['name' => 'Finance']);
        $department = Department::create(['name' => 'Test Finance Unit', 'is_active' => true]);

        $this->actingAs($hr)->put(route('admin.departments.update', $department), [
            'name' => 'Test Finance Unit', 'is_active' => 1, 'sync_access' => 1, 'role_ids' => [$role->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $department->roles()->count());
    }

    public function test_bulk_move_places_staff_in_a_department_and_skips_others(): void
    {
        $admin = $this->user('staff', 'super-administrator');
        $department = Department::create(['name' => 'Test Ops Unit', 'is_active' => true]);
        $withRecord = $this->user();
        $this->employee($withRecord);
        $withoutRecord = $this->user();
        $participant = $this->user('participant');

        $this->actingAs($admin)->post(route('admin.users.bulk-department'), [
            'ids' => [$withRecord->id, $withoutRecord->id, $participant->id], 'department_id' => $department->id,
        ])->assertSessionHas('success');

        $this->assertSame($department->id, $withRecord->employee()->value('department_id'));
        $this->assertSame($department->id, $withoutRecord->employee()->value('department_id'));
        $this->assertNull($participant->employee);

        $this->get(route('admin.users.index', ['department_id' => $department->id]))
            ->assertOk()->assertSee($withRecord->email)->assertDontSee($participant->email);

        $this->post(route('admin.users.bulk-department'), ['ids' => [$withRecord->id], 'department_id' => 'none'])->assertSessionHas('success');
        $this->assertNull($withRecord->employee()->value('department_id'));
    }

    public function test_user_form_groups_roles_by_area(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $admin = $this->user('staff', 'super-administrator');

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()
            ->assertSeeInOrder(['Leadership &amp; administration', 'Programmes &amp; learning', 'Monitoring &amp; evaluation', 'Operations, HR &amp; finance', 'Communications &amp; IT', 'Participants &amp; partners'], false)
            ->assertSee('data-role-audience="partner"', false);
    }
}
